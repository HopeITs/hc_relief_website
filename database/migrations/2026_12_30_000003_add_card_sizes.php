<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R24: the size an account gave a card of its desk (key => s, m or l). The order stays in "widgets", as the old interface reads it; a
 * followed record is one more key there. Additive and safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('account_desk_layouts', 'card_sizes')) {
            return;
        }
        Schema::table('account_desk_layouts', fn (Blueprint $table) => $table->json('card_sizes')->nullable()->after('widgets'));
    }

    /** Keeps the column and its data, like the earlier additive amendments. */
    public function down(): void {}
};
