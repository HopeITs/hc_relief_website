<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->integer('old_id')->nullable();
            $table->string('code', 5)->unique();
            $table->foreignId('parish_id')
                ->constrained(table: 'parishes')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('family_number', 51)->nullable();
            $table->string('landline', 20)->nullable();
            $table->string('mobile', 21)->nullable();
            $table->foreignId('street_id')
                ->nullable()
                ->constrained(table: 'streets')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('address', 122)->nullable();
            $table->integer('building_number')->nullable();
            $table->integer('floor')->nullable();
            $table->boolean('living_with_family')->default(false);
            $table->text('living_with_notes')->nullable();
            $table->boolean('is_in_evaluation')->default(false);
            $table->string('in_evaluation_by', 20)->nullable();
            $table->date('evaluation_date')->nullable();
            $table->string('evaluation_note', 200)->nullable();
            $table->boolean('is_approved')->default(false);
            $table->string('approved_by', 10)->nullable();
            $table->date('approval_date')->nullable();
            $table->text('partner_note')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('families');
    }
};
