<?php

namespace Tests\Feature;

use App\Livewire\Distributions\Setup\Index;
use App\Livewire\Distributions\Setup\Scales;
use App\Models\Account;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DistributionSetupTest extends TestCase
{
    use RefreshDatabase;

    private function program(string $code = 'CP'): int
    {
        $id = DB::table('programs')->where('code', $code)->value('id');

        return (int) ($id ?? DB::table('programs')->insertGetId(['code' => $code, 'name_ar' => 'برنامج '.$code, 'sort_order' => 9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function link(int $center, string $name = 'كنيسة الأمل', string $program = 'CP'): int
    {
        $partner = (int) DB::table('partners')->insertGetId(['center_id' => $center, 'name_ar' => $name, 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('partner_programs')->insertGetId(['center_id' => $center, 'partner_id' => $partner, 'program_id' => $this->program($program), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function scale(int $actorId, int $center): int
    {
        return app(PayoutScales::class)->save(Account::find($actorId), $center, null, ['name' => 'سلّم 2026', 'steps' => [['members_count' => 1, 'amount' => '10'], ['members_count' => 4, 'amount' => '25.50']]]);
    }

    private function denied(callable $callback, int $status = 403): void
    {
        try {
            $callback();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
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

    private function budget(string $kind, mixed $program): int
    {
        return $this->budgetFor((int) DB::table('centers')->where('code', 'ALP')->value('id'), $kind, $program);
    }

    private function cash(int $scale, array $over = []): array
    {
        return $over + ['name' => 'توزيع كانون', 'kind' => 'cash', 'program_id' => $this->program(), 'distributed_on' => '2026-12-20', 'exchange_rate' => '13500', 'payout_scale_id' => $scale, 'notes' => '', 'items' => [], 'budget_id' => $this->budget('cash', $over['program_id'] ?? $this->program())];
    }

    public function test_the_month_is_enough_and_saving_it_again_keeps_the_stored_day(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $svc = app(DistributionSetup::class);
        $scale = $this->scale($admin->id, $center);
        $day = fn (int $id) => substr((string) DB::table('distributions')->where('id', $id)->value('distributed_on'), 0, 10);

        $id = $svc->save($admin, $center, null, $this->cash($scale, ['distributed_on' => '2026-12']));
        $this->assertSame('2026-12-01', $day($id));

        DB::table('distributions')->where('id', $id)->update(['distributed_on' => '2026-12-20']);
        $svc->save($admin, $center, $id, $this->cash($scale, ['distributed_on' => '2026-12']));
        $this->assertSame('2026-12-20', $day($id));
        $svc->save($admin, $center, $id, $this->cash($scale, ['distributed_on' => '2027-01']));
        $this->assertSame('2027-01-01', $day($id));
        $this->invalid(fn () => $svc->save($admin, $center, null, $this->cash($scale, ['distributed_on' => '2026-13'])), 'distributed_on');
    }

    public function test_pages_are_bilingual_in_the_menu_and_limited_to_distribution_viewers(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $svc = app(DistributionSetup::class);
        $id = $svc->save($admin, $center, null, $this->cash($this->scale($admin->id, $center)));
        $viewer = $this->account('reader', 'viewer', $center);
        $this->actingAs($viewer)->get('/ar/distributions')->assertOk()->assertSee('توزيع كانون')->assertDontSee('wire:click="create"', false);
        $this->get('/en/distributions')->assertOk()->assertSee('Distributions')->assertSee('dir="ltr"', false);
        $this->get('/ar/distributions/scales')->assertOk()->assertSee('سلّم 2026');
        $this->get('/en/distributions/scales')->assertOk()->assertSee('Payout scales');
        $this->get('/ar')->assertSee(route('distributions.index', ['locale' => 'ar']), false)->assertSee(route('distributions.scales', ['locale' => 'ar']), false);
        $this->denied(fn () => $svc->save($viewer, $center, $id, $this->cash(1)));
        $this->denied(fn () => app(PayoutScales::class)->delete($viewer, $center, 1));
        $nobody = $this->account('nobody', null, $center);
        $this->actingAs($nobody)->get('/ar/distributions')->assertForbidden();
    }

    public function test_cash_distribution_needs_a_scale_and_cannot_carry_items(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $svc = app(DistributionSetup::class);
        $scale = $this->scale($admin->id, $center);
        $this->invalid(fn () => $svc->save($admin, $center, null, $this->cash($scale, ['payout_scale_id' => ''])), 'payout_scale_id');
        $this->invalid(fn () => $svc->save($admin, $center, null, $this->cash($scale, ['items' => [['item_name' => 'أرز', 'unit' => 'كغ', 'quantity' => '5', 'basis' => 'per_family']]])), 'items');
        $this->invalid(fn () => $svc->save($admin, $center, null, $this->cash($scale, ['exchange_rate' => '-3'])), 'exchange_rate');
        $this->invalid(fn () => $svc->save($admin, $center, null, $this->cash($scale, ['distributed_on' => '2026-02-30'])), 'distributed_on');
        $this->invalid(fn () => $svc->save($admin, $center, null, $this->cash($scale, ['name' => ''])), 'name');
        $other = $this->secondCenter();
        $foreign = $this->scale($this->account('other', 'administrator', $other)->id, $other);
        $this->invalid(fn () => $svc->save($admin, $center, null, $this->cash($foreign)), 'payout_scale_id');
        $id = $svc->save($admin, $center, null, $this->cash($scale));
        $row = DB::table('distributions')->find($id);
        $this->assertSame('cash', $row->kind);
        $this->assertSame('13500.0000', $row->exchange_rate);
        $this->assertSame($scale, (int) $row->payout_scale_id);
        $this->invalid(fn () => $svc->save($admin, $center, null, $this->cash($scale)), 'name');
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'distributions.created', 'subject_id' => $id]);
    }

    public function test_in_kind_distribution_has_items_and_no_scale_or_rate(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $svc = app(DistributionSetup::class);
        $base = ['name' => 'سلة غذائية', 'kind' => 'in_kind', 'program_id' => $this->program(), 'distributed_on' => '2026-12-22', 'notes' => '', 'budget_id' => $this->budget('in_kind', $this->program())];
        $item = ['item_name' => 'أرز', 'unit' => 'كغ', 'quantity' => '5', 'basis' => 'per_family'];
        $this->invalid(fn () => $svc->save($admin, $center, null, $base + ['items' => []]), 'items');
        $this->invalid(fn () => $svc->save($admin, $center, null, $base + ['items' => [$item], 'payout_scale_id' => 1]), 'kind');
        $this->invalid(fn () => $svc->save($admin, $center, null, $base + ['items' => [$item, $item]]), 'items.1.item_name');
        $this->invalid(fn () => $svc->save($admin, $center, null, $base + ['items' => [['quantity' => '0'] + $item]]), 'items.0.quantity');
        $this->invalid(fn () => $svc->save($admin, $center, null, $base + ['items' => [['basis' => 'x'] + $item]]), 'items.0.basis');
        $id = $svc->save($admin, $center, null, $base + ['items' => [$item, ['item_name' => 'زيت', 'unit' => 'ليتر', 'quantity' => '1.5', 'basis' => 'per_member'], ['item_name' => '', 'unit' => '', 'quantity' => '']]]);
        $row = DB::table('distributions')->find($id);
        $this->assertNull($row->payout_scale_id);
        $this->assertNull($row->exchange_rate);
        $this->assertSame(2, DB::table('distribution_items')->where('distribution_id', $id)->count());
        // Edit: change a quantity, drop one item, add one.
        $found = $svc->find($admin, $center, $id);
        $rice = $found->items->firstWhere('item_name', 'أرز');
        $svc->save($admin, $center, $id, $base + ['items' => [['id' => $rice->id, 'quantity' => '7'] + $item, ['item_name' => 'سكر', 'unit' => 'كغ', 'quantity' => '2', 'basis' => 'per_family']]]);
        $live = DB::table('distribution_items')->where('distribution_id', $id)->whereNull('deleted_at')->orderBy('id')->get();
        $this->assertSame(['أرز', 'سكر'], $live->pluck('item_name')->all());
        $this->assertSame('7.00', $live[0]->quantity);
        $this->assertSame(1, DB::table('distribution_items')->where('distribution_id', $id)->whereNotNull('deleted_at')->count(), 'removed items are soft deleted, not erased');
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'distributions.updated', 'subject_id' => $id]);
    }

    public function test_partners_follow_the_distribution_program_and_have_slots(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $svc = app(DistributionSetup::class);
        $id = $svc->save($admin, $center, null, $this->cash($this->scale($admin->id, $center)));
        $ok = $this->link($center);
        $wrong = $this->link($center, 'جمعية أخرى', 'OTH');
        $this->invalid(fn () => $svc->addPartner($admin, $center, $id, $wrong), 'partner_program_id');
        $this->invalid(fn () => $svc->addPartner($admin, $center, $id, ''), 'partner_program_id');
        $dp = $svc->addPartner($admin, $center, $id, $ok);
        $this->invalid(fn () => $svc->addPartner($admin, $center, $id, $ok), 'partner_program_id');
        $this->assertSame([], $svc->availableLinks($center, $id)->pluck('id')->diff([])->all());
        $this->invalid(fn () => $svc->saveSlot($admin, $center, $dp, null, []), 'slot_date');
        $this->invalid(fn () => $svc->saveSlot($admin, $center, $dp, null, ['slot_date' => '2026-13-01']), 'slot_date');
        $slot = $svc->saveSlot($admin, $center, $dp, null, ['slot_date' => '2026-12-21', 'slot_time' => 'من 10 إلى 2']);
        $svc->saveSlot($admin, $center, $dp, $slot, ['slot_date' => '2026-12-22', 'slot_time' => 'من 10 إلى 2']);
        $this->assertSame('2026-12-22', substr(DB::table('distribution_slots')->find($slot)->slot_date, 0, 10));
        $found = $svc->find($admin, $center, $id);
        $this->assertCount(1, $found->partners);
        $this->assertCount(1, $found->partners[0]->slots);
        $svc->deleteSlot($admin, $center, $dp, $slot);
        $this->assertNotNull(DB::table('distribution_slots')->find($slot)->deleted_at);
        // Remove and bring back the same pair.
        $svc->removePartner($admin, $center, $dp);
        $this->assertSame($dp, $svc->addPartner($admin, $center, $id, $ok));
        // A distribution without a program takes any link.
        $free = $svc->save($admin, $center, null, $this->cash(DB::table('payout_scales')->value('id'), ['name' => 'عام', 'program_id' => '']));
        $svc->addPartner($admin, $center, $free, $wrong);
        // Another center's link is refused.
        $other = $this->secondCenter();
        $this->invalid(fn () => $svc->addPartner($admin, $center, $id, $this->link($other, 'جهة غريبة')), 'partner_program_id');
    }

    public function test_started_lists_lock_the_money_side_and_protect_against_deletes(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $svc = app(DistributionSetup::class);
        $scale = $this->scale($admin->id, $center);
        $id = $svc->save($admin, $center, null, $this->cash($scale));
        $dp = $svc->addPartner($admin, $center, $id, $this->link($center));
        $this->assertFalse($svc->isLocked($id));
        $family = (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => 'F1', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('payout_list_items')->insert(['center_id' => $center, 'distribution_partner_id' => $dp, 'family_id' => $family, 'members_count' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue($svc->isLocked($id));
        $this->invalid(fn () => $svc->save($admin, $center, $id, $this->cash($scale, ['exchange_rate' => '14000'])), 'locked');
        $this->invalid(fn () => $svc->save($admin, $center, $id, $this->cash($scale, ['kind' => 'in_kind', 'payout_scale_id' => '', 'exchange_rate' => '', 'items' => [['item_name' => 'أ', 'unit' => 'ب', 'quantity' => '1', 'basis' => 'per_family']]])), 'locked');
        // A draft row no longer keeps its partner; a received one does.
        DB::table('payout_list_items')->where('distribution_partner_id', $dp)->update(['is_received' => true]);
        $this->invalid(fn () => $svc->removePartner($admin, $center, $dp), 'partner');
        $this->invalid(fn () => $svc->delete($admin, $center, $id), 'record');
        // Name, date and notes stay editable.
        $svc->save($admin, $center, $id, $this->cash($scale, ['name' => 'اسم جديد', 'distributed_on' => '2026-12-30', 'notes' => 'ملاحظة']));
        $this->assertSame('اسم جديد', DB::table('distributions')->find($id)->name);
        // A set-up-only distribution can be deleted (soft), with its partners and slots.
        $free = $svc->save($admin, $center, null, $this->cash($scale, ['name' => 'مسودة']));
        $fdp = $svc->addPartner($admin, $center, $free, DB::table('partner_programs')->value('id'));
        $svc->saveSlot($admin, $center, $fdp, null, ['slot_date' => '2026-12-25']);
        $svc->delete($admin, $center, $free);
        $this->assertNotNull(DB::table('distributions')->find($free)->deleted_at);
        $this->assertSame(0, DB::table('distribution_slots')->where('distribution_partner_id', $fdp)->whereNull('deleted_at')->count());
        $this->assertSame(404, $this->codeOf(fn () => $svc->find($admin, $center, $free)));
    }

    private function codeOf(callable $c): int
    {
        try {
            $c();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }

        return 200;
    }

    public function test_scales_validate_steps_and_keep_one_default(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $svc = app(PayoutScales::class);
        $this->invalid(fn () => $svc->save($admin, $center, null, ['name' => 'س', 'steps' => []]), 'steps');
        $this->invalid(fn () => $svc->save($admin, $center, null, ['name' => 'س', 'steps' => [['members_count' => 0, 'amount' => '5']]]), 'steps.0.members_count');
        $this->invalid(fn () => $svc->save($admin, $center, null, ['name' => 'س', 'steps' => [['members_count' => 2, 'amount' => '-1']]]), 'steps.0.amount');
        $this->invalid(fn () => $svc->save($admin, $center, null, ['name' => 'س', 'steps' => [['members_count' => 2, 'amount' => '1.234']]]), 'steps.0.amount');
        $this->invalid(fn () => $svc->save($admin, $center, null, ['name' => 'س', 'steps' => [['members_count' => 2, 'amount' => '1'], ['members_count' => 2, 'amount' => '2']]]), 'steps.1.members_count');
        $first = $svc->save($admin, $center, null, ['name' => 'الأول', 'steps' => [['members_count' => 1, 'amount' => '10'], ['members_count' => 3, 'amount' => '30']]]);
        $this->assertSame(1, DB::table('payout_scales')->where('is_default', true)->count());
        $this->assertTrue((bool) DB::table('payout_scales')->find($first)->is_default, 'the only scale is the default');
        $this->invalid(fn () => $svc->save($admin, $center, null, ['name' => 'الأول', 'steps' => [['members_count' => 1, 'amount' => '1']]]), 'name');
        $second = $svc->save($admin, $center, null, ['name' => 'الثاني', 'is_default' => true, 'steps' => [['members_count' => 1, 'amount' => '20']]]);
        $this->assertFalse((bool) DB::table('payout_scales')->find($first)->is_default);
        $this->assertTrue((bool) DB::table('payout_scales')->find($second)->is_default);
        $this->invalid(fn () => $svc->save($admin, $center, $second, ['name' => 'الثاني', 'is_default' => false, 'steps' => [['members_count' => 1, 'amount' => '20']]]), 'is_default');
        // Amounts: exact step, above the last step takes the last, below the first has none.
        $this->assertSame('30.00', $svc->amountFor($first, 3));
        $this->assertSame('30.00', $svc->amountFor($first, 9));
        $this->assertSame('10.00', $svc->amountFor($first, 1));
        $this->assertNull($svc->amountFor($first, 2));
        // Edit: change one amount, drop a step, add one; the dropped step is soft deleted and comes back on re-add.
        $svc->save($admin, $center, $first, ['name' => 'الأول', 'is_default' => false, 'steps' => [['members_count' => 1, 'amount' => '11'], ['members_count' => 5, 'amount' => '50']]]);
        $this->assertSame([1, 5], DB::table('payout_scale_steps')->where('payout_scale_id', $first)->whereNull('deleted_at')->orderBy('members_count')->pluck('members_count')->map(fn ($v) => (int) $v)->all());
        $svc->save($admin, $center, $first, ['name' => 'الأول', 'is_default' => false, 'steps' => [['members_count' => 1, 'amount' => '11'], ['members_count' => 3, 'amount' => '33']]]);
        $this->assertSame(3, DB::table('payout_scale_steps')->where('payout_scale_id', $first)->count(), 'steps 1, 3 (restored), 5 (soft deleted): no duplicate row');
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'distributions.scale_updated', 'subject_id' => $first]);
        // Delete rules: not the default, not one in use.
        $this->invalid(fn () => $svc->delete($admin, $center, $second), 'record');
        DB::table('distributions')->insert(['center_id' => $center, 'name' => 'يستخدم', 'kind' => 'cash', 'payout_scale_id' => $first, 'created_at' => now(), 'updated_at' => now()]);
        $this->invalid(fn () => $svc->delete($admin, $center, $first), 'record');
        $third = $svc->save($admin, $center, null, ['name' => 'الثالث', 'steps' => [['members_count' => 1, 'amount' => '1']]]);
        $svc->delete($admin, $center, $third);
        $this->assertNotNull(DB::table('payout_scales')->find($third)->deleted_at);
        // Another center's scale is invisible.
        $other = $this->secondCenter();
        $this->denied(fn () => $svc->find($admin, $other, $first));
        $this->assertSame(404, $this->codeOf(fn () => $svc->find($admin, $center, 999999)));
    }

    public function test_livewire_screens_create_and_edit(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $this->actingAs($admin);
        Livewire::test(Scales::class)->call('create')
            ->set('form.name', 'سلّم الشاشة')->set('form.steps.0.members_count', '1')->set('form.steps.0.amount', '12')
            ->call('addStep')->set('form.steps.1.amount', '24')->call('save')->assertHasNoErrors();
        $scale = (int) DB::table('payout_scales')->where('name', 'سلّم الشاشة')->value('id');
        $this->assertSame(2, DB::table('payout_scale_steps')->where('payout_scale_id', $scale)->count());
        Livewire::test(Scales::class)->call('create')->set('form.name', '')->call('save')->assertHasErrors(['name', 'steps.0.amount']);

        $link = $this->link($center);
        Livewire::test(Index::class)->call('create')->assertSee(__('distributions.need_budget'));
        $budget = $this->budget('cash', $this->program());
        Livewire::test(Index::class)->call('create')->assertSet('form.budget_id', (string) $budget)->assertSet('form.payout_scale_id', (string) $scale)
            ->set('form.name', 'توزيعة الشاشة')->set('form.distributed_on', '2026-12-24')->call('save')->assertHasNoErrors()
            ->assertSee('توزيعة الشاشة')
            ->set('newPartner', (string) $link)->call('addPartner')->assertHasNoErrors()
            ->set('form.kind', 'in_kind')->assertSet('form.items.0.basis', 'per_family');
        $id = (int) DB::table('distributions')->where('name', 'توزيعة الشاشة')->value('id');
        $this->assertSame('cash', DB::table('distributions')->find($id)->kind);
        $dp = (int) DB::table('distribution_partners')->where('distribution_id', $id)->value('id');
        Livewire::test(Index::class)->call('edit', $id)->assertSet('stage', 'lists')->call('show', 'setup')
            ->set("slotInputs.$dp.slot_date", '2026-12-26')->set("slotInputs.$dp.slot_time", 'صباحاً')->call('addSlot', $dp)->assertHasNoErrors()
            ->assertSee('صباحاً');
        $this->assertSame(1, DB::table('distribution_slots')->where('distribution_partner_id', $dp)->whereNull('deleted_at')->count());
        // A viewer cannot open the create form or write.
        $viewer = $this->account('reader', 'viewer', $center);
        $this->actingAs($viewer);
        Livewire::test(Index::class)->call('create')->assertForbidden();
        Livewire::test(Index::class)->call('edit', $id)->call('save')->assertForbidden();
    }

    public function test_a_partner_with_a_later_month_is_mentioned_and_nothing_is_blocked(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $svc = app(DistributionSetup::class);
        $scale = $this->scale($admin->id, $center);
        [$a, $b] = [$this->link($center, 'كنيسة أ'), $this->link($center, 'كنيسة ب')];
        $svc->save($admin, $center, null, $this->cash($scale, ['name' => 'توزيعة آذار', 'distributed_on' => '2026-03', 'links' => [$a]]));
        $svc->save($admin, $center, null, $this->cash($scale, ['name' => 'توزيعة نيسان', 'distributed_on' => '2026-04', 'links' => [$a]]));

        $this->assertCount(0, $svc->laterMonths($center, null, '2026-02', [$b]));
        $this->assertCount(0, $svc->laterMonths($center, null, '2026-04', [$a, $b]), 'the same month is not later');
        $found = $svc->laterMonths($center, null, '2026-02', [$a, $b]);
        $this->assertSame([['توزيعة آذار', '2026-03', ['كنيسة أ']]], $found->map(fn ($f) => [$f->name, $f->month, $f->partners_ar])->all());

        $form = Livewire::actingAs($admin)->test(Index::class)->call('create', $this->budget('cash', $this->program()))->set('form.links', [(string) $a, (string) $b])
            ->set('form.distributed_on', '2026-05')->assertDontSee(__('distributions.later_month'))
            ->set('form.distributed_on', '2026-02')->assertSee(__('distributions.later_month'))->assertSee('توزيعة آذار')
            ->set('form.name', 'توزيعة شباط')->set('form.payout_scale_id', (string) $scale)->call('save')->assertHasNoErrors()->assertSee(__('distributions.later_month'));
        $id = (int) DB::table('distributions')->where('name', 'توزيعة شباط')->value('id');
        $this->assertGreaterThan(0, $id);

        DB::table('distribution_partners')->where('distribution_id', $id)->update(['receipt_approved' => true, 'list_approved' => true]);
        $form->call('edit', $id)->assertDontSee(__('distributions.later_month'));
    }
}
