<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forms the team builds itself (relief, medical, coupon…) with the answers of each family or person, and the city a budget is for
 * (owner, 2026-12-28). New tables and one nullable column, safe to run again. An answer is one row; a question with several choices
 * has one row per choice, so answers can be counted and filtered later.
 */
return new class extends Migration
{
    private function references(Blueprint $table, string $name, array $columns): void
    {
        foreach ($columns as $column => $on) {
            $table->index($column, "{$name}_{$column}_ix");
            $table->foreign($column, "{$name}_{$column}_fk")->references('id')->on($on)->restrictOnDelete()->restrictOnUpdate();
        }
    }

    private function stamps(Blueprint $table): void
    {
        $table->unsignedBigInteger('created_by')->nullable();
        $table->unsignedBigInteger('updated_by')->nullable();
        $table->dateTime('created_at')->nullable();
        $table->dateTime('updated_at')->nullable();
        $table->dateTime('deleted_at')->nullable();
    }

    public function up(): void
    {
        if (! Schema::hasTable('forms')) {
            Schema::create('forms', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('center_id');
                // Names a form that a command fills (relief_2026, medical_2026); null for the forms the team makes.
                $table->string('form_key', 40)->nullable();
                $table->string('name', 100);
                $table->enum('kind', ['relief', 'medical', 'coupon', 'other'])->default('other');
                $table->enum('target', ['family', 'person'])->default('family');
                $table->string('description', 500)->nullable();
                $table->boolean('is_active')->default(true);
                $this->stamps($table);
                $table->unique(['center_id', 'name'], 'forms_center_name_uq');
                $table->unique(['center_id', 'form_key'], 'forms_center_key_uq');
                $this->references($table, 'forms', ['center_id' => 'centers', 'created_by' => 'accounts', 'updated_by' => 'accounts']);
            });
        }
        if (! Schema::hasTable('form_questions')) {
            Schema::create('form_questions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('center_id');
                $table->unsignedBigInteger('form_id');
                $table->string('question_key', 40)->nullable();
                $table->string('label', 200);
                $table->string('hint', 300)->nullable();
                $table->enum('type', ['text', 'long_text', 'number', 'date', 'yes_no', 'single', 'multiple'])->default('text');
                $table->longText('options')->nullable();
                $table->boolean('is_required')->default(false);
                $table->integer('sort_order')->default(0);
                $table->unsignedBigInteger('show_if_question_id')->nullable();
                $table->string('show_if_value', 150)->nullable();
                $this->stamps($table);
                $table->unique(['form_id', 'question_key'], 'form_questions_form_key_uq');
                $this->references($table, 'form_questions', ['center_id' => 'centers', 'show_if_question_id' => 'form_questions', 'created_by' => 'accounts', 'updated_by' => 'accounts']);
                $table->foreign('form_id', 'form_questions_form_id_fk')->references('id')->on('forms')->restrictOnDelete()->restrictOnUpdate();
            });
        }
        if (! Schema::hasTable('form_submissions')) {
            Schema::create('form_submissions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('center_id');
                $table->unsignedBigInteger('form_id');
                $table->unsignedBigInteger('family_id');
                $table->unsignedBigInteger('person_id')->nullable();
                $table->unsignedBigInteger('distribution_id')->nullable();
                $table->date('filled_on');
                $table->string('filled_by_name', 100)->nullable();
                // The row of the source file, so an import never enters the same form twice.
                $table->string('source_ref', 80)->nullable();
                $this->stamps($table);
                $table->unique(['form_id', 'source_ref'], 'form_submissions_form_source_uq');
                $this->references($table, 'form_submissions', ['center_id' => 'centers', 'family_id' => 'families', 'person_id' => 'people', 'distribution_id' => 'distributions', 'created_by' => 'accounts', 'updated_by' => 'accounts']);
                $table->foreign('form_id', 'form_submissions_form_id_fk')->references('id')->on('forms')->restrictOnDelete()->restrictOnUpdate();
            });
        }
        if (! Schema::hasTable('form_answers')) {
            Schema::create('form_answers', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('center_id');
                $table->unsignedBigInteger('form_submission_id');
                $table->unsignedBigInteger('form_question_id');
                $table->text('value');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $this->references($table, 'form_answers', ['center_id' => 'centers', 'form_submission_id' => 'form_submissions', 'form_question_id' => 'form_questions']);
            });
        }
        if (! Schema::hasColumn('budgets', 'city_id')) {
            Schema::table('budgets', function (Blueprint $table): void {
                // Null = the budget is not for one city.
                $table->unsignedBigInteger('city_id')->nullable()->after('kind');
                $table->index('city_id', 'budgets_city_id_ix');
                $table->foreign('city_id', 'budgets_city_id_fk')->references('id')->on('cities')->restrictOnDelete()->restrictOnUpdate();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('form_answers');
        Schema::dropIfExists('form_submissions');
        Schema::dropIfExists('form_questions');
        Schema::dropIfExists('forms');
        if (Schema::hasColumn('budgets', 'city_id')) {
            Schema::table('budgets', function (Blueprint $table): void {
                $table->dropForeign('budgets_city_id_fk');
                $table->dropIndex('budgets_city_id_ix');
                $table->dropColumn('city_id');
            });
        }
    }
};
