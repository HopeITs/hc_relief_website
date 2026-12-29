<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Services\Exports\SpreadsheetWriter;
use App\Services\Exports\TableExporter;
use App\Support\TableTools\ExportSnapshot;
use App\Support\TableTools\PreparedTable;
use App\Support\TableTools\TableDefinition;
use App\Support\TableTools\TableQuery;
use App\Support\TableTools\TableSort;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

/**
 * A Livewire list built on a TableDefinition: search box, choice filters, header sort, column picker and Excel/CSV export, all checked
 * on the server for every request (the public properties are untrusted input). The view uses <x-table.tools> and <x-table.grid> (or its
 * own rows) with the array from table().
 *
 * The component gives tableDefinition() (the class of its list). The search text never enters an address: the export goes through a
 * single-use ExportSnapshot.
 */
trait WithTable
{
    use TogglesFilters;
    use WithPagination;

    public string $search = '';

    /** @var array<string, mixed> filter key => value, list of values or from/to; checked by TableQuery */
    public array $filters = [];

    public ?string $sort = null;

    public string $dir = 'asc';

    /** @var list<string> chosen column keys; empty = the list's defaults */
    public array $columns = [];

    public ?string $exportError = null;

    /** @var list<int|string> ids of the ticked rows, kept from page to page; another search or filter starts a new choice */
    public array $picked = [];

    #[Locked]
    public string $pickedFrom = '';

    /** @return class-string<TableDefinition> */
    abstract protected function tableDefinition(): string;

    protected function tablePerPage(): int
    {
        return 25;
    }

    public function updatedSearch(): void
    {
        $this->reset('askUnknown', 'askDone');
        $this->resetPage();
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $key): void
    {
        [$this->sort, $this->dir] = TableSort::next($this->sort, $this->dir, $key);
        $this->resetPage();
    }

    /** From the phone "sort by" list: "", "key" or "-key". */
    public function sortTo(string $value): void
    {
        $key = ltrim($value, '-');
        [$this->sort, $this->dir] = $key === '' ? [null, 'asc'] : [$key, str_starts_with($value, '-') ? 'desc' : 'asc'];
        $this->resetPage();
    }

    public function toggleColumn(string $key): void
    {
        $table = $this->preparedTable();
        $keys = array_map(fn ($column) => $column->key, $table->columns);
        if (! in_array($key, $keys, true)) {
            return;
        }
        $chosen = $table->state->columns;
        $chosen = in_array($key, $chosen, true) ? array_values(array_diff($chosen, [$key])) : [...$chosen, $key];
        // At least one column stays; the order is always the list's own.
        $this->columns = $chosen === [] ? $table->state->columns : array_values(array_filter($keys, fn ($k) => in_array($k, $chosen, true)));
    }

    public function resetColumns(): void
    {
        $this->columns = [];
    }

    public function clearTable(): void
    {
        $this->reset(['search', 'filters', 'sort', 'dir', 'exportError', 'ask', 'askUnknown', 'askDone']);
        $this->resetPage();
    }

    /** The file of the whole list as it is searched and filtered, or of the ticked rows only. */
    public function exportList(string $format, bool $picked = false): void
    {
        abort_if($picked && $this->picked === [], 422);
        $input = $picked ? ['search' => '', 'filters' => [], 'only' => array_slice($this->picked, 0, TableExporter::MAX_ROWS)] + $this->tableInput() : $this->tableInput();
        abort_unless(in_array($format, SpreadsheetWriter::FORMATS, true), 422);
        $definition = app($this->tableDefinition());
        $this->exportError = match (app(TableExporter::class)->check(auth()->user(), $definition, $input)) {
            'denied' => __('tables.export_denied'),
            'too_large' => __('tables.export_too_large', ['max' => number_format(TableExporter::MAX_ROWS)]),
            default => null,
        };
        if ($this->exportError !== null) {
            return;
        }
        $token = ExportSnapshot::put((int) auth()->id(), $definition->key(), $input);
        $this->redirect(route('exports.table', ['locale' => app()->getLocale(), 'list' => $definition->key(), ExportSnapshot::PARAMETER => $token, 'format' => $format]));
    }

    /** @return array<string, mixed> */
    protected function tableInput(): array
    {
        return ['search' => $this->search, 'filters' => $this->filters, 'sort' => $this->sort, 'dir' => $this->dir, 'columns' => $this->columns];
    }

    protected function preparedTable(): PreparedTable
    {
        return app(TableQuery::class)->prepare(auth()->user(), app($this->tableDefinition()), $this->tableInput());
    }

    /**
     * Everything the view needs. The checked state is written back, so a dropped filter or sort is not shown as active.
     *
     * @return array{table: PreparedTable, rows: LengthAwarePaginator, canExport: bool, all: ?int} all: how many there are without the search and filters, when there are any
     */
    protected function table(): array
    {
        $table = $this->preparedTable();
        $this->filters = $table->state->filters;
        [$this->sort, $this->dir] = [$table->state->sort, $table->state->dir];
        $from = md5(serialize([$table->definition->key(), $table->state->search, $table->state->filters]));
        if ($this->pickedFrom !== $from) {
            $this->picked = [];
            $this->pickedFrom = $from;
        }
        $canExport = app(TableQuery::class)->centers(auth()->user(), $table->definition, export: true) !== [];

        $narrowed = $table->state->search !== '' || $table->state->filters !== [];

        return ['table' => $table, 'rows' => $table->paginate($this->tablePerPage()), 'canExport' => $canExport,
            'all' => $narrowed ? app(TableQuery::class)->prepare(auth()->user(), app($this->tableDefinition()), [])->count() : null];
    }
}
