<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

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

    /** How many rows the list has in this state. */
    public function count(): int
    {
        $cheaper = $this->state->only === null ? $this->definition->total($this->state, $this->centers) : null;
        if ($cheaper !== null) {
            return $cheaper;
        }
        $hint = $this->definition->joinHint($this->state);

        return (int) ($hint === '' ? $this->query()->getCountForPagination() : $this->query()->reorder()->select(DB::raw($hint.' COUNT(*) AS total'))->value('total'));
    }

    /**
     * One page of the list. The ids of the page are read first and the columns after, so a column that costs a query of its own is
     * worked out for the rows shown, not for every row of the list before it is sorted.
     */
    public function paginate(int $perPage): LengthAwarePaginator
    {
        $page = Paginator::resolveCurrentPage();
        $id = $this->definition->idColumn();
        $hint = $this->definition->joinHint($this->state);
        $total = $this->count();
        $cheaper = $total === 0 || $this->state->only !== null ? null : $this->definition->pageIds($this->state, $this->centers, $page, $perPage);
        $ids = $total === 0 ? [] : $cheaper ?? $this->query()->select(DB::raw(trim($hint.' '.$id).' AS id'))->forPage($page, $perPage)->pluck('id')->all();
        $rows = $ids === [] ? collect() : $this->query()->whereIn($id, $ids)->get();

        return new LengthAwarePaginator($rows, $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']);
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
