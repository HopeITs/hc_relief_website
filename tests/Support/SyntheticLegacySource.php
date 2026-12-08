<?php

namespace Tests\Support;

use App\Services\Transfer\LegacySource;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/** Entirely synthetic, in-memory legacy schema. No real data or external source database is used. */
class SyntheticLegacySource extends LegacySource
{
    public function __construct()
    {
        config(['database.connections.transfer_fixture' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('transfer_fixture');
        foreach (file(base_path('docs/planning/m1/source-columns.tsv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            [$table, $column] = explode("\t", $line);
            $this->columns[$table][] = $column;
        }
        foreach ($this->columns as $table => $columns) {
            DB::connection('transfer_fixture')->getSchemaBuilder()->create($table, function (Blueprint $blueprint) use ($columns): void {
                foreach (array_unique($columns) as $column) {
                    $blueprint->text($column)->nullable();
                }
            });
        }
    }

    public function table(string $table): Builder
    {
        return DB::connection('transfer_fixture')->table($table);
    }

    public function seedSample(): void
    {
        $rows = [
            'role' => [['id' => 1, 'name' => 'Admin']],
            'user' => [['id' => 1, 'username' => 'synthetic-admin', 'password' => 'synthetic-only-password', 'role_id' => 1]],
            'donor' => [['id' => 1, 'name' => 'F2F', 'name_en' => 'Synthetic funder']],
            'visittype' => [['id' => 1, 'name' => 'Story']],
            'personstate' => [['id' => 0, 'name' => 'Synthetic active option zero', 'type' => 'Active']],
            'needs' => [['id' => 0, 'name' => 'Other']],
            'workexp' => [['id' => 146, 'name' => 'Synthetic work kind', 'Average' => 1000000, 'Needs' => 0]],
            'family' => [['id' => 1, 'code' => 'S001', 'LivingWithFamily' => 0, 'InEvaluation' => 0, 'Approved' => 0, 'PDM' => 0, 'PVM' => 0]],
            'person' => [['id' => 1, 'first_name' => 'Synthetic', 'sex_id' => 1, 'isBeneficiary' => 1]],
            'person_family' => [['id' => 1, 'family_id' => 1, 'person_id' => 1, 'isReceiver' => 1]],
            'person_state' => [['id' => 1, 'family_id' => 1, 'person_id' => 1, 'personstate_id' => 0, 'current_state' => 1]],
            'familymembersnumber' => [['id' => 1, 'family_id' => 1, 'NumberOfAllMembers' => 1, 'NumberOfBeneficiaries' => null]],
            'family_visit' => [['id' => 1, 'family_id' => 1, 'visittype_id' => 1, 'visitstate_id' => 3, 'visit_name' => 'Story', 'Visit_date' => '2026-12-01']],
            'family_visitdetails' => [['id' => 1, 'family_visit_id' => 1, 'electricaldevices_1' => 1, 'heating_cooling_devices/1' => 1]],
            'person_visitdetails' => [['id' => 1, 'family_visit_id' => 1, 'person_id' => 1, 'needs/0' => 1, 'hasdisease' => 9]],
            'partner' => [['id' => 1, 'name' => 'Synthetic partner']],
            'partner_donor' => [['id' => 1, 'partner_id' => 1, 'donor_id' => 1]],
            'segmentsgroup' => [['id' => 1, 'name' => 'Synthetic scale', 'IsDefault' => 1]],
            'segmentsgroup_details' => [['id' => 1, 'segmentsgroup_id' => 1, 'NumberOfMembers' => 1, 'amount' => '10.25']],
            'distribution' => [['id' => 1, 'name' => 'Synthetic distribution', 'segmentsgroup_id' => 1, 'date' => '2026-12-02', 'rate' => 1]],
            'partner_distribution' => [['id' => 1, 'distribution_id' => 1, 'partner_donor_id' => 1, 'admincost' => 2, 'delivered' => 100, 'listapproved' => 1, 'recievedmoneyapproved' => 1]],
            'signature_list' => [['id' => 1, 'partner_distribution_id' => 1, 'family_id' => 1, 'NumberOfBeneficiaries' => 1, 'RecievedMoney' => 1],
                ['id' => 2, 'partner_distribution_id' => 1, 'family_id' => 1, 'NumberOfBeneficiaries' => 3, 'RecievedMoney' => 0]],
            'family_partner' => [['id' => 1, 'family_id' => 1, 'partner_donor_id' => 1, 'IsActive' => 1]],
        ];
        foreach ($rows as $table => $data) {
            $this->table($table)->insert($data);
        }
    }
}
