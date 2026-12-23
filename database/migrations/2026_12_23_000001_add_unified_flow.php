<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One path from the funder to the receipt (owner, 2026-12-23): a budget knows its funder (program), its kind and what its distributions
 * start from; a partner hands its finished list in. Additive and nullable only, and safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('budgets', 'program_id')) {
            Schema::table('budgets', function (Blueprint $table): void {
                $table->unsignedBigInteger('program_id')->nullable()->after('name');
                $table->enum('kind', ['cash', 'in_kind'])->nullable()->after('currency');
                $table->unsignedBigInteger('payout_scale_id')->nullable()->after('kind');
                $table->unsignedBigInteger('kit_id')->nullable()->after('payout_scale_id');
                foreach (['program_id' => 'programs', 'payout_scale_id' => 'payout_scales', 'kit_id' => 'kits'] as $column => $on) {
                    $table->index($column, "budgets_{$column}_ix");
                    $table->foreign($column, "budgets_{$column}_fk")->references('id')->on($on)->restrictOnDelete()->restrictOnUpdate();
                }
            });
        }
        if (! Schema::hasColumn('distribution_partners', 'submitted_at')) {
            Schema::table('distribution_partners', function (Blueprint $table): void {
                $table->dateTime('submitted_at')->nullable()->after('list_approved_by');
                $table->unsignedBigInteger('submitted_by')->nullable()->after('submitted_at');
                $table->index('submitted_by', 'distribution_partners_submitted_by_ix');
                $table->foreign('submitted_by', 'distribution_partners_submitted_by_fk')->references('id')->on('accounts')->restrictOnDelete()->restrictOnUpdate();
            });
        }
    }

    public function down(): void
    {
        Schema::table('distribution_partners', function (Blueprint $table): void {
            $table->dropForeign('distribution_partners_submitted_by_fk');
            $table->dropIndex('distribution_partners_submitted_by_ix');
            $table->dropColumn(['submitted_at', 'submitted_by']);
        });
        Schema::table('budgets', function (Blueprint $table): void {
            foreach (['program_id', 'payout_scale_id', 'kit_id'] as $column) {
                $table->dropForeign("budgets_{$column}_fk");
                $table->dropIndex("budgets_{$column}_ix");
            }
            $table->dropColumn(['program_id', 'kind', 'payout_scale_id', 'kit_id']);
        });
    }
};
