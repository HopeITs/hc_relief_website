<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\Budgets\Budgets;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Reports\Operations\OperationsReports;
use App\Services\Reports\Statistics\StatisticsReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The city of a budget, and the city and place filters of distributions and reports (owner, 2026-12-28). */
class CityFiltersTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    /** @var array<string, int> */
    private array $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $this->city = DB::table('cities')->pluck('id', 'code')->map(fn ($i) => (int) $i)->all();
        foreach (['A' => ['A0001', null], 'H' => ['C0002', 'تومين']] as $letter => [$code, $place]) {
            $family = $this->row('families', ['code' => $code, 'city_id' => $this->city[$letter]]);
            $budget = $this->row('budgets', ['name' => 'ميزانية '.$letter, 'city_id' => $letter === 'H' ? $this->city['H'] : null, 'kind' => 'in_kind', 'amount' => 100, 'currency' => 'SYP', 'starts_on' => '2025-01-01']);
            $distribution = $this->row('distributions', ['name' => 'توزيع '.$letter, 'kind' => 'in_kind', 'distributed_on' => '2025-12-05', 'city_id' => $this->city[$letter], 'budget_id' => $budget]);
            $list = $this->row('distribution_partners', ['distribution_id' => $distribution, 'title' => 'قائمة', 'list_approved' => true]);
            $place === null || $this->row('distribution_slots', ['distribution_partner_id' => $list, 'slot_date' => '2025-12-05', 'location' => $place]);
            $this->row('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $family, 'members_count' => 2, 'is_received' => true, 'received_at' => '2025-12-05 10:00:00']);
        }
    }

    private function row(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_budgets_and_distributions_filter_by_city(): void
    {
        $names = fn (string $letter) => app(Budgets::class)->list($this->admin, $this->center, ['city' => [(string) $this->city[$letter]]])->pluck('name')->all();
        $this->assertSame(['ميزانية H'], $names('H'));
        $this->assertSame(['ميزانية A'], $names('A'), 'a budget without a city is found by the city of its distributions');
        $this->assertSame([], $names('D'));
        $this->assertSame(['توزيع H'], collect(app(DistributionSetup::class)->list($this->admin, $this->center, ['city' => $this->city['H']])->items())->pluck('name')->all());

        $input = ['name' => 'جديدة', 'program_id' => DB::table('programs')->value('id'), 'kind' => 'cash', 'amount' => '5', 'currency' => 'SYP', 'starts_on' => '2026-01-01', 'city_id' => (string) $this->city['D']];
        $id = app(Budgets::class)->save($this->admin, $this->center, null, $input);
        $this->assertSame($this->city['D'], (int) DB::table('budgets')->where('id', $id)->value('city_id'));
        $this->expectException(ValidationException::class);
        app(Budgets::class)->save($this->admin, $this->center, $id, ['city_id' => '999999'] + $input);
    }

    public function test_the_finance_report_groups_and_filters_by_city_and_place(): void
    {
        $r = app(FinanceReport::class);
        $hama = DB::table('cities')->where('id', $this->city['H'])->value('name_ar');
        $this->assertEqualsCanonicalizing([$hama, DB::table('cities')->where('id', $this->city['A'])->value('name_ar')], $r->report($this->admin, $this->center, 'city')['rows']->pluck('label')->all());
        $this->assertEqualsCanonicalizing(['تومين', __('finance.no_place')], $r->report($this->admin, $this->center, 'place')['rows']->pluck('label')->all());
        $both = $r->report($this->admin, $this->center, 'city', ['place' => ['تومين']], 'place')['rows'];
        $this->assertSame([[$hama, 1, 'تومين']], $both->map(fn ($g) => [$g->label, $g->families, $g->parts[0]->label])->all());
        $this->assertSame(1, $r->report($this->admin, $this->center, 'partner', ['city' => $this->city['H']])['totals']['families']);
        $this->assertSame(['تومين'], $r->places($this->admin, $this->center)->all());
    }

    public function test_operations_and_statistics_follow_the_city(): void
    {
        $o = app(OperationsReports::class);
        $this->assertSame(1, $o->ageGender($this->admin, $this->center, ['city' => $this->city['H']])['families']);
        $this->assertSame(['C0002'], $o->receivedFamilies($this->admin, $this->center, '2025-01-01', '2025-12-31', null, null, $this->city['H'])->pluck('code')->all());
        $this->assertCount(1, $o->schedule($this->admin, $this->center, 2025, null, $this->city['H'])['distributions']);
        $i = $o->indicators($this->admin, $this->center, 2025, $this->city['H']);
        $this->assertSame([1, 1, 1], [$i['families']['families_total'], $i['distributions']['distributions_total'], $i['distributions']['families_received']]);
        $this->assertSame(0, $o->indicators($this->admin, $this->center, 2025, $this->city['D'])['families']['families_total']);
        $count = fn (array $f) => collect(app(StatisticsReports::class)->group($this->admin, $this->center, 'family', $f))->toArray();
        $this->assertNotSame($count([]), $count(['city' => [(string) $this->city['H']]]));
    }
}
