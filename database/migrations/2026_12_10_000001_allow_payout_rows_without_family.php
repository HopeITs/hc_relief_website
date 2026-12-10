<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Applies the owner-approved v6 amendment (T28, decision ق2): archived payout rows may have no family. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_list_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('family_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('payout_list_items')->whereNull('family_id')->exists()) {
            throw new RuntimeException('Payout rows without a family exist; they cannot be kept under schema v5.');
        }
        Schema::table('payout_list_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('family_id')->nullable(false)->change();
        });
    }
};
