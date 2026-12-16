<?php

namespace App\Services\Transfer;

use App\Services\AccessRoles;
use App\Support\UnifiedSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Imports one sample atomically. Foreign keys and unique guards remain enabled throughout. */
final class UnifiedImporter
{
    private array $schema;

    private array $ids = [];

    private array $names = [];

    private array $exceptions = [];

    private array $stats = [];

    private array $files = [];

    private array $auditBatch = [];

    private array $listScales = [];

    private array $payoutSteps = [];

    private int $center;

    private int $run;

    private string $now;

    private LegacySource $source;

    private SamplePlan $sample;

    /** @var array<string, array{table: string, reason: string, rows: list<string>}> rows a dry run could not import, by class */
    private array $failures = [];

    private bool $collect = false;

    /**
     * T28: runs the whole import and rolls it back. A row the importer would refuse is recorded and skipped instead of stopping,
     * so the result lists every class of refusal (a skipped parent also shows as missing references in its children).
     *
     * @return array{imported: array<string, int>, refused: array<string, array>, converted: array<string, int>}
     */
    public function dryRun(LegacySource $source, SamplePlan $sample, int $run, int $center, ?callable $progress = null): array
    {
        $this->prepare($source, $sample, $run, $center);
        $this->collect = true;
        DB::beginTransaction();
        try {
            $this->import($progress);
            $converted = [];
            foreach ($this->exceptions as $e) {
                $class = $e['source_table'].'.'.($e['source_column'] ?? '*').' '.$e['reason'];
                $converted[$class] = ($converted[$class] ?? 0) + 1;
            }
            ksort($converted);
            ksort($this->failures);

            return ['imported' => $this->stats, 'refused' => $this->failures, 'converted' => $converted];
        } finally {
            $this->collect = false;
            DB::rollBack();
            foreach ($this->files as $file) {
                Storage::disk('local')->delete($file['path']);
            }
        }
    }

    private function prepare(LegacySource $source, SamplePlan $sample, int $run, int $center): void
    {
        $this->schema = UnifiedSchema::load();
        $this->source = $source;
        $this->sample = $sample;
        $this->run = $run;
        $this->center = $center;
        $this->now = now()->format('Y-m-d H:i:s');
        $this->ids = $this->names = $this->exceptions = $this->stats = $this->files = [];
        $this->auditBatch = [];
        $this->listScales = $this->payoutSteps = [];
        $this->failures = [];
        $this->collect = false;
    }

    public function run(LegacySource $source, SamplePlan $sample, int $run, int $center, ?callable $progress = null): array
    {
        $this->prepare($source, $sample, $run, $center);
        try {
            return DB::transaction(function () use ($progress) {
                $this->import($progress);
                foreach (array_chunk($this->exceptions, 250) as $chunk) {
                    DB::table('migration_exceptions')->insert($chunk);
                }

                return ['tables' => $this->stats, 'exception_count' => count($this->exceptions), 'files' => $this->files];
            });
        } catch (\Throwable $e) {
            // These files belong only to this run; target rows have already rolled back.
            foreach ($this->files as $file) {
                Storage::disk('local')->delete($file['path']);
            }
            throw $e;
        }
    }

    /** Runs $work for one source row; in a dry run a refusal is recorded (never its values) and the next row follows. */
    private function attempt(string $table, mixed $key, \Closure $work): void
    {
        try {
            $work();
        } catch (RuntimeException|QueryException $e) {
            if (! $this->collect) {
                throw $e;
            }
            if ($e instanceof QueryException) {
                preg_match("/(?:for key|CONSTRAINT) ['`]([A-Za-z0-9_.]+)/", $e->getMessage(), $m);
                $reason = 'database '.(int) ($e->errorInfo[1] ?? 0).(isset($m[1]) ? ' '.$m[1] : '');
            } else {
                $reason = preg_replace('/ \(legacy row [^)]*\)/', '', $e->getMessage());
            }
            $this->failures[$table.' | '.$reason] ??= ['table' => $table, 'reason' => $reason, 'rows' => []];
            $this->failures[$table.' | '.$reason]['rows'][] = (string) $key;
        }
    }

    /** @var array<string, array<string, true>> source rows kept only in the exception archive, by table and legacy key */
    private array $archived = [];

    /** @var array<int|string, int> ids of every family of the source, to tell a deleted family from a failed import */
    private array $sourceFamilies = [];

    /**
     * T28, owner-approved decisions ق1, ق3, ق4, ق6, ق7 and ق8 (docs/planning/m3/full-transfer-exceptions.md): source rows that
     * cannot become records. Each is stored whole in migration_exceptions and skipped by every table that reads its source.
     * A case outside these exact conditions is not archived: it still stops the import.
     */
    private function setAside(): void
    {
        $this->archived = [];
        $this->sourceFamilies = $this->source->table('family')->pluck('id')->flip()->all();
        $missing = fn (string $parent, string $table, string $column) => fn ($q) => $q->selectRaw('1')->from($parent)->whereColumn($parent.'.id', $table.'.'.$column);

        foreach ($this->sample->query('signature_list')->whereNotExists($missing('partner_distribution', 'signature_list', 'partner_distribution_id'))->orderBy('id')->cursor() as $r) {
            $this->archive('signature_list', (array) $r, 'payout_list_missing', 'ق1: kept here only; the list it belongs to is not in the source');
        }
        // ق9 (owner decision 2026-12-16): a payout row whose family is not recorded or was deleted (the desktop lost the link when the
        // family was deleted; the desktop log only starts in 2024-01) is kept in migration_exceptions only, not in the lists.
        foreach ($this->sample->query('signature_list')->where(fn ($q) => $q->whereNull('family_id')->orWhere('family_id', 0)->orWhereNotExists($missing('family', 'signature_list', 'family_id')))->orderBy('id')->cursor() as $r) {
            if (! isset($this->archived['signature_list'][(string) $r->id])) {
                $this->archive('signature_list', (array) $r, 'payout_without_family', 'ق9: kept here only; the family of this row is not in the source');
            }
        }
        // ق10 (owner decision 2026-12-16): one family twice on one list is a mistake; the row marked received (else the first) is imported.
        $pairs = $this->sample->query('signature_list')->select(['partner_distribution_id', 'family_id'])->whereNotNull('family_id')->where('family_id', '>', 0)->groupBy(['partner_distribution_id', 'family_id'])->havingRaw('COUNT(*) > 1')->get();
        foreach ($pairs as $pair) {
            $rows = $this->sample->query('signature_list')->where('partner_distribution_id', $pair->partner_distribution_id)->where('family_id', $pair->family_id)->orderByDesc('RecievedMoney')->orderBy('id')->get()->map(fn ($r) => (array) $r)
                ->reject(fn ($r) => isset($this->archived['signature_list'][(string) $r['id']]))->values();
            foreach ($rows->slice(1) as $row) {
                $this->archive('signature_list', $row, 'duplicate_payout', 'ق10: the row id '.$rows[0]['id'].' of the same family on the same list was imported');
            }
        }
        foreach ($this->sample->query('family_partner')->where(fn ($q) => $q->whereNull('family_id')->orWhere('family_id', 0))->where(fn ($q) => $q->whereNull('IsActive')->orWhere('IsActive', 0))->orderBy('id')->get() as $r) {
            $this->archive('family_partner', (array) $r, 'enrollment_without_family', 'ق3: kept here only');
        }
        $seen = [];
        foreach ($this->sample->query('family_partner')->where('IsActive', 1)->whereNotNull('family_id')->orderBy('id')->get() as $r) {
            $link = $r->family_id.':'.$r->partner_donor_id;
            if (isset($seen[$link])) {
                $this->archive('family_partner', (array) $r, 'duplicate_active_enrollment', 'ق4: the first active row of the same link was imported');
            }
            $seen[$link] = true;
        }
        foreach ($this->sample->query('tmarks')->whereNotExists($missing('family', 'tmarks', 'Family_ID'))->whereNotExists($missing('family_visit', 'tmarks', 'Visit_ID'))->get() as $r) {
            $this->archive('tmarks', (array) $r, 'orphan_row', 'ق8: kept here only; no family and no visit', 'Visit_ID');
        }
        foreach ($this->sample->query('family_income')->whereNotExists($missing('family', 'family_income', 'family_id'))->get() as $r) {
            $this->archive('family_income', (array) $r, 'orphan_row', 'ق8: kept here only; no family');
        }
        foreach ($this->sample->query('family_visitdetails')->whereNotExists($missing('family_visit', 'family_visitdetails', 'family_visit_id'))->get() as $r) {
            $this->archive('family_visitdetails', (array) $r, 'orphan_row', 'ق8: kept here only; no visit');
        }

        // ق7: of two household records of one visit, the fuller one is imported.
        $filled = fn (array $row) => count(array_filter($row, fn ($v) => ! in_array($v === null ? '' : (string) $v, ['', '0', '-1'], true)));
        $visits = $this->sample->query('family_visitdetails')->select('family_visit_id')->groupBy('family_visit_id')->havingRaw('COUNT(*) > 1')->pluck('family_visit_id');
        foreach ($visits as $visit) {
            $rows = $this->sample->query('family_visitdetails')->where('family_visit_id', $visit)->orderBy('id')->get()->map(fn ($r) => (array) $r)->sortByDesc($filled)->values();
            foreach ($rows->slice(1) as $row) {
                $this->archive('family_visitdetails', $row, 'duplicate_visit_details', 'ق7: the fuller record (id '.$rows[0]['id'].') was imported; review this visit');
            }
        }

        // ق6: only an exact copy (all columns but the id) is set aside.
        $pairs = $this->sample->query('person_visitdetails')->select(['family_visit_id', 'person_id'])->groupBy(['family_visit_id', 'person_id'])->havingRaw('COUNT(*) > 1')->get();
        foreach ($pairs as $pair) {
            $kept = [];
            foreach ($this->sample->query('person_visitdetails')->where('family_visit_id', $pair->family_visit_id)->where('person_id', $pair->person_id)->orderBy('id')->get() as $r) {
                $row = (array) $r;
                $content = serialize(array_diff_key($row, ['id' => true]));
                if (isset($kept[$content])) {
                    $this->archive('person_visitdetails', $row, 'duplicate_person_record', 'ق6: identical to row id '.$kept[$content].', which was imported');
                }
                $kept[$content] ??= $row['id'];
            }
        }
    }

    private function archive(string $table, array $row, string $reason, string $decision, string $keyColumn = 'id'): void
    {
        $this->archived[$table][(string) $row[$keyColumn]] = true;
        $this->issue($table, $row[$keyColumn], null, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $reason, $decision);
    }

    private function import(?callable $progress): void
    {
        $this->setAside();
        $this->accounts();
        $this->programs();
        foreach ($this->schema['tables'] as $table => $definition) {
            // Lists new in the web app (no desktop source, e.g. attachment_categories) are seeded by their migration.
            if (in_array($definition['scope'], ['lookup', 'center_lookup'], true) && isset($definition['source'])) {
                $this->lookup($table, $definition);
            }
        }
        $this->solarAllowance();
        $order = ['partners', 'partner_programs', 'payout_scales', 'payout_scale_steps', 'families', 'people',
            'family_members', 'person_status_history', 'person_marital_history', 'family_member_count_snapshots',
            'visits', 'visit_households', 'person_visit_records', 'person_visit_diseases', 'person_work_records', 'person_microproject_records',
            'visit_incomes', 'visit_assets', 'visit_vehicles', 'distributions', 'distribution_partners', 'distribution_slots',
            'payout_list_items', 'family_enrollments', 'legacy_family_scores'];
        foreach ($order as $table) {
            $this->direct($table);
            $progress && $progress($table);
        }
        foreach ($this->schema['tables'] as $table => $definition) {
            if (! empty($definition['unpivot'])) {
                $this->unpivot($table, $definition);
                $progress && $progress($table);
            }
        }
        $this->cohabitations();
        $this->complaints();
        $this->flagEvents();
        $this->scoringRules();
        $this->direct('legacy_audit_log');
    }

    private function insert(string $table, array $data, mixed $key = null): int
    {
        $columns = array_column($this->schema['tables'][$table]['columns'], null, 'name');
        $data += ['created_at' => $this->now, 'updated_at' => $this->now];
        if (isset($columns['center_id'])) {
            $data['center_id'] = $this->center;
        }
        if ($key !== null && isset($columns['legacy_id'])) {
            $data['legacy_id'] = $key;
        }
        foreach ($columns as $name => $column) {
            if ($name === 'id' || isset($column['generated']) || array_key_exists($name, $data)) {
                continue;
            }
            if ($column['nullable']) {
                $data[$name] = null;
            } elseif ($column['type'] === 'bool') {
                $data[$name] = $name === 'is_active';
            } elseif ($name === 'sort_order') {
                $data[$name] = 0;
            } else {
                throw new RuntimeException("Required transfer field {$table}.{$name} has no mapping.");
            }
        }
        foreach ($data as $name => $value) {
            $column = $columns[$name] ?? throw new RuntimeException("Unknown transfer field {$table}.{$name}.");
            if ($value === null && ! $column['nullable']) {
                throw new RuntimeException("Required transfer field {$table}.{$name} is empty (legacy row {$key}).");
            }
            if ($value !== null && preg_match('/^(str|char):(\d+)$/', $column['type'], $m) && mb_strlen((string) $value) > (int) $m[2]) {
                throw new RuntimeException("Transfer refuses to truncate {$table}.{$name} (legacy row {$key}).");
            }
        }
        if ($table === 'legacy_audit_log') {
            $this->stats[$table] = ($this->stats[$table] ?? 0) + 1;
            $this->auditBatch[] = $data;
            if (count($this->auditBatch) >= 250) {
                DB::table($table)->insert($this->auditBatch);
                $this->auditBatch = [];
            }

            return 0;
        }
        $id = (int) DB::table($table)->insertGetId($data);
        $this->stats[$table] = ($this->stats[$table] ?? 0) + 1;
        if ($key !== null) {
            $this->ids[$table][(string) $key] = $id;
        }

        return $id;
    }

    private function issue(string $table, mixed $key, ?string $column, mixed $value, string $reason, ?string $resolution = null): void
    {
        $this->exceptions[] = ['migration_run_id' => $this->run, 'source_table' => $table, 'source_id' => (string) $key,
            'source_column' => $column, 'value' => $value === null ? null : (string) $value, 'reason' => $reason, 'resolution' => $resolution,
            'created_at' => $this->now, 'updated_at' => $this->now];
    }

    private function ref(string $target, mixed $legacy, string $source, mixed $key, string $column, bool $nullable = true): ?int
    {
        if ($legacy === null || $legacy === '') {
            return null;
        }
        $id = $this->ids[$target][(string) $legacy] ?? null;
        // Zero is a real option in these two tables (Active and Other); elsewhere it is N/A.
        if ((string) $legacy === '0' && ! in_array($target, ['person_statuses', 'need_types'], true)) {
            return null;
        }
        if ($id === null) {
            if (! $nullable) {
                throw new RuntimeException("Missing required reference {$source}.{$column} -> {$target} (legacy row {$key}).");
            }
            $this->issue($source, $key, $column, $legacy, 'reference_missing', 'NULL; original value retained here');
        }

        return $id;
    }

    private function value(array $column, mixed $raw, string $source, mixed $key): mixed
    {
        $rule = $column['transform'] ?? null;
        $field = $column['source'] ?? $column['name'];
        if ($rule === 'account_by_name') {
            return $this->names[mb_strtolower(trim((string) $raw))] ?? null;
        }
        if ($rule === 'file') {
            if ($raw === null || $raw === '') {
                return null;
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($raw);
            $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/bmp' => 'bmp', 'image/webp' => 'webp'][$mime] ?? 'bin';
            $hash = hash('sha256', $raw);
            $database = DB::connection()->getDatabaseName();
            $path = "transfer/{$database}/{$this->run}/media/{$source}-{$key}-{$hash}.{$extension}";
            if (! Storage::disk('local')->put($path, $raw)) {
                throw new RuntimeException('Could not write imported private media.');
            }
            $this->files[] = ['path' => $path, 'sha256' => $hash, 'mime' => $mime];

            return $path;
        }
        if ($column['type'] === 'fk') {
            return $this->ref($column['references'], $raw, $source, $key, $field, $column['nullable']);
        }
        if ($rule === null && str_starts_with($column['type'], 'dec:') && $raw !== null) {
            [$precision, $scale] = explode(',', substr($column['type'], 4));
            [$value, $problem] = Transforms::decimal($raw, (int) $precision, (int) $scale);
        } else {
            [$value, $problem] = Transforms::apply($rule, $raw, $column['type'] === 'datetime');
        }
        if ($problem !== null) {
            $this->issue($source, $key, $field, $raw, $problem, $value === null ? 'NULL; original retained here' : 'Rounded to target precision; original retained here');
        }

        return $value;
    }

    private function accounts(): void
    {
        $roles = $this->source->table('role')->pluck('name', 'id')->all();
        foreach ($this->source->table('user')->orderBy('id')->get() as $row) {
            $r = (array) $row;
            $username = trim((string) $r['username']);
            $nameKey = mb_strtolower($username);
            $invalidName = $username === '' || isset($this->names[$nameKey]);
            if ($invalidName) {
                $this->issue('user', $r['id'], 'username', $r['username'], 'username_unusable', 'Imported disabled with a deterministic legacy-user-ID login; original retained here');
            }
            $password = (string) ($r['password'] ?? '');
            $id = $this->insert('accounts', ['legacy_user_id' => $r['id'], 'name' => $username ?: 'Legacy user '.$r['id'], 'username' => $invalidName ? 'legacy-user-'.$r['id'] : $username,
                'password' => Hash::make($password === '' ? bin2hex(random_bytes(32)) : $password),
                'avatar_path' => $this->value(['name' => 'avatar_path', 'source' => 'ProfilePicture', 'type' => 'str:255', 'transform' => 'file'], $r['ProfilePicture'], 'user', $r['id']),
                'is_active' => $password !== '' && ! $invalidName], $r['id']);
            if (! $invalidName) {
                $this->names[$nameKey] = $id;
            }
            [$role, $problem] = Transforms::apply('role', $roles[$r['role_id']] ?? '');
            if ($role !== null && ! $invalidName) {
                $this->insert('account_center_roles', ['account_id' => $id, 'role' => $role, 'granted_at' => $this->now]);
                foreach (AccessRoles::capabilities($role) as $capability) {
                    $this->insert('account_center_capabilities', ['account_id' => $id, 'capability' => $capability, 'granted_at' => $this->now]);
                }
            } else {
                DB::table('accounts')->where('id', $id)->update(['is_active' => false]);
                $this->issue('user', $r['id'], 'role_id', $r['role_id'], $problem ?? 'role_missing', 'Account disabled; no role granted');
            }
        }
    }

    private function mapLookup(string $source, mixed $legacy, string $target, int $id): void
    {
        $this->ids[$target][(string) $legacy] = $id;
        $this->insert('lookup_legacy_map', ['lookup_table' => $source, 'legacy_id' => $legacy, 'target_table' => $target, 'target_value' => (string) $id]);
    }

    private function programs(): void
    {
        foreach ($this->source->table('donor')->where('id', '<>', 0)->orderBy('id')->get() as $r) {
            $code = trim($r->name);
            $id = $this->insert('programs', ['code' => $code, 'name_ar' => ['F2F' => 'عائلة لعائلة', 'MPC' => 'المساعدات النقدية متعددة الأغراض'][$code] ?? $code,
                'name_en' => $code, 'funder_name' => trim((string) $r->name_en) ?: null, 'sort_order' => $r->id, 'is_active' => true]);
            $this->mapLookup('donor', $r->id, 'programs', $id);
        }
    }

    private function lookup(string $table, array $definition): void
    {
        $source = $definition['source'];
        foreach ($this->source->table($source)->orderBy('id')->get() as $row) {
            $r = (array) $row;
            if ((int) $r['id'] === 0 && ! in_array($table, ['person_statuses', 'need_types'], true)) {
                continue;
            }
            $data = ['name_ar' => trim((string) ($r['name'] ?? '')), 'name_en' => trim((string) ($r['name_en'] ?? '')) ?: null, 'sort_order' => $r['id'], 'is_active' => true];
            foreach ($definition['columns'] as $column) {
                if (isset($column['source'])) {
                    $field = UnifiedSchema::sourceColumn($column['source']);
                    $data[$column['name']] = $this->value($column, $r[$field], $source, $r['id']);
                }
            }
            if ($table === 'visit_types') {
                $data['code'] = $this->value(['name' => 'code', 'type' => 'str:30', 'transform' => 'visit_type_code'], $r['name'], $source, $r['id']);
            }
            if ($table === 'diseases') {
                $data['severity_scale'] = 'none';
            }
            $this->attempt($source.' > '.$table, $r['id'], fn () => $this->mapLookup($source, $r['id'], $table, $this->insert($table, $data)));
        }
    }

    private function solarAllowance(): void
    {
        $this->ids['aid_types']['solar_allowance'] = $this->insert('aid_types', ['name_ar' => 'بدل طاقة شمسية', 'name_en' => 'Solar allowance', 'sort_order' => 999, 'is_active' => true]);
    }

    private function direct(string $table): void
    {
        $definition = $this->schema['tables'][$table];
        $source = $definition['source'];
        $query = $this->exactNumbers($this->sample->query($source), $definition['columns']);
        if ($table === 'partners') {
            $query->where('id', '<>', 0);
        }
        $keyColumn = $source === 'tmarks' ? 'Visit_ID' : 'id';
        foreach ($query->lazyById(500, $keyColumn) as $row) {
            $r = (array) $row;
            $key = $r[$keyColumn];
            if (isset($this->archived[$source][(string) $key])) {
                continue;
            }
            $this->attempt($source.' > '.$table, $key, function () use ($table, $definition, $source, $r, $key): void {
                $data = [];
                foreach ($definition['columns'] as $column) {
                    if (! isset($column['source']) || in_array($column['transform'] ?? '', ['payout_amount', 'first_received', 'program_from_partners', 'receipt_method', 'score_snapshot'], true)) {
                        continue;
                    }
                    $data[$column['name']] = $this->value($column, $this->rawValue($r, $column, $source, $key), $source, $key);
                }
                if ($table === 'distributions') {
                    $programs = $this->source->table('partner_distribution')->join('partner_donor', 'partner_donor.id', '=', 'partner_distribution.partner_donor_id')->where('distribution_id', $key)->distinct()->pluck('donor_id')->all();
                    $data['kind'] = 'cash';
                    $data['audience'] = 'program_partners';
                    $data['program_id'] = count($programs) === 1 ? $this->ref('programs', $programs[0], $source, $key, 'program_id') : null;
                    if (count($programs) !== 1) {
                        $this->issue($source, $key, null, implode(',', $programs), 'distribution_program_ambiguous', 'NULL; no program inferred');
                    }
                } elseif ($table === 'distribution_partners' && $data['partner_program_id'] === null) {
                    // Schema v8 lets a web list have no partner; a desktop list must still have one.
                    throw new RuntimeException("Missing required reference partner_distribution.partner_donor_id -> partner_programs (legacy row {$key}).");
                } elseif ($table === 'payout_list_items') {
                    $data['amount'] = $this->payout($r);
                    // ق2 (schema v6): a row of a real list whose family is not recorded or was deleted keeps its place in the list.
                    if ($data['family_id'] === null) {
                        if ((int) $r['family_id'] === 0) {
                            $this->issue($source, $key, 'family_id', $r['family_id'], 'payout_without_family', 'ق2: imported with no family');
                        } elseif (isset($this->sourceFamilies[$r['family_id']])) {
                            throw new RuntimeException("Missing required reference signature_list.family_id -> families (legacy row {$key}).");
                        }
                    }
                    $data['receipt_method'] = $data['is_received'] ? 'legacy' : null;
                } elseif ($table === 'family_enrollments') {
                    $date = $this->source->table('signature_list')->join('partner_distribution', 'partner_distribution.id', '=', 'signature_list.partner_distribution_id')->join('distribution', 'distribution.id', '=', 'partner_distribution.distribution_id')
                        ->where('signature_list.family_id', $r['family_id'])->where('partner_distribution.partner_donor_id', $r['partner_donor_id'])->where('RecievedMoney', 1)->min('distribution.date');
                    [$data['first_received_on'], $problem] = Transforms::apply('date', $date);
                    $data['activated_on'] = $data['first_received_on'];
                    if ($problem) {
                        $this->issue($source, $key, null, $date, $problem, 'Derived first receipt date left NULL');
                    }
                } elseif ($table === 'legacy_family_scores') {
                    $data['parts'] = json_encode(array_filter($r, fn ($name) => ! str_starts_with($name, '__f2f_'), ARRAY_FILTER_USE_KEY), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }
                $this->insert($table, $data, $key);
            });
        }
        if ($table === 'legacy_audit_log' && $this->auditBatch !== []) {
            DB::table($table)->insert($this->auditBatch);
            $this->auditBatch = [];
        }
    }

    /** FLOAT's text protocol display may hide stored digits. Ask the server for decimal text. */
    private function exactNumbers(Builder $query, array $columns): Builder
    {
        $query->select($query->from.'.*');
        foreach ($columns as $column) {
            if (isset($column['source']) && str_starts_with($column['type'], 'dec:')) {
                $field = str_replace('`', '``', UnifiedSchema::sourceColumn($column['source']));
                $alias = '__f2f_'.$column['name'];
                $query->selectRaw("CAST(`{$field}` AS DECIMAL(65,20)) AS `{$alias}`");
            }
        }

        return $query;
    }

    private function rawValue(array $row, array $column, string $source, mixed $key): mixed
    {
        $field = UnifiedSchema::sourceColumn($column['source']);
        $raw = $row[$field] ?? null;
        $alias = '__f2f_'.$column['name'];
        if (! array_key_exists($alias, $row)) {
            return $raw;
        }
        $exact = $row[$alias];
        if ($raw !== null && $exact !== null) {
            [$precision, $scale] = explode(',', substr($column['type'], 4));
            if (Transforms::decimal($raw, (int) $precision, (int) $scale)[0] !== Transforms::decimal($exact, (int) $precision, (int) $scale)[0]) {
                $this->issue($source, $key, $field, json_encode(['driver_display' => $raw, 'stored_decimal' => $exact]), 'numeric_display_differs', 'Stored numeric value preserved through server-side decimal conversion');
            }
        }

        return $exact;
    }

    private function payout(array $row): ?string
    {
        $list = $row['partner_distribution_id'];
        if (! array_key_exists($list, $this->listScales)) {
            $this->listScales[$list] = $this->source->table('partner_distribution')->join('distribution', 'distribution.id', '=', 'partner_distribution.distribution_id')->where('partner_distribution.id', $list)->value('segmentsgroup_id');
        }
        $scale = $this->listScales[$list];
        $steps = $this->payoutSteps[$scale] ??= $this->source->table('segmentsgroup_details')->select('NumberOfMembers')->selectRaw('CAST(amount AS DECIMAL(65,20)) AS amount')->where('segmentsgroup_id', $scale)->orderBy('NumberOfMembers')->get();
        $amount = null;
        foreach ($steps as $step) {
            if ((int) $step->NumberOfMembers === (int) $row['NumberOfBeneficiaries'] || ($step === $steps->last() && (int) $row['NumberOfBeneficiaries'] >= (int) $step->NumberOfMembers)) {
                $amount = $step->amount;
            }
        }
        if ($amount === null) {
            $this->issue('signature_list', $row['id'], 'NumberOfBeneficiaries', $row['NumberOfBeneficiaries'], 'payout_step_missing', 'Amount NULL; recorded beneficiary count retained here');

            return null;
        }

        return $this->value(['name' => 'amount', 'type' => 'dec:15,2', 'transform' => 'money'], $amount, 'signature_list', $row['id']);
    }

    private function unpivot(string $table, array $definition): void
    {
        $columns = array_column($definition['columns'], null, 'name');
        foreach ($definition['unpivot'] as $group) {
            $source = $group['from'] ?? $definition['source'];
            $mappedColumns = [];
            foreach ($group['map'] as $name => $spec) {
                $mappedColumns[] = $columns[$name] + ['source' => explode('|', $spec)[0]];
            }
            foreach ($this->exactNumbers($this->sample->query($source), $mappedColumns)->orderBy('id')->cursor() as $row) {
                $r = (array) $row;
                $key = $r['id'];
                if (isset($this->archived[$source][(string) $key])) {
                    continue;
                }
                if ($table === 'visit_visitors' && $group['group'] === 'visitor_2' && (int) $r['visitor2_id'] !== 0 && (int) $r['visitor1_id'] === (int) $r['visitor2_id']) {
                    $this->issue($source, $key, 'visitor2_id', $r['visitor2_id'], 'duplicate_visitor', 'ق5: same as visitor 1; imported once');

                    continue;
                }
                $this->attempt($source.' > '.$table, $key, function () use ($table, $columns, $group, $source, $r, $key): void {
                    $data = ['legacy_table' => $source, 'legacy_group' => $group['group']];
                    $mapped = [];
                    foreach ($group['map'] as $name => $spec) {
                        [$field, $tx] = array_pad(explode('|tx:', $spec), 2, null);
                        $column = $columns[$name] + ['source' => $field];
                        if ($tx !== null) {
                            $column['transform'] = $tx;
                        }
                        if ($tx === 'need_flag') {
                            [$flag, $problem] = Transforms::apply('need_flag', $r[$field]);
                            $mapped[$name] = $flag ? $this->ref('need_types', explode(':', $group['set']['need_type'])[1], $source, $key, $field, false) : null;
                            if ($problem) {
                                $this->issue($source, $key, $field, $r[$field], $problem, 'Need row omitted');
                            }
                        } else {
                            $mapped[$name] = $this->value($column, $this->rawValue($r, $column, $source, $key), $source, $key);
                        }
                    }
                    // False and zero are answered values; -1/blank answers became NULL above.
                    if (count(array_filter($mapped, fn ($v) => $v !== null)) === 0) {
                        return;
                    }
                    $data += $mapped;
                    foreach ($group['set'] ?? [] as $name => $value) {
                        if (isset($columns[$name])) {
                            $data[$name] = $value;
                        } elseif (isset($columns[$name.'_id']) && $name !== 'need_type') {
                            [$lookup, $legacy] = explode(':', $value);
                            $data[$name.'_id'] = $this->ref($columns[$name.'_id']['references'], $legacy, $source, $key, $name, false);
                        }
                    }
                    $parents = match ($source) {
                        'family' => ['family_id' => ['families', $key]],
                        'person' => ['person_id' => ['people', $key]],
                        'family_visit' => ['visit_id' => ['visits', $key]],
                        'family_visitdetails' => ['visit_id' => ['visits', $r['family_visit_id']]],
                        'person_visitdetails' => ['visit_id' => ['visits', $r['family_visit_id']], 'person_id' => ['people', $r['person_id']], 'person_visit_record_id' => ['person_visit_records', $key]],
                        'person_workexp' => ['visit_id' => ['visits', $r['visit_id']], 'person_id' => ['people', $r['person_id']], 'work_record_id' => ['person_work_records', $key]],
                        'person_mp_aid' => ['visit_id' => ['visits', $r['visit_id']], 'person_id' => ['people', $r['person_id']], 'microproject_record_id' => ['person_microproject_records', $key]],
                        default => throw new RuntimeException("Unknown unpivot parent {$source}."),
                    };
                    foreach ($parents as $name => [$target, $legacy]) {
                        if (isset($columns[$name])) {
                            $data[$name] = $this->ref($target, $legacy, $source, $key, $name, $columns[$name]['nullable']);
                        }
                    }
                    $this->insert($table, $data, $key);
                });
            }
        }
    }

    private function cohabitations(): void
    {
        $pairs = [];
        foreach ($this->sample->query('family_livingwith')->orderBy('id')->get() as $row) {
            $ids = [(int) $row->family_id1, (int) $row->family_id2];
            sort($ids, SORT_NUMERIC);
            if ($ids[0] === $ids[1] || ! $ids[0]) {
                $this->issue('family_livingwith', $row->id, null, json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'cohabitation_invalid', 'ق9: kept here whole, with its note');

                continue;
            }
            $pair = implode(':', $ids);
            if (isset($pairs[$pair])) {
                $old = DB::table('family_cohabitations')->where('id', $pairs[$pair])->value('note');
                DB::table('family_cohabitations')->where('id', $pairs[$pair])->update(['note' => trim($old."\n".$row->note) ?: null]);

                continue;
            }
            $this->attempt('family_livingwith > family_cohabitations', $row->id, function () use (&$pairs, $pair, $ids, $row): void {
                $pairs[$pair] = $this->insert('family_cohabitations', ['family_id' => $this->ref('families', $ids[0], 'family_livingwith', $row->id, 'family_id1', false),
                    'other_family_id' => $this->ref('families', $ids[1], 'family_livingwith', $row->id, 'family_id2', false), 'note' => trim((string) $row->note) ?: null], $row->id);
            });
        }
    }

    private function complaints(): void
    {
        foreach ($this->sample->query('family')->orderBy('id')->get() as $r) {
            if ((int) $r->Complaint !== 1 && trim((string) $r->complaintnote) === '') {
                continue;
            }
            [$date, $problem] = Transforms::apply('date', $r->complaintdate);
            if ($problem) {
                $this->issue('family', $r->id, 'complaintdate', $r->complaintdate, $problem, 'Complaint date NULL');
            }
            $this->attempt('family > complaints', $r->id, fn () => $this->insert('complaints', ['family_id' => $this->ref('families', $r->id, 'family', $r->id, 'id', false), 'received_on' => $date,
                'description' => trim((string) $r->complaintnote) ?: null, 'within_criteria' => 'not_studied', 'is_priority' => false,
                'status' => (int) $r->Complaint === 1 ? 'under_review' : 'closed', 'legacy_reported_by' => trim((string) $r->complaintby) ?: null], $r->id));
        }
    }

    private function flagEvents(): void
    {
        foreach (DB::table('family_status_flags')->where('center_id', $this->center)->where('is_on', true)->get() as $r) {
            $this->insert('family_status_events', ['family_id' => $r->family_id, 'flag' => $r->flag, 'is_on' => true,
                'account_id' => $r->set_by_account_id, 'note' => $r->note, 'occurred_at' => $r->set_on ? $r->set_on.' 00:00:00' : $this->now]);
        }
    }

    private function scoringRules(): void
    {
        $approved = require base_path('database/schema/approved.php');
        $definition = require base_path('docs/planning/m1/unified-schema-'.$approved['version'].'.php');
        $fields = [];
        foreach ($definition['scoring_columns'] as $column) {
            [$table, $field] = explode('.', $column);
            $fields[$table][] = $field;
        }
        $fields['electricaldavices'][] = 'mark';
        foreach ($this->source->columns as $table => $columns) {
            if (str_ends_with($table, '_marks')) {
                $fields[$table] = array_values(array_filter($columns, fn ($column) => str_contains(strtolower($column), 'mark')));
            }
        }
        foreach ($fields as $table => $columns) {
            foreach ($this->source->table($table)->orderBy('id')->get() as $r) {
                $row = (array) $r;
                foreach ($columns as $column) {
                    $mark = $this->value(['name' => 'mark', 'source' => $column, 'type' => 'dec:15,4'], $row[$column], $table, $r->id);
                    $this->insert('legacy_scoring_rules', ['factor' => $table.'.'.$column, 'option_key' => (string) $r->id,
                        'members_count' => $row['numbers'] ?? $row['NumOfMembers'] ?? null,
                        'range_min' => $row['MIN'] ?? null, 'range_max' => $row['MAX'] ?? null, 'mark' => $mark,
                        'note' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'is_active' => true]);
                }
            }
        }
    }
}
