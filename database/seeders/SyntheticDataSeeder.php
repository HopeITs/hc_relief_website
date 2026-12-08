<?php

namespace Database\Seeders;

use App\Models\Complaint;
use App\Models\Distribution;
use App\Models\DistributionPartner;
use App\Models\Family;
use App\Models\FamilyEnrollment;
use App\Models\FamilyMember;
use App\Models\Partner;
use App\Models\PartnerProgram;
use App\Models\PayoutListItem;
use App\Models\PayoutScale;
use App\Models\PayoutScaleStep;
use App\Models\Person;
use App\Models\PersonStatusHistory;
use App\Models\Visit;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Made-up families, people, visits, partners and one distribution, so every page has something to show.
 * Fixed random seed: every run builds the same data. Nothing here is real.
 */
class SyntheticDataSeeder extends Seeder
{
    public const FAMILIES = 40;

    public function run(): void
    {
        if (Family::withoutGlobalScopes()->exists()) {
            return;
        }
        $faker = Factory::create('ar_SA');
        $faker->seed(2026);
        $center = (int) DB::table('centers')->where('code', 'ALP')->value('id');
        $c = ['center_id' => $center];
        $ids = fn (string $table) => DB::table($table)->orderBy('id')->pluck('id')->all();
        $relations = $ids('relations');
        $areas = $ids('areas');
        $denominations = $ids('denominations');
        $statuses = DB::table('person_statuses')->orderBy('id')->get(['id', 'is_active_member']);
        $visitTypes = DB::table('visit_types')->pluck('id', 'code');
        $f2f = (int) DB::table('programs')->where('code', 'F2F')->value('id');
        $mpc = (int) DB::table('programs')->where('code', 'MPC')->value('id');

        $partners = [];
        foreach (['كنيسة تجريبية أ', 'كنيسة تجريبية ب', 'كنيسة تجريبية ج'] as $i => $name) {
            $partner = Partner::create($c + ['name_ar' => $name, 'name_en' => 'Test church '.chr(65 + $i), 'is_active' => true]);
            $partners[] = PartnerProgram::create($c + ['partner_id' => $partner->id, 'program_id' => $i === 2 ? $mpc : $f2f, 'is_active' => true]);
        }
        $scale = PayoutScale::create($c + ['name' => 'سلّم تجريبي', 'is_default' => true]);
        foreach ([1 => 400000, 2 => 550000, 3 => 700000, 4 => 850000, 5 => 1000000] as $members => $amount) {
            PayoutScaleStep::create($c + ['payout_scale_id' => $scale->id, 'members_count' => $members, 'amount' => $amount]);
        }

        $families = [];
        for ($f = 1; $f <= self::FAMILIES; $f++) {
            $family = Family::create($c + [
                'code' => sprintf('T%04d', $f), 'denomination_id' => $faker->randomElement($denominations), 'area_id' => $faker->randomElement($areas),
                'address' => 'عنوان تجريبي '.$f, 'floor' => $faker->numberBetween(0, 6), 'mobile' => '09'.$faker->numerify('########'),
                'lives_with_other_family' => false,
            ]);
            $last = $faker->lastName();
            $size = $faker->numberBetween(1, 6);
            $active = 0;
            for ($m = 0; $m < $size; $m++) {
                $sex = $faker->randomElement(['male', 'female']);
                $person = Person::create($c + [
                    'first_name' => $sex === 'male' ? $faker->firstNameMale() : $faker->firstNameFemale(), 'father_name' => $faker->firstNameMale(), 'last_name' => $last,
                    'birth_date' => $faker->dateTimeBetween($m === 0 ? '-85 years' : '-40 years', $m === 0 ? '-35 years' : '-1 year')->format('Y-m-d'),
                    'sex' => $sex, 'national_number' => $faker->numerify('0##########'), 'is_beneficiary' => true,
                ]);
                FamilyMember::create($c + ['family_id' => $family->id, 'person_id' => $person->id, 'relation_id' => $relations[$m === 0 ? 0 : min($m, 2)], 'is_receiver' => $m === 0]);
                $status = $m === 0 ? $statuses->first() : $faker->randomElement($statuses->all());
                $active += $status->is_active_member ? 1 : 0;
                PersonStatusHistory::create($c + ['family_id' => $family->id, 'person_id' => $person->id, 'person_status_id' => $status->id, 'status_year' => 2026, 'is_current' => true]);
            }
            $families[] = [$family, max($active, 1)];
            Visit::create($c + ['family_id' => $family->id, 'visit_type_id' => $visitTypes['me'], 'name' => 'M&E - 1', 'me_round' => 1, 'state' => 'done',
                'scheduled_on' => '2026-03-01', 'visited_on' => $faker->dateTimeBetween('2026-03-01', '2026-04-30')->format('Y-m-d')]);
            if ($f % 3 === 0) {
                Visit::create($c + ['family_id' => $family->id, 'visit_type_id' => $visitTypes['follow_up'], 'name' => 'Follow-up', 'state' => 'scheduled', 'scheduled_on' => '2026-12-20']);
            }
            if ($f % 7 === 0) {
                Complaint::create($c + ['family_id' => $family->id, 'received_on' => '2026-11-15', 'description' => 'شكوى تجريبية', 'within_criteria' => 'not_studied', 'is_priority' => $f % 14 === 0, 'status' => 'new']);
            }
        }

        // One active enrollment per family (the active_guard column refuses a second one).
        $distribution = Distribution::create($c + ['program_id' => $f2f, 'name' => 'توزيع تجريبي 11/2026', 'kind' => 'cash', 'distributed_on' => '2026-11-20', 'payout_scale_id' => $scale->id]);
        $steps = PayoutScaleStep::where('payout_scale_id', $scale->id)->pluck('amount', 'members_count');
        $lists = [];
        foreach ($families as $i => [$family, $members]) {
            $link = $partners[$i % 2];
            FamilyEnrollment::create($c + ['family_id' => $family->id, 'partner_program_id' => $link->id, 'is_active' => $i % 10 !== 9, 'activated_on' => '2026-01-01', 'first_received_on' => '2026-01-15']);
            $lists[$link->id] ??= DistributionPartner::create($c + ['distribution_id' => $distribution->id, 'partner_program_id' => $link->id, 'admin_cost' => 50000, 'received_amount' => 12000000,
                'list_approved' => true, 'list_approved_at' => '2026-11-18 10:00:00', 'receipt_approved' => false]);
            $received = $i % 5 !== 0;
            PayoutListItem::create($c + ['distribution_partner_id' => $lists[$link->id]->id, 'family_id' => $family->id, 'members_count' => $members,
                'amount' => $steps[min($members, 5)], 'is_received' => $received, 'received_at' => $received ? '2026-11-20 12:00:00' : null, 'receipt_method' => $received ? 'manual' : null]);
        }
    }
}
