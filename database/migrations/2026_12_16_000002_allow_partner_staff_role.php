<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the `partner_staff` value to the role column. Widening an enum keeps every existing row as it is; safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE account_center_roles MODIFY role ENUM('administrator','data_entry','viewer','finance','monitoring','partner_staff') NOT NULL");
    }

    /** Keeps the wider enum: narrowing it would fail as soon as one account holds the new role. */
    public function down(): void {}
};
