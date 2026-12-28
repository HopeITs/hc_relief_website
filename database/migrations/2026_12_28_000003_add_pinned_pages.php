<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R06: the pages an account pinned to the top of its menu, beside its desk. "widgets" may now be empty: pinning a page does not mean
 * the desk was arranged, and the old interface reads an empty value as "the default desk". Additive and safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('account_desk_layouts', 'pinned_pages')) {
            return;
        }
        Schema::table('account_desk_layouts', function (Blueprint $table): void {
            $table->json('widgets')->nullable()->change();
            $table->json('pinned_pages')->nullable()->after('widgets');
        });
    }

    /** Keeps the column and its data, like the earlier additive amendments. */
    public function down(): void {}
};
