<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partner staff: an account with the `partner_staff` role works only on the payout lists of the partners it is linked to.
 * Additive and safe to run again: one new empty table, no row of any other table is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('account_partner_links')) {
            return;
        }
        Schema::create('account_partner_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('center_id');
            $table->unsignedBigInteger('partner_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'center_id', 'partner_id'], 'account_partner_links_uq');
            $table->index(['center_id', 'partner_id'], 'account_partner_links_partner_ix');
        });
    }

    /** Keeps the table and its data, like the earlier additive amendments. */
    public function down(): void {}
};
