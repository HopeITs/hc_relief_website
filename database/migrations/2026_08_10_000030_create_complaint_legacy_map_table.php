<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_legacy_map', function (Blueprint $table) {
            $table->foreignId('complaint_id')
                ->constrained(table: 'complaints')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->string('source_table', 64);
            $table->unsignedBigInteger('source_id');
            $table->char('source_snapshot_hash', 64);
            $table->dateTime('migrated_at');
            $table->primary(['complaint_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_legacy_map');
    }
};
