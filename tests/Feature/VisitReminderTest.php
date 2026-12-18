<?php

namespace Tests\Feature;

use App\Livewire\Visits\Index;
use App\Services\Desk\DeskCards;
use App\Services\Families\FamilyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Visit suitability of a family, the team and donor visit types, starting a visit from the agenda, and the new reminders. */
class VisitReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_family_gets_the_default_city_and_can_be_marked_suitable_for_a_visit(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $id = app(FamilyService::class)->save($admin, $center, null, ['code' => 'V001', 'visit_suitable' => '1']);
        $row = DB::table('families')->where('id', $id)->first();
        $this->assertSame((int) DB::table('cities')->where('code', 'A')->value('id'), (int) $row->city_id);
        $this->assertSame(1, (int) $row->visit_suitable);
        app(FamilyService::class)->save($admin, $center, $id, ['visit_suitable' => '']);
        $this->assertNull(DB::table('families')->where('id', $id)->value('visit_suitable'));
    }

    public function test_the_desk_counts_upcoming_visits_and_suitable_families_without_a_recent_visit(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $a = app(FamilyService::class)->save($admin, $center, null, ['code' => 'V001', 'visit_suitable' => '1']);
        $b = app(FamilyService::class)->save($admin, $center, null, ['code' => 'V002', 'visit_suitable' => '1']);
        app(FamilyService::class)->save($admin, $center, null, ['code' => 'V003', 'visit_suitable' => '0']);
        $type = (int) DB::table('visit_types')->where('code', 'team')->value('id');
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('visits')->insert(['center_id' => $center, 'family_id' => $a, 'visit_type_id' => $type, 'state' => 'scheduled', 'scheduled_on' => now()->addDays(3)->toDateString()] + $now);
        DB::table('visits')->insert(['center_id' => $center, 'family_id' => $b, 'visit_type_id' => $type, 'state' => 'done', 'scheduled_on' => now()->subDays(20)->toDateString(), 'visited_on' => now()->subDays(20)->toDateString()] + $now);
        $cards = collect(app(DeskCards::class)->for($admin, $center))->keyBy('key');
        $this->assertSame(1, $cards['visits_upcoming']['count']);
        $this->assertSame(1, $cards['suitable_unvisited']['count']);
    }

    public function test_a_visit_starts_from_the_agenda_with_the_family_code(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $id = app(FamilyService::class)->save($admin, $center, null, ['code' => 'V001']);
        $this->actingAs($admin);
        Livewire::test(Index::class)->set('newFamily', 'AV001')->call('startVisit')->assertRedirect(route('visits.create', ['locale' => app()->getLocale(), 'center' => $center, 'family' => $id]));
        Livewire::test(Index::class)->set('newFamily', 'NOPE')->call('startVisit')->assertHasErrors('newFamily');
    }
}
