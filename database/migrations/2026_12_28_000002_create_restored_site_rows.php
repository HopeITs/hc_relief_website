<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which rows `site:restore` has brought back, so repeating it never adds a row twice and never overwrites what the team changed since.
 * It lives in the database it describes: a database loaded again starts with an empty one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('restored_site_rows')) {
            return;
        }
        Schema::create('restored_site_rows', function (Blueprint $table) {
            $table->id();
            $table->string('source', 120)->unique();
            $table->unsignedBigInteger('target_id');
            $table->dateTime('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restored_site_rows');
    }
};
