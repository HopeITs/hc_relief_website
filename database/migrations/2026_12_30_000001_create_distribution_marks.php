<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R18: what the month review says about a family in one distribution. "reviewed" keeps what was seen (seen_as), so a family that
 * changes again asks to be reviewed again. "skipped" names the list it was on and keeps it off when the names are refreshed;
 * the old interface does not read it, so refreshing a draft there brings the family back. Additive and safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('distribution_marks')) {
            return;
        }
        Schema::create('distribution_marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained('centers')->restrictOnDelete();
            $table->foreignId('distribution_id')->constrained('distributions')->restrictOnDelete();
            $table->foreignId('family_id')->constrained('families')->restrictOnDelete();
            $table->foreignId('distribution_partner_id')->nullable()->constrained('distribution_partners')->restrictOnDelete();
            $table->string('mark', 10);
            $table->string('seen_as', 60)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['distribution_id', 'family_id', 'mark'], 'uq_distribution_mark');
        });
        DB::statement("ALTER TABLE distribution_marks ADD CONSTRAINT chk_distribution_mark CHECK (mark IN ('reviewed', 'skipped'))");
    }

    /** Marks are never thrown away. */
    public function down(): void
    {
        if (Schema::hasTable('distribution_marks') && ! DB::table('distribution_marks')->exists()) {
            Schema::dropIfExists('distribution_marks');
        }
    }
};
