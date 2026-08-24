<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_donors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')
                ->constrained(table: 'partners')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('donor_id')
                ->constrained(table: 'donors')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->unique(['partner_id', 'donor_id'], 'partner_donors_partner_id_donor_id_unique');
            $table->index(['donor_id', 'partner_id'], 'partner_donors_donor_id_partner_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_donors');
    }
};
