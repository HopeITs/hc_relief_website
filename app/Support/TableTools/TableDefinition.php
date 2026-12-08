<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Closure;
use Illuminate\Database\Query\Builder;

/**
 * The fixed contract of a server-paginated list that can be searched, filtered, sorted, have its columns chosen and be exported. A module
 * writes one subclass per list and registers it in TableRegistry; the screen (WithTable) and the export route (TableExportController)
 * both build their rows through TableQuery from the same definition and state, so the file always matches the screen.
 *
 * Every piece of SQL lives here, in code. The request only ever names a column key, a filter key and one of that filter's values.
 * TableQuery adds the center restriction (centerColumn() in the centers where the account holds capability()), the column selects,
 * filters, search and sort; the definition gives the joins and the default order.
 */
abstract class TableDefinition
{
    /** Unique list key, [a-z_]+; also the export file name and the audit detail. */
    abstract public function key(): string;

    /** Translation key of the list's title. */
    abstract public function title(): string;

    /** The capability needed to see the list (families.view, ...). Exporting also needs reports.export in the same centers. */
    abstract public function capability(): string;

    /** The qualified center column of the main table (f.center_id). */
    abstract public function centerColumn(): string;

    /** FROM, joins and the rows that never show (soft-deleted, for example). Select only what links need (f.id); columns are added. */
    abstract public function base(): Builder;

    /** @return list<Column> in display order */
    abstract public function columns(): array;

    /** @return list<Filter> */
    public function filters(): array
    {
        return [];
    }

    /** A stable order ending with a unique column, used after the chosen sort and when none is chosen. */
    abstract public function defaultOrder(Builder $query): void;

    /** Extra OR conditions for one search word (an exact record number, a related table). @return (Closure(Builder, string): void)|null */
    public function searchAlso(): ?Closure
    {
        return null;
    }

    /** The download file name, without extension ([A-Za-z0-9_-]). */
    public function exportName(): string
    {
        return $this->key();
    }
}
