<?php

namespace App\Services\LegacyScoring;

use LogicException;

trait ReadOnlyArchive
{
    public function newEloquentBuilder($query)
    {
        return new ReadOnlyArchiveBuilder($query);
    }

    public function save(array $options = [])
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

    public function restore()
    {
        throw new LogicException('The legacy scoring archive is read only.');
    }
}
