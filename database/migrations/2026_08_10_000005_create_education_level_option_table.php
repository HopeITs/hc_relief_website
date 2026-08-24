<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('education_level_option', function (Blueprint $table) {
            $table->foreignId('education_level_id')
                ->constrained(table: 'education_levels')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('education_option_id')
                ->constrained(table: 'education_options')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->boolean('is_selectable');
            $table->primary(['education_level_id', 'education_option_id']);
            $table->index(['education_option_id'], 'education_level_option_education_option_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('education_level_option');
    }
};
