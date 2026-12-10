<?php

namespace Tests\Feature;

use App\Livewire\Search\Palette;
use App\Services\Families\FamilyService;
use App\Services\People\PersonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class QuickSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_finds_families_people_and_pages_inside_the_accounts_centers(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $family = app(FamilyService::class)->save($admin, $center, null, ['code' => 'QK001']);
        $status = DB::table('person_statuses')->where('is_active', true)->value('id');
        $person = app(PersonService::class)->create($admin, $center, $family, ['person' => ['first_name' => 'زكريا', 'last_name' => 'حداد'], 'status' => ['person_status_id' => $status]]);

        Livewire::actingAs($admin)->test(Palette::class)
            ->set('term', 'QK001')->assertSee("/ar/families/{$center}/{$family}", false)
            ->set('term', 'زكريا')->assertSee("/ar/people/{$center}/{$person}", false)
            ->set('term', 'الشكاوى')->assertSee('/ar/complaints', false);

        $this->actingAs($admin)->get('/ar')->assertOk()->assertSee('commandPalette', false)->assertDontSee('href="'.route('search.index', ['locale' => 'ar']).'"', false);
    }
}
