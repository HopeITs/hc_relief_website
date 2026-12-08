<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Illuminate\Database\Query\Builder;

/** A list ready to read: the account's centers, the columns and filters it may use, the checked state and the query built from them. */
final class PreparedTable
{
    /**
     * @param  list<int>  $centers
     * @param  list<Column>  $columns  every column the account may use
     * @param  list<Column>  $visible  the chosen ones, in display order
     * @param  array<string, array{filter: Filter, options: array<string|int, string>}>  $filters
     */
    public function __construct(
        public readonly TableDefinition $definition,
        public readonly array $centers,
        public readonly array $columns,
        public readonly array $visible,
        public readonly array $filters,
        public readonly TableState $state,
        private readonly Builder $query,
    ) {}

    /** A fresh copy of the rows query (paginate, count or cursor it freely). */
    public function query(): Builder
    {
        return clone $this->query;
    }

    /** @return array<string, string> sortable visible column key => heading */
    public function sortable(): array
    {
        $out = [];
        foreach ($this->visible as $column) {
            if ($column->sortable && $column->select !== null) {
                $out[$column->key] = $column->heading();
            }
        }

        return $out;
    }
}
