<?php

namespace App\Services\Transfer;

use App\Support\UnifiedSchema;

final class Preflight
{
    public function inspect(LegacySource $source, SamplePlan $sample): array
    {
        $schema = UnifiedSchema::load();
        $blockers = [];
        $checks = [
            ['family_partner', ['family_id'], 'IsActive', 'multiple_active_enrollments'],
            ['person_family', ['family_id'], 'isReceiver', 'multiple_receivers'],
            ['person_state', ['family_id', 'person_id'], 'current_state', 'multiple_current_statuses'],
            ['person_maritalstatus', ['person_id'], 'current_state', 'multiple_current_marital_statuses'],
        ];
        foreach ($checks as [$table, $keys, $flag, $reason]) {
            $rows = $sample->query($table)->where($flag, 1)->select($keys)->selectRaw('COUNT(*) AS row_count')->groupBy($keys)->havingRaw('COUNT(*) > 1')->get();
            foreach ($rows as $row) {
                $blockers[] = ['reason' => $reason, 'table' => $table, 'keys' => (array) $row];
            }
        }
        foreach ($schema['tables'] as $target => $definition) {
            $table = $definition['source'] ?? '';
            if (! isset($source->columns[$table]) || ! empty($definition['unpivot']) || $target === 'complaints') {
                continue;
            }
            foreach ($definition['columns'] as $column) {
                if ($column['nullable'] || ! isset($column['source']) || $column['source'] === '*'
                    || in_array($column['transform'] ?? '', ['hash', 'role', 'score_snapshot'], true)) {
                    continue;
                }
                $field = UnifiedSchema::sourceColumn($column['source']);
                if ($column['type'] === 'fk' && ($column['transform'] ?? null) !== 'account_by_name') {
                    $parent = $schema['tables'][$column['references']]['source'] ?? null;
                    if ($parent && isset($source->columns[$parent])) {
                        $missing = $sample->query($table)->whereNotNull($table.'.'.$field)->whereNotExists(function ($q) use ($table, $field, $parent): void {
                            $q->selectRaw('1')->from($parent.' as legacy_parent')->whereColumn('legacy_parent.id', $table.'.'.$field);
                        })->count();
                        if ($missing > 0) {
                            $blockers[] = ['reason' => 'required_reference_orphan', 'table' => $table, 'column' => $field,
                                'target' => $target.'.'.$column['name'], 'rows' => $missing];
                        }
                    }
                }
                $query = $sample->query($table)->whereNull($field);
                if (in_array($target, ['partners', 'programs'], true)) {
                    $query->where('id', '<>', 0);
                }
                $count = $query->count();
                if ($count > 0) {
                    $blockers[] = ['reason' => 'required_source_null', 'table' => $table, 'column' => $field,
                        'target' => $target.'.'.$column['name'], 'rows' => $count];
                }
            }
            $columns = array_column($definition['columns'], null, 'name');
            foreach ($definition['unique'] ?? [] as $unique) {
                $fields = [];
                foreach (array_diff($unique, ['center_id']) as $field) {
                    if (! isset($columns[$field]['source']) || isset($columns[$field]['generated'])) {
                        $fields = [];
                        break;
                    }
                    $fields[] = UnifiedSchema::sourceColumn($columns[$field]['source']);
                }
                if ($fields === []) {
                    continue;
                }
                $query = $sample->query($table)->select($fields)->selectRaw('COUNT(*) AS row_count');
                foreach ($fields as $field) {
                    $query->whereNotNull($field);
                }
                $duplicates = $query->groupBy($fields)->havingRaw('COUNT(*) > 1')->get();
                foreach ($duplicates as $duplicate) {
                    $blockers[] = ['reason' => 'unique_mapping_conflict', 'table' => $table, 'target' => $target, 'keys' => (array) $duplicate];
                }
            }
        }
        $counts = [];
        foreach ($source->columns as $table => $_) {
            $counts[$table] = ['source' => $source->table($table)->count(), 'selected' => $sample->query($table)->count()];
        }
        $duplicates = $sample->query('signature_list')->select(['partner_distribution_id', 'family_id'])->selectRaw('COUNT(*) AS row_count')->groupBy(['partner_distribution_id', 'family_id'])->havingRaw('COUNT(*) > 1')->get()->map(fn ($r) => (array) $r)->all();
        $boundary = $source->table('family_livingwith')->where(fn ($q) => $q->whereIn('family_id1', $sample->families)->orWhereIn('family_id2', $sample->families))->count() - $counts['family_livingwith']['selected'];

        return ['schema_sha256' => $schema['sha256'], 'sample' => $sample->summary(), 'counts' => $counts, 'blockers' => $blockers,
            'duplicate_payout_rows' => $duplicates, 'cohabitations_outside_sample' => $boundary,
            'ready' => $blockers === [], 'archive_binding' => 'Archive hash records the supplied file; source content must be independently verified against that archive before final migration.'];
    }
}
