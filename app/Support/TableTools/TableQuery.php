<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Support\CenterContext;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * Builds a list from its definition and an untrusted state (Livewire properties or an export snapshot). The rules, for the screen and the
 * file alike:
 * - rows come only from the centers where the account holds the list's capability (and reports.export for a file), within the request's
 *   permitted centers;
 * - a column or filter with its own capability is usable only when the account holds it in every one of those centers;
 * - filters accept only their listed values; sort accepts only a sortable column key; the search box only looks in usable columns.
 */
final class TableQuery
{
    public const EXPORT_CAPABILITY = 'reports.export';

    private const KEY = '/\A[a-z][a-z0-9_]{0,40}\z/';

    public function __construct(private AccountAccess $access, private CenterContext $context) {}

    /** @return list<int> the centers whose rows the account may see in the list (or export, with $export) */
    public function centers(Account $account, TableDefinition $definition, bool $export = false): array
    {
        $ids = $this->access->centers($account, $definition->capability())->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($export) {
            $ids = array_intersect($ids, $this->access->centers($account, self::EXPORT_CAPABILITY)->pluck('id')->map(fn ($id) => (int) $id)->all());
        }
        if ($this->context->active()) {
            $ids = array_intersect($ids, $this->context->centerIds());
        }
        sort($ids);

        return array_values($ids);
    }

    /** @param  array<string, mixed>  $input  search, filters, sort, dir, columns */
    public function prepare(Account $account, TableDefinition $definition, array $input, bool $export = false): PreparedTable
    {
        $centers = $this->centers($account, $definition, $export);
        abort_if($centers === [], 403);

        $held = fn (?string $capability) => $capability === null
            || array_reduce($centers, fn (bool $all, int $center) => $all && $this->access->check($account, $center, $capability), true);

        $columns = [];
        foreach ($definition->columns() as $column) {
            if (preg_match(self::KEY, $column->key) !== 1 || isset($columns[$column->key])) {
                throw new LogicException("Invalid or repeated column key in {$definition->key()}.");
            }
            if ($held($column->capability)) {
                $columns[$column->key] = $column;
            }
        }

        $filters = [];
        $chosenFilters = [];
        $askedFilters = is_array($input['filters'] ?? null) ? $input['filters'] : [];
        foreach ($definition->filters() as $filter) {
            if (! $held($filter->capability)) {
                continue;
            }
            $options = ($filter->options)($centers);
            $filters[$filter->key] = ['filter' => $filter, 'options' => $options];
            $value = $askedFilters[$filter->key] ?? null;
            if ((is_string($value) || is_int($value)) && in_array((string) $value, array_map('strval', array_keys($options)), true)) {
                $chosenFilters[$filter->key] = (string) $value;
            }
        }

        $asked = is_array($input['columns'] ?? null) ? array_filter($input['columns'], 'is_string') : [];
        $visibleKeys = array_values(array_filter(array_keys($columns), fn ($key) => in_array($key, $asked, true)));
        if ($visibleKeys === []) {
            $visibleKeys = array_values(array_map(fn (Column $c) => $c->key, array_filter($columns, fn (Column $c) => $c->visible)));
        }
        $visible = array_map(fn ($key) => $columns[$key], $visibleKeys);

        $sortable = [];
        foreach ($columns as $column) {
            if ($column->sortable && $column->select !== null) {
                $sortable[$column->key] = $column->select;
            }
        }
        [$sort, $dir] = TableSort::clean($input['sort'] ?? null, $input['dir'] ?? null, array_keys($sortable));
        $search = is_string($input['search'] ?? null) ? mb_substr(trim($input['search']), 0, TableSearch::MAX_LENGTH) : '';

        $state = new TableState($search, $chosenFilters, $sort, $dir, $visibleKeys);
        $query = $this->build($definition, $state, $centers, array_values($columns), $filters, $sortable);

        return new PreparedTable($definition, $centers, array_values($columns), $visible, $filters, $state, $query);
    }

    /**
     * @param  list<int>  $centers
     * @param  list<Column>  $columns
     * @param  array<string, array{filter: Filter, options: array<string|int, string>}>  $filters
     * @param  array<string, string>  $sortable
     */
    private function build(TableDefinition $definition, TableState $state, array $centers, array $columns, array $filters, array $sortable): Builder
    {
        $query = $definition->base()->whereIn($definition->centerColumn(), $centers);
        foreach ($columns as $column) {
            if ($column->select !== null) {
                $query->selectRaw($column->select.' as '.$query->getGrammar()->wrap($column->key));
            }
        }
        foreach ($state->filters as $key => $value) {
            $query->where(fn (Builder $q) => ($filters[$key]['filter']->apply)($q, $value));
        }
        if ($state->search !== '') {
            $searched = array_values(array_map(fn (Column $c) => $c->select, array_filter($columns, fn (Column $c) => $c->searchable && $c->select !== null)));
            TableSearch::apply($query, $searched, $state->search, $definition->searchAlso());
        }
        TableSort::apply($query, $sortable, $state->sort, $state->dir);
        $definition->defaultOrder($query);

        return $query;
    }
}
