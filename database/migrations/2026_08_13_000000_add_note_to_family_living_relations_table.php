<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_living_relations', function (Blueprint $table) {
            $table->text('note')->nullable()->after('related_family_id');
        });
    }

    public function down(): void
    {
        Schema::table('family_living_relations', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
