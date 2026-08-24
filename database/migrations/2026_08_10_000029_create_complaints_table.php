<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')
                ->constrained(table: 'families')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('person_id')
                ->nullable()
                ->constrained(table: 'people')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->date('complaint_date')->nullable();
            $table->integer('complaint_month')->storedAs('CASE WHEN complaint_date IS NULL THEN NULL ELSE (YEAR(complaint_date) * 100) + MONTH(complaint_date) END');
            $table->text('description')->nullable();
            $table->boolean('is_within_criteria')->nullable();
            $table->boolean('is_priority')->default(false);
            $table->string('status', 30);
            $table->text('follow_up_after_complaint')->nullable();
            $table->foreignId('assigned_to_user_id')
                ->nullable()
                ->constrained(table: 'users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->text('resolution_notes')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by_user_id')
                ->nullable()
                ->constrained(table: 'users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained(table: 'users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->string('created_by_legacy', 100)->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->foreignId('updated_by_user_id')
                ->nullable()
                ->constrained(table: 'users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->string('legacy_source_table', 64)->nullable();
            $table->unsignedBigInteger('legacy_source_id')->nullable();
            $table->index(['family_id', 'complaint_date', 'id'], 'complaints_family_id_complaint_date_id_index');
            $table->index(['complaint_month', 'status', 'is_priority'], 'complaints_complaint_month_status_is_priority_index');
            $table->index(['status', 'is_priority', 'complaint_date', 'id'], 'complaints_status_is_priority_complaint_date_id_index');
        });

        DB::statement("ALTER TABLE complaints ADD CONSTRAINT complaints_status_check CHECK (status IN ('unverified', 'open', 'under_review', 'in_follow_up', 'resolved', 'closed', 'rejected'))");
        DB::statement("ALTER TABLE complaints ADD CONSTRAINT complaints_resolution_check CHECK ((status NOT IN ('resolved', 'closed') AND resolved_at IS NULL) OR status IN ('resolved', 'closed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints');
    }
};
