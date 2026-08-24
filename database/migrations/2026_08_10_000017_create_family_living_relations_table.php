<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_living_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')
                ->constrained(table: 'families')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('related_family_id')
                ->constrained(table: 'families')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['family_id', 'related_family_id'], 'family_living_relations_family_id_related_family_id_unique');
            $table->index(['related_family_id', 'family_id'], 'family_living_relations_related_family_id_family_id_index');
        });

        DB::statement('ALTER TABLE family_living_relations ADD CONSTRAINT family_living_relations_not_self_check CHECK (family_id <> related_family_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('family_living_relations');
    }
};
