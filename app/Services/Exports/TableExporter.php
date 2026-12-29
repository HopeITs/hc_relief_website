<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Support\TableTools\Column;
use App\Support\TableTools\PreparedTable;
use App\Support\TableTools\TableDefinition;
use App\Support\TableTools\TableQuery;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The export of a list (Excel or CSV), with the same rows and chosen columns as the screen. It needs the list's capability and
 * reports.export in the same centers; rows of other centers never enter the file. Every attempt is recorded in account_audit_events as
 * `exports.table`: refused (denied), too large (failed) or written (succeeded, with the list, format, row count, columns, filter values
 * and sort; the search text itself is never stored).
 */
final class TableExporter
{
    public const EVENT = 'exports.table';

    public const MAX_ROWS = 50000;

    public function __construct(private TableQuery $tables, private SpreadsheetWriter $writer, private AccountAuditTrail $audit) {}

    /** @return 'allowed'|'denied'|'too_large' whether the account could export this state now (used by the screen before redirecting) */
    public function check(Account $account, TableDefinition $definition, array $state): string
    {
        if ($this->tables->centers($account, $definition, export: true) === []) {
            return 'denied';
        }

        return $this->tables->prepare($account, $definition, $state, export: true)->query()->count() > self::MAX_ROWS ? 'too_large' : 'allowed';
    }

    /** @param  array<string, mixed>  $state  search, filters, sort, dir, columns as the screen holds them */
    public function download(Account $account, TableDefinition $definition, array $state, string $format): StreamedResponse
    {
        abort_unless(in_array($format, SpreadsheetWriter::FORMATS, true), 404);
        $actor = (int) $account->getKey();
        $centers = $this->tables->centers($account, $definition, export: true);
        if ($centers === []) {
            $this->audit->record($actor, self::EVENT, 'denied', null, null, null, null);
            abort(403);
        }

        $table = $this->tables->prepare($account, $definition, $state, export: true);
        $center = count($table->centers) === 1 ? $table->centers[0] : null;
        $count = $table->query()->count();
        if ($count > self::MAX_ROWS) {
            $this->audit->record($actor, self::EVENT, 'failed', $center);
            abort(422, __('tables.export_too_large', ['max' => number_format(self::MAX_ROWS)]));
        }
        $this->audit->record($actor, self::EVENT, 'succeeded', $center, null, null, $this->details($table, $format, $count));

        $columns = $table->visible;
        $rows = (function () use ($table, $columns) {
            foreach ($table->query()->cursor() as $row) {
                yield array_map(fn (Column $column) => $column->value($row), $columns);
            }
        })();
        $numeric = array_keys(array_filter($columns, fn (Column $column) => $column->numeric));

        return $this->writer->stream($format, $definition->exportName(), __($definition->title()),
            array_map(fn (Column $column) => $column->heading(), $columns), $rows, $numeric, app()->getLocale() === 'ar');
    }

    /** @return list<array<string, mixed>> */
    private function details(PreparedTable $table, string $format, int $count): array
    {
        $state = $table->state;
        $details = [
            ['field' => 'list', 'after' => $table->definition->key()],
            ['field' => 'format', 'after' => $format],
            ['field' => 'rows', 'after' => $count],
            ['field' => 'centers', 'after' => implode(',', $table->centers)],
            ['field' => 'columns', 'after' => implode(',', $state->columns)],
        ];
        if ($state->sort !== null) {
            $details[] = ['field' => 'sort', 'after' => $state->sort.' '.$state->dir];
        }
        foreach ($state->filters as $key => $value) {
            $details[] = ['field' => 'filters.'.$key, 'after' => is_array($value) ? implode(isset($value['from']) ? '..' : ',', $value) : $value];
        }
        array_push($details, ...$table->definition->auditDetails());
        if ($state->only !== null) {
            $details[] = ['field' => 'picked', 'after' => count($state->only)];
        }
        if ($state->search !== '') {
            $details[] = ['field' => 'search', 'hidden' => true];
        }

        return $details;
    }
}
