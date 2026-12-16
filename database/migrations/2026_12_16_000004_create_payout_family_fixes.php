<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The family the team chose for a payout row that came from the desktop without one. The row is found again after every
 * data reload by its desktop id (legacy_id), so the work is re-applied (`payouts:apply-fixes`) instead of being lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payout_family_fixes')) {
            return;
        }
        Schema::create('payout_family_fixes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('center_id');
            $table->unsignedBigInteger('legacy_id');
            $table->string('family_code', 40);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['center_id', 'legacy_id']);
        });
    }

    public function down(): void {}
};
