<?php

namespace Tests\Feature;

use App\Livewire\Budgets\Index as BudgetScreen;
use App\Livewire\Funders\Index;
use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Budgets\Budgets;
use App\Services\Budgets\Funders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** R16: the funders page, the budget form opened from it, and what an account limited to a governorate reads of a general budget. */
class FundersTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $cp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $this->cp = (int) DB::table('programs')->where('code', 'CP')->value('id');
    }

    private function row(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function budget(string $name, array $data = []): int
    {
        return $this->row('budgets', $data + ['name' => $name, 'program_id' => $this->cp, 'kind' => 'cash', 'amount' => 1000, 'currency' => 'SYP', 'starts_on' => now()->year.'-01-01']);
    }

    public function test_each_funder_shows_its_current_budgets_and_active_partners(): void
    {
        $now = $this->budget('الحالية');
        $this->budget('المنتهية', ['starts_on' => '2020-01-01', 'ends_on' => '2020-12-31']);
        $this->budget('من متبرع', ['program_id' => null, 'funder_name' => 'متبرع']);
        foreach (['شريك فعال' => true, 'شريك موقوف' => false] as $name => $active) {
            $partner = $this->row('partners', ['name_ar' => $name, 'is_active' => $active]);
            $this->row('partner_programs', ['partner_id' => $partner, 'program_id' => $this->cp, 'is_active' => true]);
        }
        $all = app(Funders::class)->all($this->admin, $this->center);
        $cp = $all['funders']->firstWhere('id', $this->cp);
        $this->assertSame([2, [$now]], [$cp->budgets->count(), $cp->current->pluck('id')->all()]);
        $this->assertSame(['شريك فعال'], $cp->partners->pluck('name_ar')->all());
        $this->assertSame(['من متبرع'], $all['others']->pluck('name')->all());
        // The figures are those of the budget itself.
        $one = app(Budgets::class)->find($this->admin, $this->center, $now);
        $this->assertSame(['amount' => $one->amount_cents, 'delivered' => $one->delivered, 'remaining' => $one->remaining], $cp->totals['SYP']);

        foreach (['ar', 'en'] as $locale) {
            $this->actingAs($this->admin)->get("/$locale/funders")->assertOk()->assertSee('الحالية')->assertDontSee('المنتهية')->assertSee('من متبرع')->assertSee('شريك فعال')->assertDontSee('شريك موقوف');
        }
        $this->get('/ar/lookups?table=programs')->assertOk()->assertSee(__('funders.from_lookups'));
    }

    public function test_a_funder_is_added_changed_and_deleted_with_the_rules_of_the_lists(): void
    {
        $page = Livewire::actingAs($this->admin)->test(Index::class)->call('create')->set('form.code', 'CP')->set('form.name_ar', 'جديد')->call('save')->assertHasErrors('code')
            ->set('form.code', 'NEW')->call('save')->assertHasNoErrors()->assertSet('editing', true);
        $id = (int) DB::table('programs')->where('code', 'NEW')->value('id');
        $page->assertSet('editingId', $id)->assertSee(__('attachments.add_logo'))->set('form.name_en', 'New one')->call('save')->assertSet('editing', false);
        $this->assertSame('New one', DB::table('programs')->where('id', $id)->value('name_en'));
        $page->call('edit', $id)->call('delete')->assertHasNoErrors()->assertSet('editing', false);
        $this->assertDatabaseMissing('programs', ['id' => $id]);
        $this->budget('مستعمل');
        $page->call('edit', $this->cp)->call('delete')->assertHasErrors('record')->assertSet('editing', true);
    }

    public function test_who_opens_the_page_and_what_each_may_do(): void
    {
        $this->budget('سرية الأرقام');
        $this->actingAs($this->account('viewer', 'viewer', $this->center))->get('/ar/funders')->assertForbidden();
        $finance = $this->account('fin', 'finance', $this->center);
        $this->actingAs($finance)->get('/ar/funders')->assertOk()->assertSee('سرية الأرقام')->assertDontSee(__('funders.new').'</', false);
        foreach (['create', 'edit'] as $method) {
            Livewire::actingAs($finance)->test(Index::class)->call($method, ...($method === 'edit' ? [$this->cp] : []))->assertForbidden();
        }
    }

    public function test_a_new_budget_from_a_funder_is_of_that_funder(): void
    {
        $mcc = (int) DB::table('programs')->where('code', 'MCC')->value('id');
        foreach ([$this->cp, $mcc] as $id) {
            Livewire::withQueryParams(['program' => [$id], 'new' => 1])->actingAs($this->admin)->test(BudgetScreen::class)->assertSet('editing', true)->assertSet('form.program_id', (string) $id);
        }
    }

    public function test_two_people_changing_one_budget_do_not_overwrite_each_other(): void
    {
        $id = $this->budget('الأصل');
        $open = fn () => Livewire::withQueryParams(['budget' => $id])->actingAs($this->admin)->test(BudgetScreen::class)->call('edit');
        [$first, $second, $third] = [$open(), $open(), $open()];
        $first->set('form.amount', '2000')->call('save')->assertHasNoErrors();
        // Another field: both changes stay.
        $second->set('form.notes', 'ملاحظة')->call('save')->assertHasNoErrors()->assertSet('editing', false);
        $row = DB::table('budgets')->where('id', $id)->first();
        $this->assertSame([2000.0, 'ملاحظة'], [(float) $row->amount, $row->notes]);
        // The same field: nothing is written until the person chooses.
        $third->set('form.amount', '3000')->call('save')->assertSet('editing', true)->assertSee(__('budgets.fields.amount'));
        $this->assertSame(2000.0, (float) DB::table('budgets')->where('id', $id)->value('amount'));
        $third->call('keepMine', 'amount')->call('save')->assertSet('editing', false);
        $this->assertSame(3000.0, (float) DB::table('budgets')->where('id', $id)->value('amount'));
    }

    public function test_a_limited_account_sees_its_share_of_a_general_budget_of_goods(): void
    {
        $cities = DB::table('cities')->pluck('id', 'code');
        $budget = $this->budget('عينية عامة', ['kind' => 'in_kind']);
        $distribution = $this->row('distributions', ['name' => 'سلال', 'kind' => 'in_kind', 'program_id' => $this->cp, 'budget_id' => $budget, 'distributed_on' => now()->toDateString(), 'in_kind_cost' => 400]);
        $partner = $this->row('partners', ['name_ar' => 'شريك', 'is_active' => true]);
        $link = $this->row('partner_programs', ['partner_id' => $partner, 'program_id' => $this->cp, 'is_active' => true]);
        $list = $this->row('distribution_partners', ['distribution_id' => $distribution, 'partner_program_id' => $link, 'list_approved' => true]);
        foreach (['H', 'A', 'A', 'A'] as $i => $code) {
            $family = $this->row('families', ['code' => 'F'.$i, 'city_id' => $cities[$code]]);
            $this->row('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $family, 'members_count' => 1, 'amount' => 0, 'is_received' => $i < 2, 'received_at' => $i < 2 ? now() : null]);
        }
        $whole = app(Budgets::class)->find($this->admin, $this->center, $budget);
        $this->assertSame([40000, 20000, 80000], [$whole->planned, $whole->delivered, $whole->remaining]);

        $limited = $this->account('hama', 'finance', $this->center);
        DB::table('account_data_scopes')->insert(['account_id' => $limited->id, 'city_id' => $cities['H'], 'created_at' => now(), 'updated_at' => now()]);
        AccountAccess::forget();
        $this->actingAs($limited);
        $mine = app(Budgets::class)->find($limited, $this->center, $budget);
        // One family of four, received: a quarter of the cost. What is left counts everyone's spending.
        $this->assertSame([10000, 10000, 80000], [$mine->planned, $mine->delivered, $mine->remaining]);
        $this->get('/ar/budgets')->assertOk()->assertSee('عينية عامة')->assertSee(__('scope.budget_left'));
        $this->get('/ar/funders')->assertOk()->assertSee('عينية عامة');
    }
}
