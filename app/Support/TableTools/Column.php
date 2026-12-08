<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Closure;

/**
 * One column of a list, written in the list's TableDefinition (code only).
 *
 * - `select`: the SQL expression read into the row as the column key (also what sort and search use). Null for a column computed in PHP
 *   from other selected values through `value`; such a column can be neither sorted nor searched.
 * - `sortable` / `searchable`: whether the header sorts by it and the search box looks in it.
 * - `capability`: shown, sorted, searched and exported only when the account holds it in every center of the list (contacts.view for
 *   phones, for example). A hidden column never narrows the rows either, so search cannot be used to probe it.
 * - `numeric`: right-aligned and written as a number in Excel. `visible`: shown before the user picks columns.
 */
final class Column
{
    /** @param  (Closure(object): (string|int|float|bool|null))|null  $value */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly ?string $select = null,
        public readonly bool $sortable = false,
        public readonly bool $searchable = false,
        public readonly bool $numeric = false,
        public readonly ?string $capability = null,
        public readonly bool $visible = true,
        public readonly ?Closure $value = null,
    ) {}

    /** The cell text (or number) of a row, the same on screen and in the file. */
    public function value(object $row): string|int|float|bool|null
    {
        return $this->value !== null ? ($this->value)($row) : ($row->{$this->key} ?? null);
    }

    public function heading(): string
    {
        return __($this->label);
    }
}
