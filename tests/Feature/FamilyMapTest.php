<?php

namespace Tests\Feature;

use App\Livewire\Families\Map;
use App\Services\AccountAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class FamilyMapTest extends TestCase
{
    use RefreshDatabase;

    private function family(int $center, string $code, array $values = []): int
    {
        return (int) DB::table('families')->insertGetId($values + [
            'center_id' => $center, 'code' => $code, 'latitude' => '36.200000', 'longitude' => '37.100000',
            'mobile' => 'MAP-PRIVATE-PHONE', 'notes' => 'MAP-PRIVATE-NOTE', 'lives_with_other_family' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_bilingual_map_route_exposes_only_scoped_locations_and_profile_links(): void
    {
        $center = $this->seedBase();
        $family = $this->family($center, 'MAP001');
        $this->family($this->secondCenter(), 'FOREIGN01');
        $this->family($center, 'DELETED01', ['deleted_at' => now()]);
        $this->actingAs($this->account('viewer', 'viewer', $center));

        foreach (['ar', 'en'] as $locale) {
            $this->get('/'.$locale.'/families/map')->assertOk()->assertSee('MAP001')
                ->assertDontSee('FOREIGN01')->assertDontSee('DELETED01')
                ->assertDontSee('MAP-PRIVATE-PHONE')->assertDontSee('MAP-PRIVATE-NOTE');
            app()->setLocale($locale);
            Livewire::test(Map::class)->assertViewHas('points', fn ($points) => $points === [[
                'code' => 'MAP001', 'latitude' => 36.2, 'longitude' => 37.1,
                'url' => route('families.show', ['locale' => $locale, 'center' => $center, 'family' => $family]),
            ]]);
        }
    }

    public function test_search_and_filters_reuse_the_family_list_and_refresh_marker_payload(): void
    {
        $center = $this->seedBase();
        $this->family($center, 'MAP001');
        $this->family($center, 'MAP002', ['lives_with_other_family' => true]);
        $this->actingAs($this->account('viewer', 'viewer', $center));

        Livewire::test(Map::class)->assertViewHas('total', 2)->assertViewHas('points', fn ($points) => count($points) === 2)
            ->set('search', 'MAP001')->assertViewHas('points', fn ($points) => array_column($points, 'code') === ['MAP001'])
            ->set('search', '')->set('filters.shared', 'yes')->assertViewHas('total', 1)
            ->assertViewHas('points', fn ($points) => array_column($points, 'code') === ['MAP002'])
            ->call('clearFilters')->assertViewHas('total', 2);
    }

    public function test_missing_and_invalid_coordinates_have_no_markers_and_an_empty_state(): void
    {
        $center = $this->seedBase();
        $this->family($center, 'NOPOINT1', ['latitude' => null]);
        $this->family($center, 'NOPOINT2', ['longitude' => null]);
        $this->family($center, 'NOPOINT3', ['latitude' => '91.000000']);
        $this->actingAs($this->account('viewer', 'viewer', $center));

        Livewire::test(Map::class)->assertViewHas('total', 3)->assertViewHas('points', [])
            ->assertSee(__('family-ui.map_empty'))->assertDontSee('<family-locations-map', false);
    }

    public function test_map_rechecks_family_capability_after_revocation(): void
    {
        $center = $this->seedBase();
        $actor = $this->account('viewer', 'viewer', $center);
        $this->actingAs($actor);
        $page = Livewire::test(Map::class);
        DB::table('account_center_capabilities')->where('account_id', $actor->id)->where('capability', 'families.view')->update(['revoked_at' => now()]);
        AccountAccess::forget();
        $page->call('$refresh')->assertForbidden();
        $this->get('/en/families/map')->assertForbidden();
    }

    public function test_mapped_families_have_paginated_keyboard_links_and_filters_reset_the_page(): void
    {
        $center = $this->seedBase();
        $ids = [];
        for ($i = 1; $i <= 27; $i++) {
            $ids[$i] = $this->family($center, 'MAP'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), ['lives_with_other_family' => $i === 27]);
        }
        $this->actingAs($this->account('viewer', 'viewer', $center));
        $firstUrl = route('families.show', ['locale' => app()->getLocale(), 'center' => $center, 'family' => $ids[1]]);
        $lastUrl = route('families.show', ['locale' => app()->getLocale(), 'center' => $center, 'family' => $ids[27]]);

        Livewire::test(Map::class)->assertViewHas('mappedFamilies', fn ($rows) => $rows->total() === 27 && $rows->count() === 25)
            ->assertSee('href="'.$firstUrl.'"', false)->assertDontSee('href="'.$lastUrl.'"', false)
            ->call('nextPage')->assertViewHas('mappedFamilies', fn ($rows) => $rows->currentPage() === 2 && $rows->count() === 2)
            ->assertSee('href="'.$lastUrl.'"', false)->assertDontSee('href="'.$firstUrl.'"', false)
            ->set('search', 'MAP001')->assertViewHas('mappedFamilies', fn ($rows) => $rows->currentPage() === 1 && $rows->count() === 1)
            ->call('clearFilters')->call('nextPage')->set('filters.shared', 'yes')
            ->assertViewHas('mappedFamilies', fn ($rows) => $rows->currentPage() === 1 && $rows->count() === 1)
            ->assertSee('href="'.$lastUrl.'"', false)->call('clearFilters')
            ->assertViewHas('mappedFamilies', fn ($rows) => $rows->currentPage() === 1 && $rows->count() === 25);
    }
}
