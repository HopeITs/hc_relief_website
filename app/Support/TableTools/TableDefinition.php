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

    /** The id column of the same table. */
    public function idColumn(): string
    {
        return str_replace('center_id', 'id', $this->centerColumn());
    }

    /** FROM, joins and the rows that never show (soft-deleted, for example). Select only what links need (f.id); columns are added. */
    abstract public function base(): Builder;

    /** A join-order hint written before the ids and the count of a page; empty leaves the database to choose. */
    public function joinHint(TableState $state): string
    {
        return '';
    }

    /**
     * The number of rows when it is cheaper to count them another way than the list query; null counts the list query.
     *
     * @param  list<int>  $centers
     */
    public function total(TableState $state, array $centers): ?int
    {
        return null;
    }

    /**
     * The ids of one page, in order, when there is a cheaper way than sorting the whole list; null reads them from the list query.
     *
     * @param  list<int>  $centers
     * @return list<int>|null
     */
    public function pageIds(TableState $state, array $centers, int $page, int $perPage): ?array
    {
        return null;
    }

    /** @return list<Column> in display order */
    abstract public function columns(): array;

    /** @return list<Filter> */
    public function filters(): array
    {
        return [];
    }

    /** A stable order ending with a unique column, used after the chosen sort and when none is chosen. */
    abstract public function defaultOrder(Builder $query): void;

    /** The definition for what else the screen chose (the receipt period of the families); called with the untrusted input before anything is read. */
    public function with(array $input): static
    {
        return $this;
    }

    /** @return list<Group> how the summary view may divide the list; empty = no summary view */
    public function groups(): array
    {
        return [];
    }

    /** @return list<string> the number columns the summary view may add up */
    public function measures(): array
    {
        return [];
    }

    /** @return list<array<string, mixed>> what with() took, for the audit entry of a file */
    public function auditDetails(): array
    {
        return [];
    }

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
