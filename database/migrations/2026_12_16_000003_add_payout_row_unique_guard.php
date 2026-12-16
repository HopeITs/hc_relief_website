<?php

use App\Services\Payouts\PayoutCleanup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One live payout row per family on one partner list, enforced by the database (same guard-column pattern as
 * family_enrollments). Owner decision 2026-12-16: the same family twice on one list is a mistake. Existing repeats are
 * archived first (the fuller row stays; the others are soft-deleted, not erased). The guard is a stored generated
 * column: loaders must leave it out, like the other *_guard columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('payout_list_items', 'live_family_guard')) {
            return;
        }
        app(PayoutCleanup::class)->apply(true, false);
        DB::statement('ALTER TABLE payout_list_items ADD COLUMN live_family_guard BIGINT UNSIGNED GENERATED ALWAYS AS (IF(deleted_at IS NULL, family_id, NULL)) STORED');
        DB::statement('ALTER TABLE payout_list_items ADD UNIQUE INDEX payout_list_items_live_family_uq (distribution_partner_id, live_family_guard)');
    }

    public function down(): void {}
};
