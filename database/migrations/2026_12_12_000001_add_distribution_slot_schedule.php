<?php

use App\Services\Transfer\Transforms;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the owner-approved v7 amendment to databases that already exist (calendar fields on appointments) and fills
 * `start_time` from the desktop text. Nothing existing is changed: `slot_time` stays as it was.
 */
return new class extends Migration
{
    private const COLUMNS = ['start_time', 'end_time', 'location', 'note', 'cancelled_at', 'cancel_reason', 'postponed_from'];

    public function up(): void
    {
        if (! Schema::hasColumn('distribution_slots', 'start_time')) {
            Schema::table('distribution_slots', function (Blueprint $table): void {
                $table->string('start_time', 5)->nullable()->after('slot_time');
                $table->string('end_time', 5)->nullable()->after('start_time');
                $table->string('location', 150)->nullable()->after('end_time');
                $table->string('note', 255)->nullable()->after('location');
                $table->dateTime('cancelled_at')->nullable()->after('note');
                $table->string('cancel_reason', 255)->nullable()->after('cancelled_at');
                $table->date('postponed_from')->nullable()->after('cancel_reason');
            });
        }

        DB::table('distribution_slots')->whereNull('start_time')->whereNotNull('slot_time')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                if (($time = Transforms::clock($row->slot_time)) !== null) {
                    DB::table('distribution_slots')->where('id', $row->id)->update(['start_time' => $time]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('distribution_slots', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
