<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->integer('old_id')->nullable();
            $table->string('first_name', 100);
            $table->string('father_name', 100);
            $table->string('last_name', 100);
            $table->string('first_name_en', 100)->nullable();
            $table->string('father_name_en', 100)->nullable();
            $table->string('last_name_en', 100)->nullable();
            $table->date('dob');
            $table->foreignId('sex_id')
                ->constrained(table: 'sexes')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('nationality_id')
                ->nullable()
                ->constrained(table: 'nationalities')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('national_number', 30)->nullable();
            $table->boolean('is_educated')->default(false);
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('people');
    }
};
