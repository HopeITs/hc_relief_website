<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** R15: the date a complaint is to be followed up on. Empty for every earlier complaint; the old version does not read it. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('complaints', 'follow_up_on')) {
            Schema::table('complaints', function (Blueprint $table): void {
                $table->date('follow_up_on')->nullable();
                $table->index('follow_up_on', 'complaints_follow_up_on_ix');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('complaints', 'follow_up_on')) {
            Schema::table('complaints', function (Blueprint $table): void {
                $table->dropIndex('complaints_follow_up_on_ix');
                $table->dropColumn('follow_up_on');
            });
        }
    }
};
