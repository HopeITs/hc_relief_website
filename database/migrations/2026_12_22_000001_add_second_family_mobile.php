<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A second mobile number per family (team request 2026-12-22). Web-only: the desktop has no such column. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', fn (Blueprint $table) => $table->string('mobile_2', 30)->nullable()->after('mobile'));
    }

    public function down(): void
    {
        Schema::table('families', fn (Blueprint $table) => $table->dropColumn('mobile_2'));
    }
};
