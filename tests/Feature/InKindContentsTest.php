<?php

namespace Tests\Feature;

use App\Livewire\Distributions\Catalogue as CatalogueScreen;
use App\Livewire\Distributions\Needs as NeedsScreen;
use App\Livewire\Distributions\Setup\Index as SetupScreen;
use App\Models\Account;
use App\Services\Distributions\Contents\Catalogue;
use App\Services\Distributions\Contents\Entitlement;
use App\Services\Distributions\Contents\Needs;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Payouts\PayoutLists;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Schema v9: item catalogue, baskets, entitlement rules and the needs sheet. */
class InKindContentsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
    }

    private function add(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function link(): int
    {
        $partner = $this->add('partners', ['name_ar' => 'جهة', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true]);

        return $this->add('partner_programs', ['partner_id' => $partner, 'program_id' => DB::table('programs')->where('code', 'CP')->value('id'), 'is_active' => true]);
    }

    private function family(string $code, int $members, int $link): int
    {
        $family = $this->add('families', ['code' => $code]);
        for ($i = 1; $i <= $members; $i++) {
            $person = $this->add('people', ['first_name' => "$code-$i"]);
            $this->add('family_members', ['family_id' => $family, 'person_id' => $person, 'is_receiver' => $i === 1]);
        }
        $this->add('family_enrollments', ['family_id' => $family, 'partner_program_id' => $link, 'is_active' => true]);

        return $family;
    }

    private function food(): array
    {
        return ['name' => 'سلة غذائية', 'basis' => 'tiers', 'tiers' => [['from' => '1', 'qty' => '1'], ['from' => '4', 'qty' => '2'], ['from' => '7', 'qty' => '3']], 'lines' => [
            ['item_name' => 'رز', 'unit' => 'كغ', 'quantity' => '5'], ['item_name' => 'زيت', 'unit' => 'لتر', 'quantity' => '1.5'],
        ]];
    }

    private function inKind(array $over = [], ?int $id = null): int
    {
        return app(DistributionSetup::class)->save($this->admin, $this->center, $id, $over + ['name' => 'عيني', 'kind' => 'in_kind',
            'program_id' => DB::table('programs')->where('code', 'CP')->value('id'), 'distributed_on' => '2026-12-20', 'notes' => '', 'items' => [], 'kits' => [],
            'budget_id' => $this->budgetFor($this->center, 'in_kind', DB::table('programs')->where('code', 'CP')->value('id'))]);
    }

    /** The lines of each family on the list, by code: "item|total|basket|baskets". */
    private function lines(int $partner): array
    {
        return DB::table('payout_list_items as pl')->join('families as f', 'f.id', '=', 'pl.family_id')->where('pl.distribution_partner_id', $partner)->whereNull('pl.deleted_at')
            ->orderBy('f.code')->get(['f.code', 'pl.items'])
            ->mapWithKeys(fn ($r) => [$r->code => array_map(fn ($l) => $l['item_name'].'|'.$l['total'].(isset($l['kit']) ? '|'.$l['kit'].'|'.$l['kits'] : ''), json_decode($r->items, true))])->all();
    }

    public function test_the_three_rules_give_each_family_size_its_number(): void
    {
        $tiers = ['tiers' => [['from' => 1, 'qty' => '1'], ['from' => 4, 'qty' => '2'], ['from' => 7, 'qty' => '3']]];
        foreach ([2 => [1, 4, 1], 5 => [1, 10, 2], 8 => [1, 16, 3], 30 => [1, 60, 3]] as $members => [$family, $member, $tier]) {
            $this->assertEquals($family, Entitlement::amount('per_family', '1', null, $members));
            $this->assertEquals($member, Entitlement::amount('per_member', '2', null, $members));
            $this->assertEquals($tier, Entitlement::amount('tiers', '1', $tiers, $members));
        }
        $this->assertSame(1.0, Entitlement::amount('tiers', '1', $tiers, 3));
        $this->assertSame(2.0, Entitlement::amount('tiers', '1', $tiers, 4));
    }

    public function test_baskets_and_items_are_saved_into_the_catalogue_priced_and_frozen(): void
    {
        $this->assertSame(8, DB::table('item_categories')->count());
        $link = $this->link();
        $this->family('A', 2, $link);
        $this->family('B', 5, $link);
        $distribution = $this->inKind(['links' => [$link], 'kits' => [$this->food()],
            'items' => [['item_name' => 'صابون', 'unit' => 'قطعة', 'quantity' => '1', 'basis' => 'per_member']]]);
        // Every item typed here is now in the catalogue, under "other" until staff move it.
        $this->assertSame(['رز', 'زيت', 'صابون'], DB::table('catalog_items')->orderBy('id')->pluck('name')->all());
        $this->assertSame(3, DB::table('distribution_items')->where('distribution_id', $distribution)->whereNotNull('catalog_item_id')->whereNotNull('category_id')->count());

        $partner = (int) DB::table('distribution_partners')->where('distribution_id', $distribution)->value('id');
        $lists = app(PayoutLists::class);
        $lists->generate($this->admin, $this->center, $partner);
        $this->assertSame([
            'A' => ['صابون|2.00', 'رز|5.00|سلة غذائية|1.00', 'زيت|1.50|سلة غذائية|1.00'],
            'B' => ['صابون|5.00', 'رز|10.00|سلة غذائية|2.00', 'زيت|3.00|سلة غذائية|2.00'],
        ], $this->lines($partner));
        // Refreshing an unchanged draft changes nothing.
        $this->assertSame(0, $lists->generate($this->admin, $this->center, $partner)['updated']);

        $needs = app(Needs::class)->of($this->admin, $this->center, $distribution);
        $this->assertSame(['approved' => 0, 'draft' => 2], $needs['families']);
        $this->assertSame(['رز' => '15', 'زيت' => '4.5', 'صابون' => '7'], collect($needs['items'])->pluck('total', 'item_name')->all());
        $this->assertSame('3', $needs['kits'][0]['total']);
        $this->assertSame([1 => 1, 2 => 1], $needs['kits'][0]['spread']);

        $lists->approve($this->admin, $this->center, $partner);
        $frozen = $this->lines($partner);
        $this->family('C', 8, $link);
        $lists->addLate($this->admin, $this->center, $partner, (int) DB::table('families')->where('code', 'C')->value('id'));
        $this->assertSame($frozen['A'], $this->lines($partner)['A']);
        $this->assertSame('رز|15.00|سلة غذائية|3.00', $this->lines($partner)['C'][1]);
        $this->assertSame('30', collect(app(Needs::class)->of($this->admin, $this->center, $distribution)['items'])->firstWhere('item_name', 'رز')['approved']);
    }

    public function test_a_family_that_gets_nothing_is_left_off_the_list(): void
    {
        $link = $this->link();
        $this->family('A', 2, $link);
        $this->family('B', 5, $link);
        $distribution = $this->inKind(['links' => [$link], 'items' => [
            ['item_name' => 'بطانية', 'unit' => 'قطعة', 'basis' => 'tiers', 'tiers' => [['from' => '1', 'qty' => '0'], ['from' => '4', 'qty' => '2']]],
        ]]);
        $partner = (int) DB::table('distribution_partners')->where('distribution_id', $distribution)->value('id');
        $result = app(PayoutLists::class)->generate($this->admin, $this->center, $partner);
        $this->assertSame(1, $result['added']);
        $this->assertSame(1, $result['skipped']['no_entitlement']);
        $this->assertSame(['B' => ['بطانية|2.00']], $this->lines($partner));
    }

    public function test_contents_are_checked_and_locked_once_a_list_starts(): void
    {
        $bad = $this->food();
        $bad['tiers'] = [['from' => '1', 'qty' => '1'], ['from' => '1', 'qty' => '2']];
        try {
            $this->inKind(['kits' => [$bad]]);
            $this->fail('tiers must grow');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('kits.0.tiers', $e->errors());
        }
        try {
            $this->inKind(['kits' => [['name' => 'فارغة', 'basis' => 'per_family', 'quantity' => '1.5', 'lines' => []]]]);
            $this->fail('an empty basket with half a number');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('kits.0.name', $e->errors());
            $this->assertArrayHasKey('kits.0.quantity', $e->errors());
        }

        $link = $this->link();
        $this->family('A', 2, $link);
        $distribution = $this->inKind(['links' => [$link], 'kits' => [$this->food()]]);
        app(PayoutLists::class)->generate($this->admin, $this->center, (int) DB::table('distribution_partners')->where('distribution_id', $distribution)->value('id'));

        // The form sends back what is stored: saving other fields still works.
        $screen = Livewire::actingAs($this->admin)->test(SetupScreen::class)->call('edit', $distribution)->set('form.notes', 'ملاحظة')->call('save')->assertHasNoErrors();
        $this->assertSame('ملاحظة', DB::table('distributions')->where('id', $distribution)->value('notes'));
        $screen->set('form.kits.0.lines.0.quantity', '6')->call('save')->assertHasErrors('locked');
        $this->assertSame('5.00', (string) DB::table('distribution_items')->where('item_name', 'رز')->value('quantity'));
    }

    public function test_the_form_copies_a_ready_basket_and_previews_a_family(): void
    {
        $catalogue = app(Catalogue::class);
        $category = (int) DB::table('item_categories')->orderBy('sort_order')->value('id');
        $rice = $catalogue->saveItem($this->admin, $this->center, null, ['name' => 'رز', 'unit' => 'كغ', 'category_id' => $category]);
        $kit = $catalogue->saveKit($this->admin, $this->center, null, ['name' => 'سلة', 'lines' => [['catalog_item_id' => $rice, 'quantity' => '5']]]);

        // The budget brings its kind and its usual basket.
        DB::table('budgets')->where('id', $this->budgetFor($this->center, 'in_kind', DB::table('programs')->where('code', 'CP')->value('id')))->update(['kit_id' => $kit]);
        $screen = Livewire::actingAs($this->admin)->test(SetupScreen::class)->call('create')->assertSet('form.kind', 'in_kind')->assertCount('form.kits', 1)
            ->set('form.kits.0.basis', 'per_member')->set('previewMembers', '4')
            ->assertSee('× 4')->set('form.name', 'عيني')->set('form.distributed_on', '2026-12-20')->call('save')->assertHasNoErrors();
        $distribution = $screen->get('editingId');

        // Editing the ready-made basket later leaves the distribution as it was.
        $catalogue->saveKit($this->admin, $this->center, $kit, ['name' => 'سلة', 'lines' => [['catalog_item_id' => $rice, 'quantity' => '9']]]);
        $this->assertSame('5.00', (string) DB::table('distribution_items')->where('distribution_id', $distribution)->value('quantity'));
        $this->assertSame($kit, (int) DB::table('distribution_kits')->where('distribution_id', $distribution)->value('kit_id'));
    }

    public function test_the_catalogue_and_needs_screens_and_their_permissions(): void
    {
        $category = (int) DB::table('item_categories')->orderBy('sort_order')->value('id');
        Livewire::actingAs($this->admin)->test(CatalogueScreen::class)
            ->call('createItem')->set('form.name', 'سكر')->set('form.unit', 'كغ')->set('form.category_id', (string) $category)->call('save')->assertHasNoErrors()->assertSee('سكر')
            ->call('createItem')->set('form.name', 'سكر')->set('form.unit', 'كغ')->set('form.category_id', (string) $category)->call('save')->assertHasErrors('name')
            ->call('close')->set('tab', 'kits')->call('createKit')->set('form.name', 'سلة')->call('save')->assertHasErrors('lines')
            ->set('form.lines.0.catalog_item_id', (string) DB::table('catalog_items')->value('id'))->set('form.lines.0.quantity', '2')->call('save')->assertHasNoErrors()->assertSee('سلة');

        $link = $this->link();
        $this->family('A', 2, $link);
        $distribution = $this->inKind(['links' => [$link], 'kits' => [$this->food()]]);
        app(PayoutLists::class)->generate($this->admin, $this->center, (int) DB::table('distribution_partners')->where('distribution_id', $distribution)->value('id'));
        Livewire::actingAs($this->admin)->test(NeedsScreen::class, ['center' => $this->center, 'distribution' => $distribution])->assertSee('رز')->assertSee('سلة غذائية');

        $url = "/ar/distributions/{$this->center}/needs/{$distribution}/export";
        $this->actingAs($this->admin)->get($url.'?format=xlsx')->assertOk();
        $this->actingAs($this->admin)->get($url.'?format=pdf')->assertOk();

        // Another center's account sees neither the catalogue nor the sheet of this one.
        $other = $this->account('stranger', 'administrator', (int) DB::table('centers')->insertGetId(['code' => 'X', 'name_ar' => 'آخر', 'name_en' => 'Other', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
        $this->actingAs($other)->get($url)->assertForbidden();
        try {
            app(Catalogue::class)->saveItem($other, $this->center, null, ['name' => 'x', 'unit' => 'y', 'category_id' => $category]);
            $this->fail('no right in this center');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
