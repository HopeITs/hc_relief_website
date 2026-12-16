<?php

namespace App\Services\Transfer;

use App\Support\UnifiedSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Durable target fingerprints plus independent source counts and monetary checks, for a sample or the whole source. */
final class Reconciler
{
    public function fingerprint(): array
    {
        $result = [];
        foreach (UnifiedSchema::load()['tables'] as $table => $_) {
            if (in_array($table, ['migration_runs', 'migration_exceptions', 'account_audit_events'], true)) {
                continue;
            }
            $hash = hash_init('sha256');
            $count = 0;
            foreach (DB::table($table)->lazyById(500) as $row) {
                hash_update($hash, json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)."\n");
                $count++;
            }
            $result[$table] = ['rows' => $count, 'sha256' => hash_final($hash)];
        }

        return $result;
    }

    public function compare(array $expected, array $files = []): array
    {
        $differences = [];
        $actual = $this->fingerprint();
        foreach ($expected as $table => $value) {
            if (($actual[$table] ?? null) !== $value) {
                $differences[] = ['table' => $table, 'reason' => 'target_changed', 'expected' => $value, 'actual' => $actual[$table] ?? null];
            }
        }
        foreach ($files as $file) {
            $path = Storage::disk('local')->path($file['path']);
            if (! is_file($path) || ! hash_equals($file['sha256'], hash_file('sha256', $path))) {
                $differences[] = ['reason' => 'media_changed', 'path' => $file['path']];
            }
        }

        return $differences;
    }

    /** Reasons under which a whole source row is kept only in migration_exceptions (T28 decisions). */
    private const ARCHIVED = ['payout_list_missing', 'enrollment_without_family', 'duplicate_active_enrollment', 'orphan_row', 'duplicate_visit_details', 'duplicate_person_record', 'duplicate_payout'];

    /** @return array<string, list<string>> archived legacy keys by source table */
    private function archivedKeys(int $run): array
    {
        $keys = [];
        foreach (DB::table('migration_exceptions')->where('migration_run_id', $run)->whereIn('reason', self::ARCHIVED)->orderBy('id')->get(['source_table', 'source_id']) as $row) {
            $keys[$row->source_table][] = (string) $row->source_id;
        }

        return $keys;
    }

    /**
     * The archive is not taken on trust: each class is counted again with its own SQL rule from the source, and every archived
     * row must still equal the source row. So "target + archived = source" cannot hide a row the importer set aside wrongly.
     */
    private function archiveChecks(SamplePlan $sample, int $run): array
    {
        $checks = [];
        $recorded = DB::table('migration_exceptions')->where('migration_run_id', $run)->whereIn('reason', [...self::ARCHIVED, 'duplicate_visitor', 'cohabitation_invalid'])
            ->selectRaw('source_table, reason, COUNT(*) AS total')->groupBy('source_table', 'reason')->get()
            ->mapWithKeys(fn ($r) => [$r->source_table.'.'.$r->reason => (int) $r->total]);
        $without = fn (string $table, string $parent, string $column) => $sample->query($table)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from($parent)->whereColumn($parent.'.id', $table.'.'.$column));
        $empty = fn (string $column) => fn ($q) => $q->whereNull($column)->orWhere($column, 0);
        // rows beyond the first of each group of equal keys
        $extra = fn (Builder $grouped) => (int) $grouped->selectRaw('COUNT(*) - 1 AS extra')->havingRaw('COUNT(*) > 1')->get()->sum('extra');
        $details = array_values(array_diff($this->sourceColumns($sample, 'person_visitdetails'), ['id']));
        $expected = [
            'signature_list.payout_list_missing' => $without('signature_list', 'partner_distribution', 'partner_distribution_id')->count(),
            // ق10: rows beyond the first of one family on one list.
            'signature_list.duplicate_payout' => $extra($sample->query('signature_list')->where('family_id', '>', 0)
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('family')->whereColumn('family.id', 'signature_list.family_id'))
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('partner_distribution')->whereColumn('partner_distribution.id', 'signature_list.partner_distribution_id'))->groupBy('partner_distribution_id', 'family_id')),
            'family_partner.enrollment_without_family' => $sample->query('family_partner')->where($empty('family_id'))->where($empty('IsActive'))->count(),
            'family_partner.duplicate_active_enrollment' => $extra($sample->query('family_partner')->where('IsActive', 1)->whereNotNull('family_id')->groupBy('family_id', 'partner_donor_id')),
            'tmarks.orphan_row' => $without('tmarks', 'family', 'Family_ID')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('family_visit')->whereColumn('family_visit.id', 'tmarks.Visit_ID'))->count(),
            'family_income.orphan_row' => $without('family_income', 'family', 'family_id')->count(),
            'family_visitdetails.orphan_row' => $without('family_visitdetails', 'family_visit', 'family_visit_id')->count(),
            'family_visitdetails.duplicate_visit_details' => $extra($sample->query('family_visitdetails')
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('family_visit')->whereColumn('family_visit.id', 'family_visitdetails.family_visit_id'))->groupBy('family_visit_id')),
            'person_visitdetails.duplicate_person_record' => $extra($sample->query('person_visitdetails')->groupBy($details)),
            'family_visit.duplicate_visitor' => $sample->query('family_visit')->whereColumn('visitor1_id', 'visitor2_id')->where('visitor2_id', '<>', 0)->count(),
            'family_livingwith.cohabitation_invalid' => $sample->query('family_livingwith')->where(fn ($q) => $q->whereColumn('family_id1', 'family_id2')->orWhere($empty('family_id1'))->orWhere($empty('family_id2')))->count(),
        ];
        foreach ($expected as $class => $count) {
            $checks[] = ['check' => 'archive.'.$class, 'source' => $count, 'target' => $recorded[$class] ?? 0];
        }
        foreach ($this->archivedKeys($run) as $table => $keys) {
            $key = $table === 'tmarks' ? 'Visit_ID' : 'id';
            $stored = DB::table('migration_exceptions')->where('migration_run_id', $run)->where('source_table', $table)->whereIn('reason', self::ARCHIVED)->pluck('value', 'source_id');
            $equal = 0;
            foreach (array_chunk($keys, 1000) as $chunk) {
                foreach ($sample->query($table)->whereIn($key, $chunk)->get() as $row) {
                    $kept = json_decode((string) ($stored[$row->$key] ?? 'null'), true);
                    $equal += $kept !== null && $kept == (array) $row ? 1 : 0;
                }
            }
            $checks[] = ['check' => 'archive.'.$table.'.rows_equal_source', 'source' => count($keys), 'target' => $equal];
        }

        return $checks;
    }

    private function sourceColumns(SamplePlan $sample, string $table): array
    {
        return $sample->query($table)->getConnection()->getSchemaBuilder()->getColumnListing($sample->query($table)->from);
    }

    /** Pictures, archived marks, lists and accounts: what row counts and sums do not cover. */
    private function contentChecks(SamplePlan $sample, int $center, int $run): array
    {
        $checks = [];
        foreach ([['user', 'ProfilePicture', 'accounts', 'legacy_user_id', 'avatar_path'], ['partner', 'logo', 'partners', 'legacy_id', 'logo_path']] as [$source, $blob, $target, $key, $column]) {
            $paths = DB::table($target)->whereNotNull($column)->pluck($column, $key);
            $expected = $matched = 0;
            foreach ($sample->query($source)->select('id', $blob)->orderBy('id')->cursor() as $row) {
                if ($row->$blob === null || $row->$blob === '' || ($source === 'partner' && (int) $row->id === 0)) {
                    continue;
                }
                $expected++;
                $path = isset($paths[$row->id]) ? Storage::disk('local')->path($paths[$row->id]) : null;
                $matched += $path !== null && is_file($path) && hash_equals(hash('sha256', $row->$blob), hash_file('sha256', $path)) ? 1 : 0;
            }
            $checks[] = ['check' => 'media.'.$target.'.'.$column, 'source' => $expected, 'target' => $matched];
        }

        // Every archived mark keeps the whole desktop row.
        $parts = DB::table('legacy_family_scores')->where('center_id', $center)->pluck('parts', 'legacy_id');
        $archived = array_flip($this->archivedKeys($run)['tmarks'] ?? []);
        $expected = $equal = 0;
        foreach ($sample->query('tmarks')->orderBy('Visit_ID')->cursor() as $row) {
            if (isset($archived[(string) $row->Visit_ID])) {
                continue;
            }
            $expected++;
            $kept = json_decode((string) ($parts[$row->Visit_ID] ?? 'null'), true);
            $equal += $kept !== null && $kept == (array) $row ? 1 : 0;
        }
        $checks[] = ['check' => 'legacy_family_scores.parts_equal_source', 'source' => $expected, 'target' => $equal];

        $schema = UnifiedSchema::load();
        foreach ($schema['tables'] as $target => $definition) {
            if (! in_array($definition['scope'], ['lookup', 'center_lookup'], true) || ! isset($definition['source'])) {
                continue;
            }
            $query = $sample->query($definition['source']);
            if (! in_array($target, ['person_statuses', 'need_types'], true)) {
                $query->where('id', '<>', 0);
            }
            $checks[] = ['check' => 'lookup.'.$definition['source'].'.rows', 'source' => $query->count(),
                'target' => DB::table('lookup_legacy_map')->where('center_id', $center)->where('lookup_table', $definition['source'])->where('target_table', $target)->count()];
        }
        $checks[] = ['check' => 'accounts.rows', 'source' => $sample->query('user')->count(), 'target' => DB::table('accounts')->whereNotNull('legacy_user_id')->count()];
        $checks[] = ['check' => 'programs.rows', 'source' => $sample->query('donor')->where('id', '<>', 0)->count(),
            'target' => DB::table('lookup_legacy_map')->where('center_id', $center)->where('lookup_table', 'donor')->count()];

        // ق2: a payout row of a real list with no existing family stays in its list, without a family (the team fills it in on the site).
        $checks[] = ['check' => 'payout_list_items.without_family',
            'source' => $sample->query('signature_list')->join('partner_distribution', 'partner_distribution.id', '=', 'signature_list.partner_distribution_id')
                ->leftJoin('family', 'family.id', '=', 'signature_list.family_id')->whereNull('family.id')->count(),
            'target' => DB::table('payout_list_items')->where('center_id', $center)->whereNull('family_id')->count()];

        return $checks;
    }

    /** Every foreign key of the target is walked: no row may point at a missing parent. */
    public function linkChecks(): array
    {
        $checks = [];
        $keys = DB::select('SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS pt, REFERENCED_COLUMN_NAME AS pc, CONSTRAINT_NAME AS n
            FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION');
        foreach (collect($keys)->groupBy(fn ($k) => $k->t.'.'.$k->n) as $columns) {
            $first = $columns->first();
            $query = DB::table($first->t.' as child');
            foreach ($columns as $column) {
                $query->whereNotNull('child.'.$column->c);
            }
            $orphans = $query->whereNotExists(function ($q) use ($first, $columns): void {
                $q->selectRaw('1')->from($first->pt.' as parent');
                foreach ($columns as $column) {
                    $q->whereColumn('parent.'.$column->pc, 'child.'.$column->c);
                }
            })->count();
            $checks[] = ['check' => 'link.'.$first->t.'.'.$columns->pluck('c')->implode('+'), 'source' => 0, 'target' => $orphans];
        }

        return $checks;
    }

    public function sourceChecks(SamplePlan $sample, int $center, int $run): array
    {
        $checks = [];
        $schema = UnifiedSchema::load();
        $archived = $this->archivedKeys($run);
        // rows of a source table that must exist in the target: everything except the archived ones
        $kept = function (string $table) use ($sample, $archived): Builder {
            $query = $sample->query($table);

            return isset($archived[$table]) ? $query->whereNotIn($table === 'tmarks' ? 'Visit_ID' : $table.'.id', $archived[$table]) : $query;
        };
        foreach ($schema['tables'] as $target => $definition) {
            $source = $definition['source'] ?? null;
            if (! $source || ! empty($definition['unpivot']) || ! in_array($definition['scope'], ['center'], true)
                || in_array($target, ['complaints', 'family_cohabitations'], true)) {
                continue;
            }
            $query = $kept($source);
            if ($target === 'partners') {
                $query->where('id', '<>', 0);
            }
            $actual = DB::table($target)->where('center_id', $center)->count();
            $checks[] = ['check' => $target.'.rows', 'source' => $query->count(), 'target' => $actual];
            foreach ($definition['columns'] as $column) {
                if (! isset($column['source']) || ! str_starts_with($column['type'], 'dec:')) {
                    continue;
                }
                // SQL aggregates stay in decimal arithmetic; do not cast these totals to PHP floats.
                [$precision, $scale] = explode(',', substr($column['type'], 4));
                $field = str_replace('`', '``', UnifiedSchema::sourceColumn($column['source']));
                $sum = (clone $query)->selectRaw("COALESCE(SUM(CAST(`{$field}` AS DECIMAL({$precision},{$scale}))), 0) AS total")->value('total');
                $total = DB::table($target)->where('center_id', $center)->sum($column['name']);
                $checks[] = ['check' => $target.'.'.$column['name'], 'source' => Transforms::decimal((string) $sum, 65, (int) $scale)[0], 'target' => Transforms::decimal((string) $total, 65, (int) $scale)[0]];
            }
        }
        foreach ($schema['tables'] as $target => $definition) {
            foreach ($definition['unpivot'] ?? [] as $group) {
                $source = $group['from'] ?? $definition['source'];
                $columns = array_column($definition['columns'], null, 'name');
                $expectedRows = 0;
                foreach ($kept($source)->cursor() as $row) {
                    // ق5: the same volunteer twice in one visit is imported once
                    if ($target === 'visit_visitors' && $group['group'] === 'visitor_2' && (string) $row->visitor1_id === (string) $row->visitor2_id) {
                        continue;
                    }
                    foreach ($group['map'] as $spec) {
                        [$field, $rule] = array_pad(explode('|tx:', $spec), 2, null);
                        $raw = $row->$field;
                        if ($rule === 'lookup') {
                            $meaningful = $raw !== null && $raw !== '' && (string) $raw !== '0';
                        } elseif ($rule === 'need_flag') {
                            $meaningful = (string) $raw === '1';
                        } elseif ($rule === 'account_by_name') {
                            $meaningful = trim((string) $raw) !== '';
                        } else {
                            $meaningful = Transforms::apply($rule, $raw)[0] !== null;
                        }
                        if ($meaningful) {
                            $expectedRows++;
                            break;
                        }
                    }
                }
                $checks[] = ['check' => $target.'.'.$source.'.'.$group['group'].'.rows', 'source' => $expectedRows,
                    'target' => DB::table($target)->where('center_id', $center)->where('legacy_table', $source)->where('legacy_group', $group['group'])->count()];
                foreach ($group['map'] as $name => $spec) {
                    if (! str_starts_with($columns[$name]['type'], 'dec:')) {
                        continue;
                    }
                    $field = str_replace('`', '``', explode('|', $spec)[0]);
                    $sum = $kept($source)->selectRaw("COALESCE(SUM(CAST(`{$field}` AS DECIMAL(15,2))), 0) AS total")->value('total');
                    $total = DB::table($target)->where('center_id', $center)->where('legacy_table', $source)->where('legacy_group', $group['group'])->sum($name);
                    $checks[] = ['check' => $target.'.'.$source.'.'.$group['group'].'.'.$name,
                        'source' => Transforms::decimal((string) $sum, 65, 2)[0], 'target' => Transforms::decimal((string) $total, 65, 2)[0]];
                }
            }
        }
        // Independent SQL implementation of the desktop payout rule, grouped by the legacy list.
        // An exact step applies below the largest step; the largest step caps all larger families.
        $payout = '(SELECT CAST(step.amount AS DECIMAL(15,2)) FROM segmentsgroup_details step
            WHERE step.segmentsgroup_id = distribution.segmentsgroup_id
            AND (step.NumberOfMembers = signature_list.NumberOfBeneficiaries
                OR (step.NumberOfMembers = (SELECT MAX(last_step.NumberOfMembers) FROM segmentsgroup_details last_step WHERE last_step.segmentsgroup_id = distribution.segmentsgroup_id)
                    AND signature_list.NumberOfBeneficiaries >= step.NumberOfMembers)) LIMIT 1)';
        $sourceTotals = $sample->query('signature_list')->join('partner_distribution', 'partner_distribution.id', '=', 'signature_list.partner_distribution_id')
            ->join('distribution', 'distribution.id', '=', 'partner_distribution.distribution_id')
            ->whereNotIn('signature_list.id', $archived['signature_list'] ?? [])
            ->selectRaw("partner_distribution.id AS list_id, COALESCE(SUM({$payout}), 0) AS total, COALESCE(SUM(CASE WHEN signature_list.RecievedMoney = 1 THEN {$payout} ELSE 0 END), 0) AS received")
            ->groupBy('partner_distribution.id')->get()->keyBy('list_id');
        $targetTotals = DB::table('payout_list_items')->join('distribution_partners', 'distribution_partners.id', '=', 'payout_list_items.distribution_partner_id')
            ->where('payout_list_items.center_id', $center)
            ->selectRaw('distribution_partners.legacy_id AS list_id, COALESCE(SUM(amount), 0) AS total, COALESCE(SUM(CASE WHEN is_received = 1 THEN amount ELSE 0 END), 0) AS received')
            ->groupBy('distribution_partners.legacy_id')->get()->keyBy('list_id');
        foreach ($sourceTotals->keys()->merge($targetTotals->keys())->unique() as $list) {
            foreach (['total', 'received'] as $field) {
                $checks[] = ['check' => 'payout_list.'.$list.'.'.$field,
                    'source' => Transforms::decimal((string) ($sourceTotals[$list]->$field ?? '0'), 65, 2)[0],
                    'target' => Transforms::decimal((string) ($targetTotals[$list]->$field ?? '0'), 65, 2)[0]];
            }
        }
        $sourceBeneficiaries = $sample->query('person_state')->join('personstate', 'personstate.id', '=', 'person_state.personstate_id')
            ->where('current_state', 1)->where('personstate.type', 'Active')
            ->selectRaw('person_state.family_id AS family, COUNT(*) AS total')->groupBy('person_state.family_id')->pluck('total', 'family');
        $targetBeneficiaries = DB::table('person_status_history')->join('person_statuses', 'person_statuses.id', '=', 'person_status_history.person_status_id')
            ->join('families', 'families.id', '=', 'person_status_history.family_id')->where('person_status_history.center_id', $center)
            ->where('is_current', true)->where('is_active_member', true)
            ->selectRaw('families.legacy_id AS family, COUNT(*) AS total')->groupBy('families.legacy_id')->pluck('total', 'family');
        foreach ($sample->families as $family) {
            $checks[] = ['check' => 'beneficiaries_current.'.$family, 'source' => (int) ($sourceBeneficiaries[$family] ?? 0), 'target' => (int) ($targetBeneficiaries[$family] ?? 0)];
        }
        $complaints = $sample->query('family')->where(fn ($q) => $q->where('Complaint', 1)->orWhereRaw("TRIM(COALESCE(complaintnote, '')) <> ''"))->count();
        $checks[] = ['check' => 'complaints.rows', 'source' => $complaints, 'target' => DB::table('complaints')->where('center_id', $center)->count()];
        $pairs = [];
        foreach ($sample->query('family_livingwith')->get() as $row) {
            $ids = [(int) $row->family_id1, (int) $row->family_id2];
            sort($ids, SORT_NUMERIC);
            if ($ids[0] && $ids[0] !== $ids[1]) {
                $pairs[implode(':', $ids)] = true;
            }
        }
        $checks[] = ['check' => 'family_cohabitations.rows', 'source' => count($pairs), 'target' => DB::table('family_cohabitations')->where('center_id', $center)->count()];
        $approved = require base_path('database/schema/approved.php');
        $definition = require base_path('docs/planning/m1/unified-schema-'.$approved['version'].'.php');
        $factors = $definition['scoring_columns'];
        $factors[] = 'electricaldavices.mark';
        foreach ($schema['folded'] as $table => $_) {
            if (str_ends_with($table, '_marks')) {
                foreach ($sample->query($table)->getConnection()->getSchemaBuilder()->getColumnListing($table) as $column) {
                    if (str_contains(strtolower($column), 'mark')) {
                        $factors[] = $table.'.'.$column;
                    }
                }
            }
        }
        foreach ($factors as $factor) {
            [$table, $column] = explode('.', $factor, 2);
            $source = $sample->query($table);
            $target = DB::table('legacy_scoring_rules')->where('factor', $factor);
            $checks[] = ['check' => 'scoring.'.$factor.'.rows', 'source' => $source->count(), 'target' => $target->count()];
            $sum = $source->selectRaw("COALESCE(SUM(CAST(`{$column}` AS DECIMAL(15,4))), 0) AS total")->value('total');
            $checks[] = ['check' => 'scoring.'.$factor.'.mark', 'source' => Transforms::decimal((string) $sum, 65, 4)[0],
                'target' => Transforms::decimal((string) $target->sum('mark'), 65, 4)[0]];
        }

        $checks = array_merge($checks, $this->archiveChecks($sample, $run), $this->contentChecks($sample, $center, $run));

        return ['checks' => $checks, 'differences' => array_values(array_filter($checks, fn ($check) => (string) $check['source'] !== (string) $check['target']))];
    }
}
