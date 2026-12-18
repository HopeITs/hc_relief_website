<?php

namespace Tests\Feature;

use App\Livewire\Audit\Index;
use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Services\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AuditScreenTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('auditor', 'administrator', $this->center);
    }

    private function event(string $type, string $outcome = 'succeeded', ?int $center = null, ?int $account = null, ?array $details = null, ?string $at = null): void
    {
        app(AccountAuditTrail::class)->record($account ?? $this->admin->id, $type, $outcome, $center ?? $this->center, 'family', 7, $details);
        if ($at !== null) {
            DB::table('account_audit_events')->orderByDesc('id')->limit(1)->update(['occurred_at' => $at]);
        }
    }

    private function legacy(string $screen, string $date, string $sql = 'DELETE FROM t'): void
    {
        DB::table('legacy_audit_log')->insert(['center_id' => $this->center, 'legacy_id' => random_int(1, 99999), 'occurred_on' => $date, 'legacy_username' => 'old_user', 'screen' => $screen, 'action' => 'delete', 'affected_id' => '55', 'details' => 'x', 'sql_text' => $sql, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function log(): AuditLog
    {
        return app(AuditLog::class);
    }

    public function test_events_are_limited_to_the_center_and_signins_of_its_members(): void
    {
        $other = $this->secondCenter();
        $this->event('families.created');
        $this->event('families.created', center: $other);
        app(AccountAuditTrail::class)->record($this->admin->id, 'login.succeeded', 'succeeded');
        $outsider = $this->account('outsider', 'administrator', $other);
        app(AccountAuditTrail::class)->record($outsider->id, 'login.succeeded', 'succeeded');

        $rows = $this->log()->page($this->admin, $this->center, ['source' => 'events']);
        $this->assertSame(2, $rows->total());
    }

    public function test_filters_by_module_outcome_account_dates_and_text(): void
    {
        $this->event('families.created', at: '2026-01-10 10:00:00');
        $this->event('visits.created', 'denied', at: '2026-02-10 10:00:00');
        $this->event('visits.updated', at: '2026-03-10 10:00:00');
        $f = fn (array $x) => $this->log()->page($this->admin, $this->center, ['source' => 'events'] + $x)->total();

        $this->assertSame(2, $f(['module' => 'visits']));
        $this->assertSame(1, $f(['outcome' => 'denied']));
        $this->assertSame(2, $f(['from' => '2026-02-01']));
        $this->assertSame(1, $f(['from' => '2026-02-01', 'to' => '2026-02-28']));
        $this->assertSame(3, $f(['account' => (string) $this->admin->id]));
        $this->assertSame(1, $f(['q' => 'families']));
        $this->assertSame(3, $f(['q' => '7']));
        $this->assertSame(0, $f(['q' => '100%']));
        $this->assertSame(3, $f(['from' => 'not-a-date', 'outcome' => 'bogus']));
    }

    public function test_requires_audit_view_in_that_center(): void
    {
        $finance = $this->account('fin', 'finance', $this->center);
        $this->actingAs($finance)->get('/ar/admin/audit')->assertForbidden();
        $this->assertFalse($this->log()->canView($finance, $this->center));
        $this->expectException(HttpException::class);
        $this->log()->page($finance, $this->center, []);
    }

    public function test_other_center_cannot_be_read_even_by_an_admin_of_a_different_one(): void
    {
        $other = $this->secondCenter();
        $this->assertFalse($this->log()->canView($this->admin, $other));
        $this->expectException(HttpException::class);
        $this->log()->page($this->admin, $other, []);
    }

    public function test_legacy_archive_is_separate_and_read_only(): void
    {
        $this->event('families.created');
        $this->legacy('Families', '2020-05-01');
        $this->legacy('Visits', '2021-05-01');

        $this->assertSame(2, $this->log()->page($this->admin, $this->center, ['source' => 'legacy'])->total());
        $this->assertSame(1, $this->log()->page($this->admin, $this->center, ['source' => 'legacy', 'module' => 'Visits'])->total());
        $this->assertSame(1, $this->log()->page($this->admin, $this->center, ['source' => 'legacy', 'from' => '2021-01-01'])->total());
        $this->assertSame(1, $this->log()->page($this->admin, $this->center, ['source' => 'events'])->total());
        $this->assertSame(2, DB::table('legacy_audit_log')->count());
    }

    public function test_screen_renders_both_sources_and_shows_change_details(): void
    {
        $this->event('families.updated', details: [['field' => 'phone', 'before' => '1', 'after' => '2'], ['field' => 'national_number', 'hidden' => true]]);
        $this->legacy('Families', '2020-05-01', 'DELETE FROM families WHERE id=55');

        $c = Livewire::actingAs($this->admin)->test(Index::class)->assertSee('families.updated')->assertDontSee('1 → 2');
        $id = (int) DB::table('account_audit_events')->where('event_type', 'families.updated')->value('id');
        $c->call('toggle', $id)->assertSee('phone')->assertSee('1 → 2')->assertSee('national_number');
        $c->set('source', 'legacy')->assertSee('old_user')->assertDontSee('DELETE FROM families');
        $lid = (int) DB::table('legacy_audit_log')->value('id');
        $c->call('toggle', $lid)->assertSee('DELETE FROM families');
    }

    public function test_export_matches_filters_and_is_audited(): void
    {
        $this->event('families.created');
        $this->event('visits.created');
        $csv = $this->actingAs($this->admin)->get('/ar/admin/audit/export?center='.$this->center.'&format=csv&module=visits')->streamedContent();
        $this->assertStringContainsString('visits.created', $csv);
        $this->assertStringNotContainsString('families.created', $csv);
        $this->assertSame(1, DB::table('account_audit_events')->where('event_type', 'exports.audit')->where('outcome', 'succeeded')->count());
    }

    public function test_export_needs_reports_export_and_a_denial_is_recorded(): void
    {
        $viewer = $this->account('viewer', 'administrator', $this->center);
        DB::table('account_center_capabilities')->where('account_id', $viewer->id)->where('capability', 'reports.export')->delete();
        $this->actingAs($viewer)->get('/ar/admin/audit/export?center='.$this->center.'&format=csv')->assertForbidden();
        $this->assertSame(1, DB::table('account_audit_events')->where('event_type', 'exports.audit')->where('outcome', 'denied')->count());
    }

    public function test_legacy_export_leaves_out_the_sql_text(): void
    {
        $this->legacy('Families', '2020-05-01', 'SECRET SQL');
        $csv = $this->actingAs($this->admin)->get('/ar/admin/audit/export?center='.$this->center.'&format=csv&source=legacy')->streamedContent();
        $this->assertStringContainsString('old_user', $csv);
        $this->assertStringNotContainsString('SECRET SQL', $csv);
    }

    public function test_sidebar_link_resolves(): void
    {
        $this->actingAs($this->admin)->get('/ar')->assertSee('/ar/admin/audit', false);
    }

    public function test_the_one_search_box_reads_a_sentence_on_enter_and_leaves_plain_text_alone(): void
    {
        $c = Livewire::actingAs($this->admin)->test(Index::class)->set('q', 'zzz-plain')->call('runSearchBox');
        $c->assertSet('q', 'zzz-plain')->assertSet('outcome', []);

        $c->set('q', 'فشلت login')->call('runSearchBox');
        $c->assertSet('outcome', ['failed'])->assertSet('q', 'login');
    }
}
