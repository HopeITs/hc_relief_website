<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_educations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')
                ->constrained(table: 'people')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('education_level_id')
                ->nullable()
                ->constrained(table: 'education_levels')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('education_option_id')
                ->nullable()
                ->constrained(table: 'education_options')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('education_type_id')
                ->nullable()
                ->constrained(table: 'education_types')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['person_id'], 'person_educations_person_id_index');
            $table->index(['education_level_id', 'education_option_id'], 'person_educations_education_level_id_education_option_id_index');
            $table->index(['education_option_id'], 'person_educations_education_option_id_index');
            $table->index(['education_level_id', 'education_type_id'], 'person_educations_education_level_id_education_type_id_index');
            $table->index(['education_type_id'], 'person_educations_education_type_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_educations');
    }
};
