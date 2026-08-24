<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_partner_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')
                ->constrained(table: 'families')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('partner_donor_id')
                ->constrained(table: 'partner_donors')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['family_id', 'partner_donor_id'], 'family_partner_assignments_family_id_partner_donor_id_unique');
            $table->index(['partner_donor_id', 'is_active', 'family_id'], 'family_partner_assignments_partner_donor_id_is_active_f_5e03fb3d');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_partner_assignments');
    }
};
