<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_groups', function (Blueprint $table) {
            $table->id();
           $table->string('name', 50);
           $table->string('name_en', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_groups');
    }
};
