<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the owner-approved v10 amendment to databases that already exist: who collected when it was not the registered
 * receiver. Additive and safe to run again: three empty columns, no row is rewritten. A fresh database already has them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('payout_list_items', 'proxy_name')) {
            return;
        }
        Schema::table('payout_list_items', function (Blueprint $table): void {
            $table->string('proxy_name', 100)->nullable()->after('manual_reason');
            $table->string('proxy_relation', 60)->nullable()->after('proxy_name');
            $table->boolean('proxy_outside')->nullable()->after('proxy_relation');
        });
    }

    /** Keeps the columns and their data, like the earlier additive amendments. */
    public function down(): void {}
};
