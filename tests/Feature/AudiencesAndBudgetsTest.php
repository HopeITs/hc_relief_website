<?php

namespace Tests\Feature;

use App\Livewire\Budgets\Index as BudgetScreen;
use App\Livewire\Distributions\Setup\Index as SetupScreen;
use App\Livewire\Payouts\Lists as ListScreen;
use App\Models\Account;
use App\Services\Budgets\Budgets;
use App\Services\Budgets\PartnerBalances;
use App\Services\Distributions\Calendar;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use App\Services\Distributions\Targets;
use App\Services\Payouts\PayoutLists;
use App\Services\Payouts\PayoutReceipts;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Reports\Operations\OperationsReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Schema v8: chosen families, lists without a partner, partners linked automatically, and budgets. */
class AudiencesAndBudgetsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $scale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $this->scale = app(PayoutScales::class)->save($this->admin, $this->center, null, ['name' => 'سلّم', 'steps' => [['members_count' => 1, 'amount' => '100'], ['members_count' => 3, 'amount' => '300']]]);
    }

    private function add(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function program(): int
    {
        return (int) DB::table('programs')->where('code', 'CP')->value('id');
    }

    private function link(string $name): int
    {
        $partner = $this->add('partners', ['name_ar' => $name, 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true]);

        return $this->add('partner_programs', ['partner_id' => $partner, 'program_id' => $this->program(), 'is_active' => true]);
    }

    private function family(string $code, int $members = 3, ?int $link = null, array $data = []): int
    {
        $family = $this->add('families', ['code' => $code] + $data);
        for ($i = 1; $i <= $members; $i++) {
            $person = $this->add('people', ['first_name' => "$code-$i"]);
            $this->add('family_members', ['family_id' => $family, 'person_id' => $person, 'is_receiver' => $i === 1]);
        }
        if ($link !== null) {
            $this->add('family_enrollments', ['family_id' => $family, 'partner_program_id' => $link, 'is_active' => true]);
        }

        return $family;
    }

    private function distribution(array $over = []): int
    {
        return app(DistributionSetup::class)->save($this->admin, $this->center, null, $over + ['name' => 'توزيعة '.DB::table('distributions')->count(), 'kind' => 'cash',
            'program_id' => $this->program(), 'distributed_on' => '2026-12-20', 'exchange_rate' => '1', 'payout_scale_id' => $this->scale, 'notes' => '', 'items' => [],
            'budget_id' => $this->budgetFor($this->center, $over['kind'] ?? 'cash', $this->program())]);
    }

    private function budget(array $over = []): int
    {
        return app(Budgets::class)->save($this->admin, $this->center, null, $over + ['name' => 'ميزانية '.DB::table('budgets')->count(), 'kind' => 'cash', 'funder_partner_id' => '', 'funder_name' => 'ممول',
            'amount' => '1000', 'currency' => 'SYP', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'notes' => '']);
    }

    private function list(int $distribution): int
    {
        return (int) DB::table('distribution_partners')->where('distribution_id', $distribution)->whereNull('deleted_at')->orderBy('id')->value('id');
    }

    private function approve(int $list): void
    {
        app(PayoutLists::class)->generate($this->admin, $this->center, $list);
        app(PayoutLists::class)->approve($this->admin, $this->center, $list);
    }

    private function receive(int $list, int $family): void
    {
        app(PayoutReceipts::class)->receive($this->admin, $this->center, $list, $family, ['method' => 'manual', 'reason' => 'حضر', 'date' => now()->toDateString()]);
    }

    private function invalid(callable $callback, string $key): void
    {
        try {
            $callback();
            $this->fail('Expected a validation error on '.$key);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    private function active(string $table, array $where): int
    {
        return DB::table($table)->where($where)->whereNull('deleted_at')->count();
    }

    public function test_a_new_distribution_takes_the_partners_that_have_families_and_a_draft_goes_with_its_partner(): void
    {
        $first = $this->link('الأولى');
        $second = $this->link('الثانية');
        $this->link('بلا عائلات');
        $family = $this->family('A1', 3, $first);
        $this->family('A2', 1, $second);
        $this->actingAs($this->admin);
        $this->budgetFor($this->center, 'cash', $this->program());
        Livewire::test(SetupScreen::class)->call('create')
            ->assertCount('form.links', 2)
            ->set('form.name', 'تلقائية')->set('form.distributed_on', '2026-12-20')->call('save')->assertHasNoErrors()->assertSee('الأولى');
        $distribution = (int) DB::table('distributions')->where('name', 'تلقائية')->value('id');
        $this->assertSame(2, $this->active('distribution_partners', ['distribution_id' => $distribution]));

        $list = (int) DB::table('distribution_partners')->where(['distribution_id' => $distribution, 'partner_program_id' => $first])->value('id');
        app(PayoutLists::class)->generate($this->admin, $this->center, $list);
        app(DistributionSetup::class)->removePartner($this->admin, $this->center, $list);
        $this->assertSame(0, $this->active('payout_list_items', ['family_id' => $family]));
        $this->assertSame(1, app(DistributionSetup::class)->addMissingPartners($this->admin, $this->center, $distribution));
        $this->assertSame(2, $this->active('distribution_partners', ['distribution_id' => $distribution]));
    }

    public function test_criteria_and_codes_choose_families_and_a_removed_family_stays_out(): void
    {
        $small = $this->family('S1', 1);
        $big = $this->family('B1', 4);
        $other = $this->family('B2', 5, $this->link('جهة'));
        $distribution = $this->distribution(['audience' => 'criteria']);
        $targets = app(Targets::class);
        $this->assertSame(0, $this->active('distribution_partners', ['distribution_id' => $distribution]));
        $this->invalid(fn () => $targets->preview($this->admin, $this->center, $distribution, []), 'criteria');
        $this->assertSame(2, $targets->preview($this->admin, $this->center, $distribution, ['members_min' => 2]));
        $this->assertSame(1, $targets->preview($this->admin, $this->center, $distribution, ['members_min' => 2, 'funding' => 'unfunded']));

        $this->assertSame(2, $targets->apply($this->admin, $this->center, $distribution, ['members_min' => 2])['added']);
        $list = $this->list($distribution);
        app(PayoutLists::class)->generate($this->admin, $this->center, $list);
        $this->assertSame(2, $this->active('payout_list_items', ['distribution_partner_id' => $list]));
        $targets->remove($this->admin, $this->center, $distribution, $other);
        $this->assertSame(1, $this->active('payout_list_items', ['distribution_partner_id' => $list]));
        $this->assertSame(0, $targets->apply($this->admin, $this->center, $distribution, ['members_min' => 2])['added']);
        $this->assertSame(1, $this->active('distribution_targets', ['distribution_id' => $distribution]));

        $added = $targets->addCodes($this->admin, $this->center, $distribution, 'S1، XX9');
        $this->assertSame(['added' => 1, 'unknown' => ['XX9']], $added);
        $this->approve($list);
        $this->invalid(fn () => $targets->remove($this->admin, $this->center, $distribution, $big), 'target');
        // Applying narrower criteria afterwards never takes a family off an approved list.
        $this->assertSame(0, $targets->apply($this->admin, $this->center, $distribution, ['members_max' => 1])['removed']);
        $this->assertSame(2, $this->active('payout_list_items', ['distribution_partner_id' => $list]));
        $this->assertSame(1, $this->active('payout_list_items', ['family_id' => $small]));
    }

    public function test_an_open_distribution_records_families_as_they_come(): void
    {
        $this->family('A1', 3);
        $distribution = $this->distribution(['audience' => 'open_event']);
        $list = $this->list($distribution);
        $lists = app(PayoutLists::class);
        $this->invalid(fn () => $lists->register($this->admin, $this->center, $list, 'A1'), 'state');
        $lists->approve($this->admin, $this->center, $list);
        $this->actingAs($this->admin);
        Livewire::test(ListScreen::class, ['center' => $this->center, 'partner' => $list])
            ->set('code', 'A1')->call('register')->assertHasNoErrors()->assertSet('code', '')
            ->set('reason', 'حضر')->call('receive')->assertHasNoErrors();
        $this->assertSame(1, $this->active('payout_list_items', ['distribution_partner_id' => $list, 'is_received' => true]));
        $this->assertSame('open_event', DB::table('distribution_targets')->where('distribution_id', $distribution)->value('source'));
        $this->invalid(fn () => $lists->register($this->admin, $this->center, $list, 'A1'), 'family_id');
        $this->invalid(fn () => $lists->register($this->admin, $this->center, $list, 'ZZ'), 'family_id');
    }

    public function test_lists_without_a_partner_appear_everywhere_and_never_reach_partner_balances(): void
    {
        $link = $this->link('الجهة المعروفة');
        $funded = $this->family('P1', 3, $link);
        $walkIn = $this->family('M1', 1);
        $budget = $this->budget();
        $partnered = $this->distribution(['links' => [$link], 'budget_id' => $budget]);
        $chosen = $this->distribution(['audience' => 'manual', 'budget_id' => $budget]);
        app(Targets::class)->addCodes($this->admin, $this->center, $chosen, 'M1');
        $partnerList = $this->list($partnered);
        $titled = $this->list($chosen);
        app(DistributionSetup::class)->saveSlot($this->admin, $this->center, $titled, null, ['slot_date' => now()->addDay()->toDateString()]);
        $this->approve($partnerList);
        $this->approve($titled);
        $this->receive($partnerList, $funded);
        $this->receive($titled, $walkIn);

        $balances = app(PartnerBalances::class);
        $partner = (int) DB::table('partner_programs')->where('id', $link)->value('partner_id');
        $this->assertSame('300.00', $balances->year($this->admin, $this->center, $partner, 2026)['delivered']);
        $this->invalid(fn () => $balances->setFigures($this->admin, $this->center, $titled, ['received_amount' => '5']), 'received_amount');
        $balances->setFigures($this->admin, $this->center, $titled, ['admin_cost' => '50']);

        $title = __('distributions.single_list');
        $this->actingAs($this->admin);
        $this->get('/ar/distribution-lists')->assertOk()->assertSee($title);
        $this->get('/ar/distributions/calendar')->assertOk();
        $this->assertContains($title, app(Calendar::class)->lists($this->admin, $this->center, $chosen)->pluck('name_ar')->all());
        $this->get("/ar/distributions/{$this->center}/$titled")->assertOk()->assertSee($title);
        $this->get("/ar/distributions/{$this->center}/$titled/print")->assertOk()->assertSee($title)->assertSee('M1');
        $this->get('/ar/distributions?distribution='.$chosen)->assertOk()->assertSee($title)->assertSee('M1');
        $this->get('/ar/families/aid-history')->assertOk()->assertSee($title);

        $report = app(FinanceReport::class);
        $byPartner = $report->report($this->admin, $this->center, 'partner', ['year' => 2026]);
        $this->assertSame('400.00', $byPartner['totals']['cash_planned']);
        $this->assertContains(__('finance.no_partner'), $byPartner['rows']->pluck('label')->all());
        $this->assertCount(0, $report->reconcile($this->admin, $this->center, 2026));
        $byBudget = $report->report($this->admin, $this->center, 'budget', ['budget' => $budget]);
        $this->assertSame('400.00', $byBudget['totals']['cash_delivered']);

        $rows = app(OperationsReports::class)->schedule($this->admin, $this->center, 2026)['rows'];
        $this->assertContains($title, array_column($rows, 'partner'));
        $this->get('/ar/reports/finance/export?center='.$this->center.'&distribution='.$chosen)->assertOk();

        $figures = app(Budgets::class)->find($this->admin, $this->center, $budget);
        $this->assertSame([40000, 40000, 5000, 55000, 55000], [$figures->planned, $figures->delivered, $figures->admin, $figures->remaining, $figures->unallocated]);
    }

    public function test_budget_figures_convert_currencies_and_in_kind_costs_and_warn_without_blocking(): void
    {
        $link = $this->link('جهة');
        $first = $this->family('A1', 3, $link);
        $this->family('A2', 3, $link);
        $budgets = app(Budgets::class);
        $usd = $this->budget(['amount' => '2', 'currency' => 'USD']);
        $setup = app(DistributionSetup::class);
        $this->invalid(fn () => $this->distribution(['budget_id' => $usd]), 'exchange_rate');
        $cash = $this->distribution(['budget_id' => $usd, 'exchange_rate' => '100', 'links' => [$link]]);
        $list = $this->list($cash);
        app(PayoutLists::class)->generate($this->admin, $this->center, $list);
        $this->assertSame([600, 'USD'], [$budgets->find($this->admin, $this->center, $usd)->draft, 'USD']);
        $this->assertSame('4.00', $budgets->overrun($this->center, $cash, $list)['over']);
        app(PayoutLists::class)->approve($this->admin, $this->center, $list);
        $this->assertSame(-400, $budgets->find($this->admin, $this->center, $usd)->unallocated);

        // A budget is cash or in kind, never both.
        $usdKind = $this->budget(['amount' => '20', 'currency' => 'USD', 'kind' => 'in_kind']);
        $this->invalid(fn () => $this->distribution(['kind' => 'in_kind', 'payout_scale_id' => '', 'budget_id' => $usd]), 'budget_id');
        $kind = $this->distribution(['kind' => 'in_kind', 'budget_id' => $usdKind, 'payout_scale_id' => '', 'exchange_rate' => '', 'links' => [$link],
            'items' => [['item_name' => 'سلة', 'unit' => 'سلة', 'quantity' => '1', 'basis' => 'per_family']]]);
        $budgets->unlink($this->admin, $this->center, $usdKind, $kind);
        $this->invalid(fn () => $budgets->link($this->admin, $this->center, $usd, $kind), 'distribution');
        $budgets->link($this->admin, $this->center, $usdKind, $kind);
        $this->invalid(fn () => $budgets->save($this->admin, $this->center, $usdKind, ['name' => 'م', 'kind' => 'cash', 'funder_name' => 'م', 'amount' => '2', 'currency' => 'USD', 'starts_on' => '2026-01-01']), 'kind');
        $this->assertSame('no_cost', $budgets->find($this->admin, $this->center, $usdKind)->distributions->firstWhere('id', $kind)->issue);
        $setup->save($this->admin, $this->center, $kind, ['name' => DB::table('distributions')->where('id', $kind)->value('name'), 'kind' => 'in_kind', 'program_id' => $this->program(),
            'distributed_on' => '2026-12-20', 'budget_id' => $usdKind, 'in_kind_cost' => '8', 'items' => [['id' => DB::table('distribution_items')->where('distribution_id', $kind)->value('id'), 'item_name' => 'سلة', 'unit' => 'سلة', 'quantity' => '1', 'basis' => 'per_family']]]);
        $kindList = $this->list($kind);
        $this->approve($kindList);
        $this->receive($kindList, $first);
        $row = $budgets->find($this->admin, $this->center, $usdKind)->distributions->firstWhere('id', $kind);
        $this->assertSame([800, 400], [$row->planned, $row->delivered]);

        $this->invalid(fn () => $budgets->delete($this->admin, $this->center, $usd), 'record');
        $this->invalid(fn () => $budgets->save($this->admin, $this->center, $usdKind, ['name' => 'أخرى', 'kind' => 'in_kind', 'funder_name' => 'م', 'amount' => '2', 'currency' => 'EUR', 'starts_on' => '2026-01-01']), 'currency');
        $budgets->unlink($this->admin, $this->center, $usdKind, $kind);
        $this->assertNull(DB::table('distributions')->where('id', $kind)->value('in_kind_cost'));
        $this->actingAs($this->admin);
        $this->get('/ar/budgets?budget='.$usd)->assertOk()->assertSee(__('budgets.over_badge'));
        $this->get("/ar/budgets/{$this->center}/$usd/export?format=pdf")->assertOk();
        $this->get("/en/budgets/{$this->center}/$usd/export?format=xlsx")->assertOk();
    }

    public function test_budgets_need_balance_access_and_are_validated(): void
    {
        $budgets = app(Budgets::class);
        $entry = $this->account('entry', 'data_entry', $this->center);
        $this->actingAs($entry);
        Livewire::test(BudgetScreen::class)->call('create')->set('form.name', 'من الإدخال')->set('form.program_id', '')->set('form.funder_name', 'ممول')->set('form.amount', '1,500')->call('save')->assertHasNoErrors()->assertSee('من الإدخال');
        $this->assertSame('1500.00', DB::table('budgets')->where('name', 'من الإدخال')->value('amount'));
        Livewire::test(BudgetScreen::class)->call('create')->set('form.name', 'من الإدخال')->set('form.program_id', '')->set('form.amount', '0')->call('save')->assertHasErrors(['name', 'amount', 'funder_name']);

        $viewer = $this->account('reader', 'viewer', $this->center);
        try {
            $budgets->save($viewer, $this->center, null, ['name' => 'x']);
            $this->fail('A viewer saved a budget');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $outsider = $this->account('outsider', 'administrator', $this->secondCenter());
        $this->actingAs($outsider)->get('/ar/budgets?center='.$this->center)->assertForbidden();
    }
}
