<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\MySqlConnection;

/** The site's database connection: a MySQL connection whose reads follow the limits of the signed-in account (ScopedGrammar). */
final class ScopedConnection extends MySqlConnection
{
    protected function getDefaultQueryGrammar(): ScopedGrammar
    {
        return new ScopedGrammar($this);
    }
}
