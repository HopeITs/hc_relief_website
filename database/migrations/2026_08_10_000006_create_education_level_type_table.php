<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('education_level_type', function (Blueprint $table) {
            $table->foreignId('education_level_id')
                ->constrained(table: 'education_levels')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('education_type_id')
                ->constrained(table: 'education_types')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->boolean('is_selectable');
            $table->primary(['education_level_id', 'education_type_id']);
            $table->index(['education_type_id'], 'education_level_type_education_type_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('education_level_type');
    }
};
