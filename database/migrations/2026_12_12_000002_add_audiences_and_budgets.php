<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the owner-approved v8 amendment to databases that already exist: budgets, chosen families, the audience of a
 * distribution and lists without a partner. Additive and safe to run again: nothing is dropped and no row is rewritten
 * (existing distributions get the column default `program_partners`). On a fresh database the generated migrations have
 * already created everything and each step here is skipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('budgets')) {
            Schema::create('budgets', function (Blueprint $table): void {
                $this->head($table);
                $table->string('name', 100);
                $table->unsignedBigInteger('funder_partner_id')->nullable()->index('budgets_funder_partner_id_ix');
                $table->string('funder_name', 150)->nullable();
                $table->decimal('amount', 15, 2);
                $table->enum('currency', ['SYP', 'USD', 'EUR']);
                $table->date('starts_on');
                $table->date('ends_on')->nullable();
                $table->text('notes')->nullable();
                $this->tail($table, 'budgets');
                $table->unique(['center_id', 'name'], 'budgets_center_id_name_uq');
                $table->foreign('funder_partner_id', 'budgets_funder_partner_id_fk')->references('id')->on('partners');
            });
        }

        if (! Schema::hasColumn('distributions', 'audience')) {
            Schema::table('distributions', function (Blueprint $table): void {
                $table->enum('audience', ['program_partners', 'selected_partners', 'criteria', 'manual', 'open_event', 'roster'])->default('program_partners')->after('notes');
                $table->json('audience_criteria')->nullable()->after('audience');
                $table->unsignedBigInteger('budget_id')->nullable()->after('audience_criteria');
                $table->decimal('in_kind_cost', 15, 2)->nullable()->after('budget_id');
                $table->index('budget_id', 'distributions_budget_id_ix');
                $table->foreign('budget_id', 'distributions_budget_id_fk')->references('id')->on('budgets')->restrictOnDelete()->restrictOnUpdate();
            });
        }

        if (! Schema::hasColumn('distribution_partners', 'title')) {
            Schema::table('distribution_partners', function (Blueprint $table): void {
                $table->unsignedBigInteger('partner_program_id')->nullable()->change();
                $table->string('title', 100)->nullable()->after('receipt_approved_by');
            });
        }

        if (! Schema::hasTable('distribution_targets')) {
            Schema::create('distribution_targets', function (Blueprint $table): void {
                $this->head($table);
                $table->unsignedBigInteger('distribution_id')->index('distribution_targets_distribution_id_ix');
                $table->unsignedBigInteger('distribution_partner_id')->nullable()->index('distribution_targets_distribution_partner_id_ix');
                $table->unsignedBigInteger('family_id')->index('distribution_targets_family_id_ix');
                $table->enum('source', ['criteria', 'manual', 'open_event', 'roster']);
                $table->string('note', 255)->nullable();
                $this->tail($table, 'distribution_targets');
                $table->unique(['distribution_id', 'family_id'], 'distribution_targets_distribution_id_family_id_uq');
                foreach (['distribution_id' => 'distributions', 'distribution_partner_id' => 'distribution_partners', 'family_id' => 'families'] as $column => $on) {
                    $table->foreign($column, "distribution_targets_{$column}_fk")->references('id')->on($on)->restrictOnDelete()->restrictOnUpdate();
                }
            });
        }
    }

    private function head(Blueprint $table): void
    {
        $table->id();
        $table->unsignedBigInteger('center_id');
        $table->integer('legacy_id')->nullable();
    }

    private function tail(Blueprint $table, string $name): void
    {
        $table->unsignedBigInteger('created_by')->nullable();
        $table->unsignedBigInteger('updated_by')->nullable();
        $table->dateTime('created_at')->nullable();
        $table->dateTime('updated_at')->nullable();
        $table->dateTime('deleted_at')->nullable();
        $table->index('center_id', "{$name}_center_id_ix");
        $table->index('created_by', "{$name}_created_by_ix");
        $table->index('updated_by', "{$name}_updated_by_ix");
        $table->unique(['center_id', 'legacy_id'], "{$name}_center_id_legacy_id_uq");
        foreach (['center_id' => 'centers', 'created_by' => 'accounts', 'updated_by' => 'accounts'] as $column => $on) {
            $table->foreign($column, "{$name}_{$column}_fk")->references('id')->on($on)->restrictOnDelete()->restrictOnUpdate();
        }
    }

    /** Keeps the columns and their data: the generated migrations drop these tables on a full rollback, and nothing older reads them. */
    public function down(): void {}
};
