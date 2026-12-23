<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Budgets and the finance report add up every payout row of a list: with this index the sums never read the rows themselves. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_list_items', fn (Blueprint $t) => $t->index(['distribution_partner_id', 'deleted_at', 'is_received', 'amount'], 'payout_list_items_sums_ix'));
    }

    public function down(): void
    {
        Schema::table('payout_list_items', fn (Blueprint $t) => $t->dropIndex('payout_list_items_sums_ix'));
    }
};
