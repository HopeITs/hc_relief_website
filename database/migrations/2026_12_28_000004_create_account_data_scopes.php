<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R08: the governorates and funders an account is limited to, one row for each. No row means all data. Deleting a governorate or a
 * funder that an account is limited to is refused, so a limited account can never turn into one that sees everything.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('account_data_scopes')) {
            return;
        }
        Schema::create('account_data_scopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('city_id')->nullable()->constrained('cities')->restrictOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['account_id', 'city_id'], 'uq_data_scope_city');
            $table->unique(['account_id', 'program_id'], 'uq_data_scope_program');
        });
        DB::statement('ALTER TABLE account_data_scopes ADD CONSTRAINT chk_data_scope_one CHECK ((city_id IS NULL) <> (program_id IS NULL))');
    }

    /** Limits are never thrown away: without them a limited account would see everything. An empty table may go. */
    public function down(): void
    {
        if (Schema::hasTable('account_data_scopes') && DB::table('account_data_scopes')->exists()) {
            throw new RuntimeException('Some accounts are limited. Stop them first (accounts:scoped --deactivate) and empty account_data_scopes.');
        }
        Schema::dropIfExists('account_data_scopes');
    }
};
