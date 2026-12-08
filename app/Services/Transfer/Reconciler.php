<?php

namespace App\Services\Transfer;

use App\Support\UnifiedSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Durable target fingerprints plus independent source counts and monetary checks for the sample. */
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

    public function sourceChecks(SamplePlan $sample, int $center): array
    {
        $checks = [];
        $schema = UnifiedSchema::load();
        foreach ($schema['tables'] as $target => $definition) {
            $source = $definition['source'] ?? null;
            if (! $source || ! empty($definition['unpivot']) || ! in_array($definition['scope'], ['center'], true)
                || in_array($target, ['complaints', 'family_cohabitations'], true)) {
                continue;
            }
            $query = $sample->query($source);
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
                foreach ($sample->query($source)->cursor() as $row) {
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
                    $sum = $sample->query($source)->selectRaw("COALESCE(SUM(CAST(`{$field}` AS DECIMAL(15,2))), 0) AS total")->value('total');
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

        return ['checks' => $checks, 'differences' => array_values(array_filter($checks, fn ($check) => (string) $check['source'] !== (string) $check['target']))];
    }
}
