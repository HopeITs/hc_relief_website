<?php

use App\Services\Eligibility\DefaultCriteria;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the v11 amendment (meeting of 18-12-2026) to databases that already exist: criteria periods, cities (the letter before a family
 * code), the family QR token and "suitable for a visit", the city and place of a distribution. Additive and safe to run again; a fresh
 * database already has all of it. Existing families become Aleppo (A) and keep their stored code; the two visit types of the meeting
 * (team, donor) are added to the lookup, and the four 2026 criteria are installed when the database never had them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('eligibility_criteria', 'valid_from')) {
            Schema::table('eligibility_criteria', function (Blueprint $table): void {
                $table->date('valid_from')->nullable()->after('year');
                $table->date('valid_to')->nullable()->after('valid_from');
            });
        }
        DB::table('eligibility_criteria')->whereNull('valid_from')->update(['valid_from' => DB::raw("CONCAT(year, '-01-01')"), 'valid_to' => DB::raw("CONCAT(year, '-12-31')")]);

        if (! Schema::hasTable('cities')) {
            Schema::create('cities', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 2);
                $table->unique('code', 'cities_code_uq');
                $table->string('name_ar', 100);
                $table->string('name_en', 100)->nullable();
                $table->boolean('is_active')->default(true);
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }
        $now = now();
        foreach ([['A', 'حلب', 'Aleppo'], ['H', 'حماة', 'Hama'], ['D', 'دمشق', 'Damascus']] as [$code, $ar, $en]) {
            DB::table('cities')->insertOrIgnore(['code' => $code, 'name_ar' => $ar, 'name_en' => $en, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        $aleppo = (int) DB::table('cities')->where('code', 'A')->value('id');

        if (! Schema::hasColumn('families', 'city_id')) {
            Schema::table('families', function (Blueprint $table): void {
                $table->unsignedBigInteger('city_id')->nullable()->after('legacy_old_id');
                $table->index('city_id', 'families_city_id_ix');
                $table->string('qr_token', 40)->nullable();
                $table->unique('qr_token', 'families_qr_token_uq');
                $table->boolean('visit_suitable')->nullable();
                $table->foreign('city_id', 'families_city_id_fk')->references('id')->on('cities')->restrictOnDelete()->restrictOnUpdate();
            });
        }
        DB::table('families')->whereNull('city_id')->update(['city_id' => $aleppo]);

        if (! Schema::hasColumn('distributions', 'city_id')) {
            Schema::table('distributions', function (Blueprint $table): void {
                $table->unsignedBigInteger('city_id')->nullable();
                $table->index('city_id', 'distributions_city_id_ix');
                $table->string('location', 150)->nullable();
                $table->foreign('city_id', 'distributions_city_id_fk')->references('id')->on('cities')->restrictOnDelete()->restrictOnUpdate();
            });
        }
        DB::table('distributions')->whereNull('city_id')->update(['city_id' => $aleppo]);

        foreach ([['team', 'زيارة فريق', 'Team visit'], ['donor', 'زيارة متبرع', 'Donor visit']] as $i => [$code, $ar, $en]) {
            if (DB::table('visit_types')->exists() && ! DB::table('visit_types')->where('code', $code)->exists()) {
                DB::table('visit_types')->insert(['code' => $code, 'name_ar' => $ar, 'name_en' => $en, 'sort_order' => 90 + $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (DB::table('marital_statuses')->exists()) {
            DefaultCriteria::install();
        }
    }

    /** Keeps the columns and their data, like the earlier additive amendments. */
    public function down(): void {}
};
