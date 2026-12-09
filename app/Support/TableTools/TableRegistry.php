<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use App\Tables\FamiliesTable;

/**
 * The lists that can be exported, by key. A module adds its definition class to LISTS when its screen is merged (one line, reviewed with
 * its routes). register() exists for tests and is not used by the application.
 */
final class TableRegistry
{
    /** @var list<class-string<TableDefinition>> */
    public const LISTS = [FamiliesTable::class, \App\Services\People\PeopleTable::class, \App\Tables\VisitsTable::class];

    /** @var array<string, class-string<TableDefinition>> */
    private static array $extra = [];

    /** @param  class-string<TableDefinition>  $class */
    public static function register(string $class): void
    {
        self::$extra[app($class)->key()] = $class;
    }

    public static function forget(): void
    {
        self::$extra = [];
    }

    public static function get(string $key): ?TableDefinition
    {
        foreach ([...self::LISTS, ...array_values(self::$extra)] as $class) {
            $definition = app($class);
            if ($definition->key() === $key) {
                return $definition;
            }
        }

        return null;
    }
}
