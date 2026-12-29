<?php

namespace Tests\Feature;

use App\Livewire\Desk\Board;
use App\Livewire\Pages\Index;
use App\Livewire\Pages\Pinned;
use App\Livewire\Search\Palette;
use App\Services\AccessRoles;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;
use Tests\TestCase;

/** R06: the menu, "All pages", pinned pages, the search at the top and the bar at the bottom of a phone. */
class NavigationTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
    }

    public function test_every_menu_item_and_group_has_its_words_in_both_languages(): void
    {
        foreach (['ar', 'en'] as $locale) {
            foreach (Navigation::GROUPS as $group => $items) {
                $this->assertTrue(Lang::hasForLocale("hc.group_$group", $locale), "$locale group_$group");
                foreach ($items as $item) {
                    $this->assertTrue(Lang::hasForLocale('hc.nav_'.$item['key'], $locale), "$locale nav_".$item['key']);
                    $item['key'] === 'all_pages' || $this->assertTrue(Lang::hasForLocale('hc.about_'.$item['key'], $locale), "$locale about_".$item['key']);
                }
            }
        }
    }

    public function test_all_pages_shows_each_role_exactly_what_it_may_open(): void
    {
        foreach (array_keys(AccessRoles::ROLES) as $role) {
            $account = $this->account('pages-'.$role, $role, $this->center);
            $page = $this->actingAs($account)->get('/ar/pages')->assertOk();
            $allowed = collect(Navigation::for($account))->flatten(1)->pluck('key');
            foreach (collect(Navigation::GROUPS)->flatten(1)->pluck('key')->diff(['all_pages']) as $key) {
                $allowed->contains($key) ? $page->assertSee(__("hc.about_$key")) : $page->assertDontSee(__("hc.about_$key"));
            }
            // The bar of a phone: home, up to three pages, then "All pages".
            $this->assertLessThanOrEqual(4, count(Navigation::bottomBar(Navigation::for($account))));
        }
    }

    public function test_the_menu_shows_where_the_reader_is_once(): void
    {
        $this->actingAs($this->account('here', 'administrator', $this->center));
        foreach (['families' => 'families', 'families/create' => 'families', 'lookups' => 'lookups', 'lookups?table=programs' => 'lookups', 'funders' => 'funders', 'lookups?table=areas' => 'lookups',
            'reports' => 'reports', 'reports?report=productivity' => 'team_output', 'reports/statistics' => 'indicators', 'complaints/report' => 'complaints_report', 'admin/centers' => 'accounts'] as $address => $key) {
            $this->get('/ar/'.$address)->assertOk();
            $this->assertSame([$key], collect(Navigation::for(auth()->user()))->flatten(1)->where('current', true)->pluck('key')->all(), $address);
        }
    }

    public function test_pages_are_pinned_per_account_and_only_when_the_account_may_open_them(): void
    {
        $viewer = $this->account('viewer', 'viewer', $this->center);
        $other = $this->account('other', 'viewer', $this->center);
        $this->actingAs($viewer);
        Livewire::test(Index::class)->call('togglePin', 'visits')->call('togglePin', 'families')->assertDispatched('pins-changed');
        $this->assertSame(['visits', 'families'], Navigation::pins($viewer));
        $this->assertSame([], Navigation::pins($other));
        Livewire::test(Pinned::class)->assertSeeInOrder([__('hc.pinned_pages'), __('hc.nav_visits'), __('hc.nav_families')]);
        Livewire::test(Index::class)->call('togglePin', 'accounts')->assertForbidden();

        // A page that is no longer allowed is not shown, and comes back with the permission.
        DB::table('account_desk_layouts')->where('account_id', $viewer->id)->update(['pinned_pages' => json_encode(['accounts', 'visits'])]);
        Livewire::test(Pinned::class)->assertSee(__('hc.nav_visits'))->assertDontSee(__('hc.nav_accounts'));
        Livewire::test(Index::class)->call('togglePin', 'visits');
        $this->assertSame(['accounts'], Navigation::pins($viewer));
    }

    public function test_pinning_leaves_the_desk_alone_and_resetting_the_desk_keeps_the_pins(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        Livewire::actingAs($admin)->test(Index::class)->call('togglePin', 'budgets');
        $board = Livewire::test(Board::class, ['center' => $this->center])->assertViewHas('isDefault', true);
        $board->call('add', 'families_total')->assertViewHas('isDefault', false);
        $this->assertSame(['budgets'], Navigation::pins($admin));
        $board->call('resetLayout')->assertViewHas('isDefault', true);
        $this->assertSame(['budgets'], Navigation::pins($admin));
    }

    public function test_the_top_search_finds_pages_by_name_and_by_what_they_do(): void
    {
        $this->actingAs($this->account('finder', 'administrator', $this->center));
        app()->setLocale('ar');
        Livewire::test(Palette::class)->set('term', 'إقفال السنة')->assertSee(__('hc.nav_balances'))->assertDontSee(__('hc.about_visits'));
        $this->actingAs($this->account('reader', 'viewer', $this->center));
        Livewire::test(Palette::class)->set('term', 'إقفال السنة')->assertDontSee(__('hc.nav_balances'));
    }
}
