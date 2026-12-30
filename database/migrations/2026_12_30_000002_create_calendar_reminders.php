<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R23: reminders and meetings of the calendar, for the account that wrote them or for the whole team; a repeated one is a single row.
 * Additive and safe to run again; the old interface does not read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('calendar_reminders')) {
            return;
        }
        Schema::create('calendar_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained('centers')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('note', 255)->nullable();
            $table->date('remind_on');
            $table->string('start_time', 5)->nullable();
            $table->string('repeats', 10)->nullable();
            $table->date('repeat_until')->nullable();
            $table->string('audience', 10)->default('me');
            $table->foreignId('created_by')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['center_id', 'remind_on'], 'ix_reminder_day');
        });
        DB::statement("ALTER TABLE calendar_reminders ADD CONSTRAINT chk_reminder_repeats CHECK (repeats IN ('weekly', 'monthly'))");
        DB::statement("ALTER TABLE calendar_reminders ADD CONSTRAINT chk_reminder_audience CHECK (audience IN ('me', 'team'))");
    }

    /** Reminders are never thrown away. */
    public function down(): void
    {
        if (Schema::hasTable('calendar_reminders') && ! DB::table('calendar_reminders')->exists()) {
            Schema::dropIfExists('calendar_reminders');
        }
    }
};
