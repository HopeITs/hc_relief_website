<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes only, no column of the approved schema changes (owner, 2026-12-10, after the T31 measurements):
 * the current family of a person (people list and search), and the receipts of a center in date order (aid history).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_members', fn (Blueprint $table) => $table->index(['person_id', 'deleted_at', 'left_on', 'joined_on'], 'family_members_current_ix'));
        Schema::table('payout_list_items', fn (Blueprint $table) => $table->index(['center_id', 'is_received', 'deleted_at', 'received_at'], 'payout_list_items_received_ix'));
    }

    public function down(): void
    {
        Schema::table('family_members', fn (Blueprint $table) => $table->dropIndex('family_members_current_ix'));
        Schema::table('payout_list_items', fn (Blueprint $table) => $table->dropIndex('payout_list_items_received_ix'));
    }
};
