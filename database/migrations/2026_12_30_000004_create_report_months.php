<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R25: a month whose figures stay as they were. report_months is one kept version of a month; report_month_people is every member counted
 * in it with the sex, age, status and funder of that day. A correction is a new version; the earlier one stays.
 * Additive and safe to run again; the old interface does not read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('report_months')) {
            Schema::create('report_months', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('center_id')->constrained('centers')->restrictOnDelete();
                $table->char('month', 7);
                $table->unsignedSmallInteger('version')->default(1);
                $table->date('as_of');
                $table->string('reason', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('accounts')->restrictOnDelete();
                $table->timestamps();
                $table->unique(['center_id', 'month', 'version'], 'uq_report_month');
            });
        }
        if (! Schema::hasTable('report_month_people')) {
            Schema::create('report_month_people', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('report_month_id')->constrained('report_months')->cascadeOnDelete();
                $table->foreignId('center_id')->constrained('centers')->restrictOnDelete();
                // Empty only when a person of the site is not found after the desktop data is loaded again: the count stays.
                $table->foreignId('person_id')->nullable()->constrained('people')->restrictOnDelete();
                $table->foreignId('family_id')->nullable()->constrained('families')->restrictOnDelete();
                $table->string('sex', 6)->nullable();
                $table->date('birth_date')->nullable();
                $table->unsignedSmallInteger('age')->nullable();
                $table->unsignedBigInteger('person_status_id')->nullable();
                $table->unsignedBigInteger('partner_program_id')->nullable();
                $table->unsignedBigInteger('city_id')->nullable();
                $table->unique(['report_month_id', 'person_id', 'family_id'], 'uq_report_month_person');
            });
        }
    }

    /** A kept month is never thrown away. */
    public function down(): void
    {
        if (Schema::hasTable('report_months') && ! DB::table('report_months')->exists()) {
            Schema::dropIfExists('report_month_people');
            Schema::dropIfExists('report_months');
        }
    }
};
