<?php

namespace Tests\Feature;

use App\Livewire\Distributions\Catalogue as SetupPage;
use App\Services\Distributions\Contents\Catalogue;
use App\Support\Navigation;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Breaker\BreakerCase;

/** R22: payout scales, baskets and items on one page. */
class SetupPageTest extends BreakerCase
{
    private function item(string $name = 'رز', bool $active = true): int
    {
        return app(Catalogue::class)->saveItem($this->admin, $this->center, null, ['name' => $name, 'unit' => 'كغ', 'category_id' => DB::table('item_categories')->value('id'), 'is_active' => $active]);
    }

    private function kit(int $item, string $name = 'سلة'): int
    {
        return app(Catalogue::class)->saveKit($this->admin, $this->center, null, ['name' => $name, 'notes' => 'ملاحظة', 'lines' => [['catalog_item_id' => $item, 'quantity' => '5']]]);
    }

    /** Every stored row of these distributions: what they are, what they hold, and what each family gets. */
    private function stored(int ...$ids): string
    {
        $partners = DB::table('distribution_partners')->whereIn('distribution_id', $ids)->pluck('id');
        $scales = DB::table('distributions')->whereIn('id', $ids)->pluck('payout_scale_id')->filter();

        return json_encode([
            DB::table('distributions')->whereIn('id', $ids)->orderBy('id')->get(), DB::table('distribution_kits')->whereIn('distribution_id', $ids)->orderBy('id')->get(),
            DB::table('distribution_items')->whereIn('distribution_id', $ids)->orderBy('id')->get(), DB::table('distribution_partners')->whereIn('id', $partners)->orderBy('id')->get(),
            DB::table('payout_list_items')->whereIn('distribution_partner_id', $partners)->orderBy('id')->get(),
            DB::table('payout_scale_steps')->whereIn('payout_scale_id', $scales)->orderBy('id')->get(['payout_scale_id', 'members_count', 'amount', 'deleted_at']),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function test_an_old_distribution_never_changes_when_its_scale_basket_or_items_are_edited(): void
    {
        $rice = $this->item();
        $kit = $this->kit($rice);
        $kind = $this->newDistribution('عيني', ['kind' => 'in_kind', 'payout_scale_id' => '', 'links' => [$this->link],
            'kits' => [['kit_id' => $kit, 'name' => 'سلة', 'basis' => 'per_family', 'quantity' => '1', 'lines' => [['catalog_item_id' => $rice, 'item_name' => 'رز', 'unit' => 'كغ', 'quantity' => '5']]]]]);
        $kindPartner = (int) DB::table('distribution_partners')->where('distribution_id', $kind)->value('id');
        // One list approved, one still a draft: neither may move.
        $this->approved();
        $this->generate($kindPartner);
        $before = $this->stored($this->dist, $kind);
        $this->assertStringContainsString('"amount":"10.00"', $before);
        $this->assertStringContainsString('رز', $before);

        $page = Livewire::actingAs($this->admin)->test(SetupPage::class)
            ->call('editScale', $this->scale)->assertSee(__('catalogue.scale_used', ['count' => 1]))
            ->set('form.steps.0.amount', '999')->call('addStep')->set('form.steps.1.amount', '1500')->call('save')->assertHasNoErrors()
            ->assertSee(__('catalogue.scale_copied', ['name' => 'سلّم (2)']));
        $copy = DB::table('payout_scales')->where('name', 'سلّم (2)')->value('id');
        $this->assertSame(['999.00', '1500.00'], DB::table('payout_scale_steps')->where('payout_scale_id', $copy)->orderBy('members_count')->pluck('amount')->all());

        $page->call('editKit', $kit)->set('form.lines.0.quantity', '9')->set('form.name', 'سلة أكبر')->call('save')->assertHasNoErrors()
            ->call('editItem', $rice)->set('form.name', 'رز طويل')->set('form.unit', 'كيس')->set('form.is_active', false)->call('save')->assertHasNoErrors()
            ->call('deleteKit', $kit)->assertHasNoErrors();
        $this->assertSame($before, $this->stored($this->dist, $kind));

        // Refreshing the draft and adding a late family still use what the distribution was set up with.
        $this->assertSame(0, $this->generate($kindPartner)['updated']);
        $late = $this->family('C', $this->link);
        $this->lists()->addLate($this->admin, $this->center, $this->partner, $late);
        $this->assertSame('10.00', DB::table('payout_list_items')->where('family_id', $late)->where('distribution_partner_id', $this->partner)->value('amount'));
    }

    public function test_scales_are_added_edited_in_place_and_deleted_when_nothing_uses_them(): void
    {
        $page = Livewire::actingAs($this->admin)->test(SetupPage::class)
            ->call('createScale')->set('form.name', '')->call('save')->assertHasErrors(['name', 'steps.0.amount'])
            ->set('form.name', 'سلّم الصيف')->set('form.steps.0.amount', '1,000')->call('addStep')->assertSet('form.steps.1.members_count', '2')
            ->call('addStep')->set('form.steps.1.amount', '2000')->call('removeStep', 2)->call('save')->assertHasNoErrors()->assertSet('editing', null)->assertSee(__('distributions.scale_created'));
        $id = (int) DB::table('payout_scales')->where('name', 'سلّم الصيف')->value('id');
        $page->call('editScale', $id)->set('form.steps.1.amount', '2500')->call('save')->assertSee(__('distributions.scale_saved'))->assertSee('2,500')
            ->call('editScale', $id)->call('deleteScale', $id)->assertSet('editing', null)->assertSee(__('distributions.scale_deleted'))->assertDontSee('سلّم الصيف')
            ->call('editScale', $this->scale)->call('deleteScale', $this->scale)->assertHasErrors('record');
        $this->assertNull(DB::table('payout_scales')->find($this->scale)->deleted_at);
    }

    public function test_a_basket_is_copied_and_deleted_and_ticked_items_are_stopped_together(): void
    {
        $rice = $this->item();
        $oil = $this->item('زيت');
        $salt = $this->item('ملح');
        $kit = $this->kit($rice);
        $page = Livewire::actingAs($this->admin)->test(SetupPage::class)
            ->call('editKit', $kit, true)->assertSet('editingId', null)->assertSet('form.notes', 'ملاحظة')->call('save')->assertHasNoErrors()->assertSee('سلة (نسخة)');
        $this->assertSame(2, DB::table('kits')->whereNull('deleted_at')->count());
        $page->call('deleteKit', $kit)->assertSee(__('catalogue.deleted'));
        $this->assertSame(['سلة (نسخة)'], DB::table('kits')->whereNull('deleted_at')->pluck('name')->all());

        $page->set('picked', [(string) $rice, (string) $oil])->call('switchPicked', false)->assertSet('picked', []);
        $this->assertSame([$salt], DB::table('catalog_items')->where('is_active', true)->pluck('id')->all());
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'distributions.item_updated')->count());
        $page->set('picked', [(string) $rice, (string) $salt])->call('switchPicked', true);
        $this->assertFalse((bool) DB::table('catalog_items')->find($oil)->is_active);
        $this->assertTrue((bool) DB::table('catalog_items')->find($rice)->is_active);
    }

    public function test_items_of_another_center_are_out_of_reach_and_a_reader_only_reads(): void
    {
        $rice = $this->item();
        $other = $this->secondCenter();
        $foreign = (int) DB::table('catalog_items')->insertGetId(['center_id' => $other, 'category_id' => DB::table('item_categories')->value('id'), 'name' => 'غريب', 'unit' => 'كغ', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        Livewire::actingAs($this->admin)->test(SetupPage::class)->set('picked', [(string) $foreign])->call('switchPicked', false);
        $this->assertTrue((bool) DB::table('catalog_items')->find($foreign)->is_active);

        $viewer = $this->account('viewer', 'viewer', $this->center);
        Livewire::actingAs($viewer)->test(SetupPage::class)->assertSee('رز')->assertDontSee(__('catalogue.add_item'))->assertDontSee(__('distributions.add_scale'))
            ->call('editScale', $this->scale)->assertOk()->assertDontSee(__('distributions.add_step'))->call('save')->assertForbidden();
        Livewire::test(SetupPage::class)->set('picked', [(string) $rice])->call('switchPicked', false)->assertForbidden();
        Livewire::test(SetupPage::class)->call('deleteScale', $this->scale)->assertForbidden();
        Livewire::test(SetupPage::class)->call('createScale')->assertForbidden();
    }

    public function test_both_old_addresses_open_the_same_page_and_the_menu_names_it_once(): void
    {
        $this->actingAs($this->admin);
        foreach (['distributions/scales', 'distributions/catalogue', 'distributions/catalogue?tab=kits', 'distributions/catalogue?tab=items'] as $address) {
            $this->get('/ar/'.$address)->assertOk()->assertSee('id="setup-scales"', false)->assertSee('id="setup-kits"', false)->assertSee('id="setup-items"', false);
        }
        $items = collect(Navigation::for($this->admin))->flatten(1)->keyBy('key');
        $this->assertTrue($items['payout_scales']['list']);
        $this->assertFalse($items['catalogue']['list'], 'still on "All pages", in the search and on a saved desk');
    }
}
