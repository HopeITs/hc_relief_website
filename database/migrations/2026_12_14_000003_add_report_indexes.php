<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes only: the current members of a center and the current status of a member, which every people figure of the reports reads.
 * They answer the query from the index alone (measured on the full data: 500 ms to 250 ms).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_members', fn (Blueprint $table) => $table->index(['center_id', 'deleted_at', 'left_on', 'family_id', 'person_id'], 'family_members_report_ix'));
        Schema::table('person_status_history', fn (Blueprint $table) => $table->index(['person_id', 'family_id', 'is_current', 'deleted_at', 'person_status_id', 'status_year', 'residence_id'], 'person_status_history_report_ix'));
    }

    public function down(): void
    {
        Schema::table('family_members', fn (Blueprint $table) => $table->dropIndex('family_members_report_ix'));
        Schema::table('person_status_history', fn (Blueprint $table) => $table->dropIndex('person_status_history_report_ix'));
    }
};
