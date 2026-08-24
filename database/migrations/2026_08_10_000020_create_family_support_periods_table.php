<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_support_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('name_en', 100);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_support_periods');
    }
};
