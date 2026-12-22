<?php

use App\Services\Eligibility\CriteriaYearCopy;
use Illuminate\Database\Migrations\Migration;

/** Owner request 2026-12-22: the 2027 criteria start as an identical copy of the 2026 ones, for the trial. Does nothing on an empty database. */
return new class extends Migration
{
    public function up(): void
    {
        CriteriaYearCopy::run(2026, 2027);
    }

    /** Keeps the copied criteria: staff may have edited them since. */
    public function down(): void {}
};
