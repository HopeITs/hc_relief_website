<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_visit_visitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_visit_id')
                ->constrained(table: 'family_visits')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('visitor_id')
                ->nullable()
                ->constrained(table: 'visitors')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('visitor_name', 100)->nullable();
            $table->unique(['family_visit_id', 'visitor_id'], 'family_visit_visitors_family_visit_id_visitor_id_unique');
            $table->unique(['family_visit_id', 'visitor_name'], 'family_visit_visitors_family_visit_id_visitor_name_unique');
            $table->index(['visitor_id', 'family_visit_id'], 'family_visit_visitors_visitor_id_family_visit_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_visit_visitors');
    }
};
