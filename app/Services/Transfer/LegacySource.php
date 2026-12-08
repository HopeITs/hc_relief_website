<?php

namespace App\Services\Transfer;

use App\Support\UnifiedSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** An immutable snapshot; no legacy routines or triggers are executed. */
class LegacySource
{
    private Connection $connection;

    public array $columns = [];

    public function open(string $database): void
    {
        $this->columns = [];
        if (! preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $database)) {
            throw new RuntimeException('Invalid source database name.');
        }
        $target = DB::connection()->getConfig();
        $source = config('transfer.source') + ['database' => $database];
        if ($database === ($target['database'] ?? '')) {
            throw new RuntimeException('Source and target must be separate databases.');
        }
        config(['database.connections.f2f_source' => $source]);
        DB::purge('f2f_source');
        $this->connection = DB::connection('f2f_source');
        $this->connection->statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->connection->statement('SET SESSION TRANSACTION READ ONLY');
        $this->connection->beginTransaction();
        foreach ($this->connection->select('SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.columns WHERE TABLE_SCHEMA = ? ORDER BY ORDINAL_POSITION', [$database]) as $column) {
            $this->columns[$column->t][] = $column->c;
        }
        $expected = [];
        foreach (file(base_path('docs/planning/m1/source-columns.tsv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            [$table, $column] = explode("\t", $line);
            $expected[$table][] = $column;
        }
        $ignored = UnifiedSchema::load()['not_imported'];
        foreach ($expected as $table => $columns) {
            if (isset($ignored[$table])) {
                continue;
            }
            if (array_diff($columns, $this->columns[$table] ?? [])) {
                throw new RuntimeException("Source schema mismatch: {$table} has missing columns.");
            }
        }
    }

    public function table(string $table): Builder
    {
        if (! isset($this->columns[$table])) {
            throw new RuntimeException("Unknown source table {$table}.");
        }

        return $this->connection->table($table);
    }

    public function close(): void
    {
        if (isset($this->connection) && $this->connection->transactionLevel() > 0) {
            $this->connection->rollBack();
        }
        DB::disconnect('f2f_source');
    }
}
