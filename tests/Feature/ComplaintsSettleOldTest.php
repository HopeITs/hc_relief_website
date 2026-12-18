<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner rule 2026-12-18: imported desktop complaints are closed and assigned to the account named like their desktop reporter. */
class ComplaintsSettleOldTest extends TestCase
{
    use RefreshDatabase;

    public function test_imported_complaints_close_and_go_to_their_reporter(): void
    {
        $center = $this->seedBase();
        $liza = $this->account('Liza', 'data_entry', $center);
        $maila = $this->account('Maila', 'data_entry', $center);
        $family = (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => 'C001', 'lives_with_other_family' => false, 'created_at' => now(), 'updated_at' => now()]);
        $make = fn (array $x) => DB::table('complaints')->insertGetId($x + ['center_id' => $center, 'family_id' => $family, 'within_criteria' => 'not_studied', 'status' => 'under_review', 'received_on' => '2023-02-01', 'created_at' => now(), 'updated_at' => now()]);
        $mine = $make(['legacy_id' => 1, 'legacy_reported_by' => 'liza']);
        $stranger = $make(['legacy_id' => 2, 'legacy_reported_by' => 'Nobody']);
        $web = $make(['legacy_id' => null]);
        $mayla = $make(['legacy_id' => 3, 'legacy_reported_by' => 'Mayla', 'status' => 'closed']);

        $this->artisan('complaints:settle-old', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('under_review', DB::table('complaints')->where('id', $mine)->value('status'));

        $this->artisan('complaints:settle-old')->assertSuccessful();
        $row = DB::table('complaints')->where('id', $mine)->first();
        $this->assertSame(['closed', $liza->id, $liza->id], [$row->status, (int) $row->assigned_to, (int) $row->resolved_by]);
        $this->assertSame('2023-02-01', substr((string) $row->resolved_at, 0, 10));
        $this->assertSame(['closed', null], [DB::table('complaints')->where('id', $stranger)->value('status'), DB::table('complaints')->where('id', $stranger)->value('assigned_to')]);
        $this->assertSame('under_review', DB::table('complaints')->where('id', $web)->value('status'));
        $m = DB::table('complaints')->where('id', $mayla)->first();
        $this->assertSame([$maila->id, $maila->id], [(int) $m->assigned_to, (int) $m->resolved_by]);
    }
}
