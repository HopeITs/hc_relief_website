<?php

namespace App\Services\LegacyScoring;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/** Importers use DB::table; application model APIs cannot mutate the archive. */
final class ReadOnlyArchiveBuilder extends Builder
{
    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('The legacy scoring archive is read only.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('The legacy scoring archive is read only.');
    }

    public function update(array $values)
    {
        throw new LogicException('The legacy scoring archive is read only.');
    }

    public function delete()
    {
        throw new LogicException('The legacy scoring archive is read only.');
    }

    public function forceDelete()
    {
        throw new LogicException('The legacy scoring archive is read only.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('The legacy scoring archive is read only.');
    }

    public function __call($method, $parameters)
    {
        if (in_array(strtolower($method), ['insert', 'insertgetid', 'insertorignore', 'insertusing', 'insertorignoreusing', 'updateorinsert', 'updatefrom', 'increment', 'decrement', 'incrementeach', 'decrementeach', 'truncate'], true)) {
            throw new LogicException('The legacy scoring archive is read only.');
        }

        return parent::__call($method, $parameters);
    }
}
