<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Applies the owner-approved v4 amendment to databases that already ran the v2/v3 baseline. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legacy_scoring_rules', function (Blueprint $table): void {
            $table->decimal('mark', 15, 4)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('legacy_scoring_rules')->whereRaw('ABS(mark) >= 1000000')->exists()) {
            throw new RuntimeException('Archived values exceed v3 precision; refusing a lossy rollback.');
        }
        Schema::table('legacy_scoring_rules', function (Blueprint $table): void {
            $table->decimal('mark', 10, 4)->change();
        });
    }
};
