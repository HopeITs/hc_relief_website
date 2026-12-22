<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Owner request 2026-12-22: the programs are called by their funders. F2F is now CP (Caritas Poland), MPC is now MCC. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('programs')->where('code', 'F2F')->update(['code' => 'CP', 'name_ar' => 'Caritas Poland', 'name_en' => 'Caritas Poland', 'updated_at' => now()]);
        DB::table('programs')->where('code', 'MPC')->update(['code' => 'MCC', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('programs')->where('code', 'CP')->update(['code' => 'F2F', 'name_ar' => 'عائلة لعائلة', 'name_en' => 'Family To Family', 'updated_at' => now()]);
        DB::table('programs')->where('code', 'MCC')->update(['code' => 'MPC', 'updated_at' => now()]);
    }
};
