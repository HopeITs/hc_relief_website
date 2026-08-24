<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Imports the legacy `family` data (from family.sql) into the current schema.
 *
 * Seeds only tables that have a Filament resource: families, plus placeholder
 * parishes/streets for the referenced foreign keys (rename them later in the
 * Parishes / Regions screens). 0000-00-00 dates are nulled and the legacy
 * Approved/InEvaluation/LivingWithFamily flags are mapped to booleans.
 *
 * The SQL file is split into small statements (marked with "-- @@SPLIT@@") and
 * each is run separately, so no single query exceeds MySQL's max_allowed_packet.
 *
 * Run: php artisan db:seed --class=LegacyFamilySeeder
 */
class LegacyFamilySeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/sql/legacy_family_seed.sql');

        if (! is_file($path)) {
            $this->command?->error("Seed file not found: {$path}");

            return;
        }

        $statements = [];

        foreach (explode('-- @@SPLIT@@', file_get_contents($path)) as $segment) {
            // Drop comment lines; skip segments that carry no actual SQL (e.g. the banner).
            $sql = trim(implode("\n", array_filter(
                explode("\n", $segment),
                static fn (string $line): bool => ! str_starts_with(ltrim($line), '--'),
            )));

            if ($sql !== '') {
                $statements[] = $sql;
            }
        }

        DB::transaction(function () use ($statements): void {
            foreach ($statements as $statement) {
                DB::unprepared($statement);
            }
        });

        $this->command?->info('Legacy families imported ('.count($statements).' statements).');
    }
}
