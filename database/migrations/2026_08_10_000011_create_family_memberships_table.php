<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')
                ->constrained(table: 'families')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('person_id')
                ->constrained(table: 'people')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->integer('relation_id');
            $table->boolean('is_receiver')->default(false);
            // Partial-unique emulation: only rows with is_receiver = 1 occupy the guard,
            // NULLs are treated as distinct, so at most one receiver per family.
            $table->tinyInteger('receiver_guard')->storedAs('CASE WHEN is_receiver = 1 THEN 1 ELSE NULL END');
            $table->timestamps();
            $table->unique(['family_id', 'person_id'], 'family_memberships_family_id_person_id_unique');
            $table->unique(['family_id', 'receiver_guard'], 'family_memberships_family_id_receiver_guard_unique');
            $table->index(['family_id'], 'family_memberships_family_id_index');
            $table->index(['is_receiver'], 'family_memberships_is_receiver_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_memberships');
    }
};
