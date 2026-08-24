<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('name_en', 100)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->foreignId('partner_group_id')
                ->constrained(table: 'partner_groups')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['name'], 'partners_name_unique');
            $table->index(['partner_group_id', 'is_active', 'name'], 'partners_partner_group_id_is_active_name_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
