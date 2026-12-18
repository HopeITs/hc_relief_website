<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner rule 2026-12-18: an imported visit left "scheduled" in the past, never cancelled, counts as done. */
class VisitsSettleOldTest extends TestCase
{
    use RefreshDatabase;

    public function test_past_imported_scheduled_visits_become_done_and_nothing_else_changes(): void
    {
        $center = $this->seedBase();
        $family = (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => 'V001', 'lives_with_other_family' => false, 'created_at' => now(), 'updated_at' => now()]);
        $type = (int) DB::table('visit_types')->value('id');
        $make = fn (array $x) => DB::table('visits')->insertGetId($x + ['center_id' => $center, 'family_id' => $family, 'visit_type_id' => $type, 'state' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);
        $old = $make(['legacy_id' => 1, 'scheduled_on' => '2021-05-01']);
        $oldWithDate = $make(['legacy_id' => 2, 'scheduled_on' => '2021-05-01', 'visited_on' => '2021-05-03']);
        $future = $make(['legacy_id' => 3, 'scheduled_on' => now()->addDays(5)->toDateString()]);
        $cancelled = $make(['legacy_id' => 4, 'scheduled_on' => '2021-05-01', 'state' => 'cancelled', 'cancel_reason' => 'x']);
        $webMade = $make(['scheduled_on' => '2021-05-01']);
        $noDate = $make(['legacy_id' => 5]);

        $this->artisan('visits:settle-old', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('scheduled', DB::table('visits')->where('id', $old)->value('state'));

        $this->artisan('visits:settle-old')->assertSuccessful();
        $this->assertSame(['done', '2021-05-01'], [DB::table('visits')->where('id', $old)->value('state'), substr((string) DB::table('visits')->where('id', $old)->value('visited_on'), 0, 10)]);
        $this->assertSame('2021-05-03', substr((string) DB::table('visits')->where('id', $oldWithDate)->value('visited_on'), 0, 10));
        foreach ([$future, $webMade, $noDate] as $id) {
            $this->assertSame('scheduled', DB::table('visits')->where('id', $id)->value('state'));
        }
        $this->assertSame('cancelled', DB::table('visits')->where('id', $cancelled)->value('state'));
    }
}
