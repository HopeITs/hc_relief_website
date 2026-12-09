<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Applies the owner-approved v5 amendment to databases that already ran the v4 baseline.
 * On such a database 000010 has just created `attachments` and `attachment_categories` without their foreign keys
 * (000099 had already run), and `distribution_attachments` still exists. A fresh database needs nothing here.
 * Rows keep their ids, files, authors and dates, so audit events that name them still point at the same file.
 */
return new class extends Migration
{
    private const KEYS = [
        'center_id' => 'centers', 'family_id' => 'families', 'person_id' => 'people', 'visit_id' => 'visits',
        'partner_id' => 'partners', 'program_id' => 'programs', 'distribution_id' => 'distributions',
        'distribution_partner_id' => 'distribution_partners', 'complaint_id' => 'complaints',
        'category_id' => 'attachment_categories', 'created_by' => 'accounts', 'updated_by' => 'accounts',
    ];

    private const COPIED = ['id', 'center_id', 'legacy_id', 'distribution_id', 'distribution_partner_id', 'file_path', 'original_name',
        'mime_type', 'size_bytes', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    public function up(): void
    {
        $existing = collect(Schema::getForeignKeys('attachments'))->pluck('name')->all();
        Schema::table('attachments', function (Blueprint $table) use ($existing): void {
            foreach (self::KEYS as $column => $references) {
                if (! in_array("attachments_{$column}_fk", $existing, true)) {
                    $table->foreign($column, "attachments_{$column}_fk")->references('id')->on($references)->restrictOnDelete()->restrictOnUpdate();
                }
            }
        });

        if (! Schema::hasTable('distribution_attachments')) {
            return;
        }
        DB::transaction(function (): void {
            DB::table('distribution_attachments')->orderBy('id')->chunkById(500, function ($rows): void {
                DB::table('attachments')->insert($rows->map(fn ($row) => array_intersect_key((array) $row, array_flip(self::COPIED)))->all());
            });
            $moved = DB::table('attachments')->whereNotNull('distribution_id')->count();
            if ($moved !== DB::table('distribution_attachments')->count()) {
                throw new RuntimeException('distribution_attachments rows were not all moved; nothing was dropped.');
            }
        });
        Schema::drop('distribution_attachments');
    }

    /** A database built at v5 created the attachments tables in the same batch as the distribution tables; it never had the v4 table. */
    private function upgradedFromV4(): bool
    {
        $batches = DB::table('migrations')->whereIn('migration', ['2026_12_08_000006_create_distributions_tables', '2026_12_08_000010_create_attachments_tables'])
            ->pluck('batch', 'migration');

        return isset($batches['2026_12_08_000006_create_distributions_tables'], $batches['2026_12_08_000010_create_attachments_tables'])
            && $batches['2026_12_08_000010_create_attachments_tables'] > $batches['2026_12_08_000006_create_distributions_tables'];
    }

    /** Puts distribution files back into the v4 table. Refused while files of other records exist, which v4 cannot hold. */
    public function down(): void
    {
        if (! $this->upgradedFromV4()) {
            return;
        }
        if (DB::table('attachments')->whereNull('distribution_id')->exists()) {
            throw new RuntimeException('Attachments of families, people, visits, partners, programs or complaints exist; v4 cannot hold them.');
        }
        Schema::create('distribution_attachments', function (Blueprint $table): void {
            $table->id('id');
            $table->unsignedBigInteger('center_id');
            $table->index('center_id', 'distribution_attachments_center_id_ix');
            $table->integer('legacy_id')->nullable();
            $table->unsignedBigInteger('distribution_id');
            $table->index('distribution_id', 'distribution_attachments_distribution_id_ix');
            $table->unsignedBigInteger('distribution_partner_id')->nullable();
            $table->index('distribution_partner_id', 'distribution_attachments_distribution_partner_id_ix');
            $table->string('file_path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->integer('size_bytes');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->index('created_by', 'distribution_attachments_created_by_ix');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->index('updated_by', 'distribution_attachments_updated_by_ix');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->unique(['center_id', 'legacy_id'], 'distribution_attachments_center_id_legacy_id_uq');
            foreach (['center_id' => 'centers', 'distribution_id' => 'distributions', 'distribution_partner_id' => 'distribution_partners',
                'created_by' => 'accounts', 'updated_by' => 'accounts'] as $column => $references) {
                $table->foreign($column, "distribution_attachments_{$column}_fk")->references('id')->on($references)->restrictOnDelete()->restrictOnUpdate();
            }
        });
        DB::transaction(function (): void {
            DB::table('attachments')->orderBy('id')->chunkById(500, function ($rows): void {
                DB::table('distribution_attachments')->insert($rows->map(fn ($row) => array_intersect_key((array) $row, array_flip(self::COPIED)))->all());
            });
            DB::table('attachments')->delete();
        });
    }
};
