<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_type_id')
                ->constrained(table: 'visit_types')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('name', 50);
            $table->smallInteger('sort_order')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['visit_type_id', 'name'], 'visit_definitions_visit_type_id_name_unique');
            $table->index(['is_active', 'sort_order', 'id'], 'visit_definitions_is_active_sort_order_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_definitions');
    }
};
