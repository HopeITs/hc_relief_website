<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')
                ->constrained(table: 'families')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('person_id')
                ->constrained(table: 'people')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('person_state_id')
                ->constrained(table: 'person_state_types')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->year('person_state_year')->nullable();
            $table->string('person_state_address', 200)->nullable();
            $table->foreignId('state_address_id')
                ->nullable()
                ->constrained(table: 'state_addresses')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->boolean('provides_family_support')->nullable();
            $table->decimal('family_support_amount', 15, 2)->nullable();
            $table->foreignId('family_support_period_id')
                ->nullable()
                ->constrained(table: 'family_support_periods')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('family_support_note', 500)->nullable();
            $table->date('state_date')->nullable();
            $table->boolean('is_current')->default(false);
            // Partial-unique emulation: at most one current state per family+person.
            $table->tinyInteger('current_state_guard')->storedAs('CASE WHEN is_current = 1 THEN 1 ELSE NULL END');
            $table->text('state_note')->nullable();
            $table->timestamps();
            $table->index(['family_id', 'person_id', 'is_current'], 'person_states_family_id_person_id_is_current_index');
            $table->index(['person_state_id', 'is_current'], 'person_states_person_state_id_is_current_index');
            $table->index(['state_address_id'], 'person_states_state_address_id_index');
            $table->index(['family_support_period_id'], 'person_states_family_support_period_id_index');
            $table->unique(['family_id', 'person_id', 'current_state_guard'], 'person_states_family_id_person_id_current_state_guard_unique');
        });

        DB::statement('ALTER TABLE person_states ADD CONSTRAINT person_states_current_date_check CHECK (is_current = 0 OR state_date IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('person_states');
    }
};
