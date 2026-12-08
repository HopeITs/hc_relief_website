<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Applies the owner-approved v3 amendment to databases that already ran the v2 baseline. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_member_count_snapshots', function (Blueprint $table): void {
            $table->smallInteger('beneficiaries_count')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('family_member_count_snapshots')->whereNull('beneficiaries_count')->exists()) {
            throw new RuntimeException('Resolve unknown beneficiary counts before reverting to schema v2.');
        }
        Schema::table('family_member_count_snapshots', function (Blueprint $table): void {
            $table->smallInteger('beneficiaries_count')->nullable(false)->change();
        });
    }
};
