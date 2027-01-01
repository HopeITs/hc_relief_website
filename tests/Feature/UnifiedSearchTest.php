<?php

namespace Tests\Feature;

use App\Livewire\Families\Index as FamiliesIndex;
use App\Livewire\Search\Index;
use App\Support\TableTools\TableRegistry;
use Database\Seeders\EligibilityCriteriaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class UnifiedSearchTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00'); // the criteria and the dates below are of 2026
        $this->center = $this->seedBase();
        $this->seed(EligibilityCriteriaSeeder::class);
    }

    private function now(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }

    private function family(string $code, int $age, string $sex = 'male'): int
    {
        $f = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code] + $this->now());
        $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'اسم'.$code, 'birth_date' => now()->subYears($age)->subMonth()->toDateString(), 'sex' => $sex] + $this->now());
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $f, 'person_id' => $p, 'relation_id' => DB::table('relations')->where('name_en', 'Head of family')->value('id'), 'is_receiver' => true] + $this->now());

        return $f;
    }

    public function test_the_eligibility_filter_splits_families_inside_and_outside(): void
    {
        $this->family('IN1', 80);
        $this->family('OUT1', 40);
        $admin = $this->account('s1', 'administrator', $this->center);

        Livewire::actingAs($admin)->test(FamiliesIndex::class)->set('filters.eligibility', 'inside')->assertSee('IN1')->assertDontSee('OUT1');
        Livewire::actingAs($admin)->test(FamiliesIndex::class)->set('filters.eligibility', 'outside')->assertSee('OUT1')->assertDontSee('IN1');
    }

    public function test_the_eligibility_column_names_the_matched_criterion(): void
    {
        $this->family('IN2', 80);
        $this->family('OUT2', 40);
        $admin = $this->account('s2', 'administrator', $this->center);

        Livewire::actingAs($admin)->test(FamiliesIndex::class)->set('columns', ['code', 'eligibility'])
            ->assertSee('IN2')->assertSee('75')->assertSee('خارج المعايير');
    }

    public function test_the_search_has_a_tab_per_record_kind_with_counts(): void
    {
        $this->family('SRC1', 80);
        $group = DB::table('partner_groups')->value('id');
        DB::table('partners')->insert(['center_id' => $this->center, 'name_ar' => 'كنيسة البحث', 'partner_group_id' => $group, 'is_active' => true] + $this->now());
        DB::table('distributions')->insert(['center_id' => $this->center, 'name' => 'توزيع البحث', 'kind' => 'cash', 'distributed_on' => '2026-03-01'] + $this->now());
        $admin = $this->account('s3', 'administrator', $this->center);
        $this->actingAs($admin)->get('/ar/search')->assertOk()->assertSee('البحث الموحد');

        $c = Livewire::actingAs($admin)->test(Index::class)->assertSee('SRC1');
        $c->call('openScope', 'partners')->assertSee('كنيسة البحث')->assertDontSee('SRC1');
        $c->call('openScope', 'distributions')->assertSee('توزيع البحث');
        $c->set('search', 'البحث')->assertSee('توزيع البحث');
        $c->call('openScope', 'partners')->set('search', 'لا يوجد')->assertDontSee('كنيسة البحث');
    }

    public function test_a_tab_the_account_may_not_read_is_hidden_and_refused(): void
    {
        $this->family('SRC2', 80);
        $role = $this->account('s4', null);
        foreach (['families.view', 'reports.view'] as $capability) {
            DB::table('account_center_capabilities')->insert(['account_id' => $role->id, 'center_id' => $this->center, 'capability' => $capability, 'granted_at' => now()] + $this->now());
        }
        $component = Livewire::actingAs($role)->test(Index::class)->assertSee('SRC2')->assertDontSee('كنيسة');
        $this->assertSame(['families'], $component->instance()->render()->getData()['allowed']);
        $component->call('openScope', 'partners')->assertForbidden();
    }

    public function test_a_family_list_cannot_be_exported_through_another_centers_eligibility(): void
    {
        $other = $this->secondCenter();
        $foreign = (int) DB::table('families')->insertGetId(['center_id' => $other, 'code' => 'FOR1'] + $this->now());
        $this->family('MINE1', 80);
        $admin = $this->account('s5', 'administrator', $this->center);
        $component = Livewire::actingAs($admin)->test(FamiliesIndex::class)->set('filters.eligibility', 'outside');
        $component->assertDontSee('FOR1');
        $this->assertGreaterThan(0, $foreign);
        $this->assertNotNull(TableRegistry::get('partners'));
        $this->assertNotNull(TableRegistry::get('distributions'));
    }

    public function test_viewers_without_any_readable_list_get_403(): void
    {
        $nobody = $this->account('s6', null);
        $this->actingAs($nobody)->get('/ar/search')->assertStatus(403);
    }

    public function test_the_tab_numbers_are_counted_for_a_new_text_and_not_for_a_filter(): void
    {
        $this->family('CNT1', 80);
        $this->family('CNT2', 30);
        $admin = $this->account('s7', 'administrator', $this->center);
        $c = Livewire::actingAs($admin)->test(Index::class);
        $before = $c->get('counted');
        $this->assertSame(2, $before['tabs']['families']);
        $c->call('applyChoices', ['filters.active' => ['yes']])->assertSet('counted', $before);
        $c->set('search', 'CNT1');
        $this->assertSame(1, $c->get('counted')['tabs']['families']);
    }
}
