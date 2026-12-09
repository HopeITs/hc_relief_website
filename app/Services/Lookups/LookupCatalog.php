<?php

namespace App\Services\Lookups;

use App\Support\UnifiedSchema;

final class LookupCatalog
{
    private ?array $schema = null;

    public function schema(): array
    {
        return $this->schema ??= UnifiedSchema::load()['tables'];
    }

    /** Only approved, named lookup tables, programs and attachment categories may be edited. */
    public function tables(): array
    {
        return array_filter($this->schema(), fn (array $table, string $name) => in_array($name, ['programs', 'attachment_categories'], true) || ($table['group'] === 'lookups' && in_array('name_ar', array_column($table['columns'], 'name'), true)), ARRAY_FILTER_USE_BOTH);
    }

    public function definition(string $table): array
    {
        abort_unless(isset($this->tables()[$table]), 404);

        return $this->tables()[$table];
    }

    public function fields(string $table): array
    {
        return array_values(array_filter($this->definition($table)['columns'], fn (array $column) => ! in_array($column['name'], ['id', 'center_id', 'created_at', 'updated_at', 'logo_path', 'applies_to'], true)));
    }

    public function defaults(string $table): array
    {
        $values = [];
        foreach ($this->fields($table) as $field) {
            $values[$field['name']] = match ($field['type']) {
                'bool' => $field['name'] === 'is_active',
                'int' => 0,
                'enum:none,general,motor,visual,hearing,cancer' => 'none',
                default => '',
            };
        }

        return $values;
    }
}
