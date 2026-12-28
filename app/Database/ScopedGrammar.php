<?php

declare(strict_types=1);

namespace App\Database;

use App\Support\DataScope;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\JoinClause;
use WeakMap;

/**
 * Adds the limit of the signed-in account (DataScope) to every table a SELECT reads: to the WHERE of its main table, to the ON of each
 * joined one, and the same in every sub-query. An outer join therefore keeps its row and only loses the hidden record.
 * UPDATE and DELETE are left alone: the services read and lock the row first, and that read is limited.
 */
final class ScopedGrammar extends MySqlGrammar
{
    /** @var WeakMap<Builder, true> queries whose own tables are not limited: nested groups (their query is), updates and deletes */
    private WeakMap $plain;

    public function __construct(Connection $connection)
    {
        parent::__construct($connection);
        $this->plain = new WeakMap;
    }

    public function compileWheres(Builder $query)
    {
        $sql = parent::compileWheres($query);
        $rule = isset($this->plain[$query]) ? null : $this->rule($query instanceof JoinClause ? $query->table : $query->from);
        if ($rule === null) {
            return $sql;
        }
        $word = $query instanceof JoinClause ? 'on' : 'where';

        return $sql === '' ? "$word ($rule)" : "$word ($rule) and (".substr($sql, strlen($word) + 1).')';
    }

    private function rule(mixed $table): ?string
    {
        $name = $table instanceof Expression ? (string) $table->getValue($this) : (string) $table;
        // The table first: reading the limit itself is a query too, of a table that has none.
        if (preg_match('/^`?([a-z_]+)`?(?:\s+(?:as\s+)?`?([A-Za-z0-9_]+)`?)?/i', trim($name), $m) !== 1 || ! DataScope::limits($m[1])) {
            return null;
        }
        $alias = isset($m[2]) && ! in_array(strtolower($m[2]), ['force', 'use', 'ignore', 'straight_join'], true) ? $m[2] : $m[1];

        return DataScope::current()?->condition($m[1], $alias);
    }

    protected function whereNested(Builder $query, $where)
    {
        $this->plain[$where['query']] = true;

        return parent::whereNested($query, $where);
    }

    public function compileUpdate(Builder $query, array $values)
    {
        return $this->unlimited($query, fn () => parent::compileUpdate($query, $values));
    }

    public function compileDelete(Builder $query)
    {
        return $this->unlimited($query, fn () => parent::compileDelete($query));
    }

    private function unlimited(Builder $query, \Closure $compile): string
    {
        $all = [$query, ...($query->joins ?? [])];
        foreach ($all as $one) {
            $this->plain[$one] = true;
        }
        try {
            return $compile();
        } finally {
            foreach ($all as $one) {
                unset($this->plain[$one]);
            }
        }
    }
}
