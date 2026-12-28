<?php

declare(strict_types=1);

namespace App\Support\TableTools;

/** What the user asked of a list, already checked against its definition and the account's centers (built by TableQuery only). */
final class TableState
{
    /**
     * @param  array<string, string|array<int|string, string>>  $filters  filter key => accepted value, values or from/to
     * @param  list<string>  $columns  chosen visible column keys, in display order
     * @param  list<int>|null  $only  the ticked rows, when the list is narrowed to them; null is the whole list
     */
    public function __construct(
        public readonly string $search,
        public readonly array $filters,
        public readonly ?string $sort,
        public readonly string $dir,
        public readonly array $columns,
        public readonly ?array $only = null,
    ) {}

    /** @return array{search: string, filters: array<string, string>, sort: ?string, dir: string, columns: list<string>} */
    public function toArray(): array
    {
        return ['search' => $this->search, 'filters' => $this->filters, 'sort' => $this->sort, 'dir' => $this->dir, 'columns' => $this->columns];
    }
}
