<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')
                ->nullable()
                ->constrained(table: 'families')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('visit_definition_id')
                ->constrained(table: 'visit_definitions')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('visit_state_id')
                ->nullable()
                ->constrained(table: 'visit_states')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->date('scheduled_visit_date')->nullable();
            $table->date('visit_date')->nullable();
            $table->string('canceled_reason', 100)->nullable();
            $table->longText('story')->nullable();
            $table->timestamps();
            $table->index(['family_id'], 'family_visits_family_id_index');
            $table->index(['visit_definition_id'], 'family_visits_visit_definition_id_index');
            $table->index(['visit_state_id'], 'family_visits_visit_state_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_visits');
    }
};
