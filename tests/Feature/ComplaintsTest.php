<?php

namespace Tests\Feature;

use App\Livewire\Complaints\Editor;
use App\Livewire\Complaints\Index;
use App\Livewire\Complaints\Report;
use App\Livewire\Complaints\Show;
use App\Livewire\Families\Profile;
use App\Models\Account;
use App\Services\Complaints\ComplaintReport;
use App\Services\Complaints\ComplaintService;
use Database\Seeders\EligibilityCriteriaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ComplaintsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00'); // the criteria and the dates below are of 2026
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $this->family = $this->family('K1', 80);
    }

    private function now(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }

    private function family(string $code, int $age): int
    {
        $f = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code] + $this->now());
        $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'رب', 'birth_date' => now()->subYears($age)->subMonth()->toDateString(), 'sex' => 'male'] + $this->now());
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $f, 'person_id' => $p, 'relation_id' => DB::table('relations')->where('name_en', 'Head of family')->value('id'), 'is_receiver' => true] + $this->now());

        return $f;
    }

    private function service(): ComplaintService
    {
        return app(ComplaintService::class);
    }

    private function complaint(array $extra = [], ?Account $by = null): int
    {
        return $this->service()->create($by ?? $this->admin, $this->center, $extra + ['family_id' => $this->family, 'received_on' => '2026-03-10', 'description' => 'لم نستلم المساعدة']);
    }

    private function code(callable $fn): int
    {
        try {
            $fn();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HTTP error.');
    }

    public function test_a_complaint_starts_new_with_the_eligibility_suggestion_and_a_timeline(): void
    {
        $this->seed(EligibilityCriteriaSeeder::class);
        $id = $this->complaint();
        $row = DB::table('complaints')->find($id);
        $this->assertSame('new', $row->status);
        $this->assertSame('yes', $row->within_criteria, 'a head aged 80 matches the 2026 criteria');
        $this->assertSame('sys:created', DB::table('complaint_updates')->where('complaint_id', $id)->value('note'));
        $this->assertTrue(DB::table('account_audit_events')->where('event_type', 'complaints.created')->where('subject_id', $id)->exists());

        $young = $this->family('K2', 30);
        $this->assertSame('no', DB::table('complaints')->find($this->service()->create($this->admin, $this->center, ['family_id' => $young, 'received_on' => '2026-03-10', 'description' => 'س']))->within_criteria);
    }

    public function test_without_criteria_the_suggestion_is_not_studied_and_staff_can_choose(): void
    {
        $this->assertSame('not_studied', DB::table('complaints')->find($this->complaint())->within_criteria);
        $this->assertSame('no', DB::table('complaints')->find($this->complaint(['within_criteria' => 'no']))->within_criteria);
    }

    public function test_validation_and_family_scope(): void
    {
        foreach ([['description' => ''], ['received_on' => now()->addDay()->toDateString()], ['within_criteria' => 'maybe']] as $bad) {
            try {
                $this->complaint($bad);
                $this->fail('Expected validation.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        $other = $this->secondCenter();
        $foreign = (int) DB::table('families')->insertGetId(['center_id' => $other, 'code' => 'F9'] + $this->now());
        $this->assertSame(404, $this->code(fn () => $this->service()->create($this->admin, $this->center, ['family_id' => $foreign, 'received_on' => '2026-01-01', 'description' => 'x'])));
    }

    public function test_status_flow_closing_needs_a_note_and_a_studied_decision_and_reopening_a_reason(): void
    {
        $id = $this->complaint();
        $this->assertSame(422, $this->code(fn () => $this->service()->transition($this->admin, $this->center, $id, 'new', '')));
        $this->service()->transition($this->admin, $this->center, $id, 'under_review', '');
        $this->assertSame('under_review', DB::table('complaints')->find($id)->status);

        $this->expectCloseFails($id, 'قرار', 'within_criteria');
        $this->service()->update($this->admin, $this->center, $id, ['received_on' => '2026-03-10', 'description' => 'لم نستلم', 'within_criteria' => 'yes', 'outcome' => 'استفادت من توزيع آذار']);
        $this->expectCloseFails($id, '  ', 'note');

        $this->service()->transition($this->admin, $this->center, $id, 'closed', 'ضمن المعايير وأُضيفت إلى القائمة');
        $closed = DB::table('complaints')->find($id);
        $this->assertSame('closed', $closed->status);
        $this->assertNotNull($closed->resolved_at);
        $this->assertSame($this->admin->id, (int) $closed->resolved_by);

        $this->assertSame(422, $this->code(fn () => $this->service()->update($this->admin, $this->center, $id, ['received_on' => '2026-03-10', 'description' => 'تعديل'])), 'a closed complaint is read-only');
        $this->assertSame(422, $this->code(fn () => $this->service()->addNote($this->admin, $this->center, $id, 'متابعة')));
        try {
            $this->service()->transition($this->admin, $this->center, $id, 'under_review', '');
            $this->fail('A reopening needs a reason.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('note', $e->errors());
        }
        $this->service()->transition($this->admin, $this->center, $id, 'under_review', 'ظهرت معلومات جديدة');
        $reopened = DB::table('complaints')->find($id);
        $this->assertNull($reopened->resolved_at);
        $this->assertNull($reopened->resolved_by);
        $this->assertSame(4, DB::table('complaint_updates')->where('complaint_id', $id)->whereNotNull('status')->count(), 'created, under review, closed, reopened');
    }

    private function expectCloseFails(int $id, string $note, string $field): void
    {
        if ($field === 'within_criteria') {
            DB::table('complaints')->where('id', $id)->update(['within_criteria' => 'not_studied']);
        }
        try {
            $this->service()->transition($this->admin, $this->center, $id, 'closed', $note);
            $this->fail('Closing should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_assignment_only_to_active_managers_of_the_center_and_timeline_lines(): void
    {
        $id = $this->complaint();
        $worker = $this->account('worker', 'monitoring', $this->center);
        $viewer = $this->account('looker', 'viewer', $this->center);
        $this->service()->assign($this->admin, $this->center, $id, $worker->id);
        $this->assertSame($worker->id, (int) DB::table('complaints')->find($id)->assigned_to);
        $this->assertSame('sys:assigned:Worker', DB::table('complaint_updates')->where('complaint_id', $id)->orderByDesc('id')->value('note'));

        try {
            $this->service()->assign($this->admin, $this->center, $id, $viewer->id);
            $this->fail('A viewer cannot be an assignee.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assigned_to', $e->errors());
        }
        $this->service()->assign($this->admin, $this->center, $id, '');
        $this->assertNull(DB::table('complaints')->find($id)->assigned_to);
        $this->service()->addNote($this->admin, $this->center, $id, 'اتصلنا بالعائلة');
        $this->assertSame(4, $this->service()->updates($this->admin, $this->center, $id)->count());
    }

    public function test_permissions_and_center_isolation(): void
    {
        $id = $this->complaint();
        $viewer = $this->account('v1', 'viewer', $this->center);
        $this->assertSame($id, (int) $this->service()->find($viewer, $this->center, $id)->id);
        $this->assertSame(403, $this->code(fn () => $this->service()->transition($viewer, $this->center, $id, 'under_review', '')));
        $this->assertSame(403, $this->code(fn () => $this->service()->create($viewer, $this->center, ['family_id' => $this->family, 'received_on' => '2026-01-01', 'description' => 'x'])));
        $outsider = $this->account('out', 'administrator', $this->secondCenter());
        $this->assertSame(403, $this->code(fn () => $this->service()->find($outsider, $this->center, $id)));
        $this->assertSame(404, $this->code(fn () => $this->service()->find($this->admin, $this->center, 999999)));
        $this->assertSame(0, DB::table('account_audit_events')->where('event_type', 'complaints.status_changed')->count());
    }

    public function test_the_screens_list_by_status_create_and_show(): void
    {
        $a = $this->complaint(['description' => 'شكوى أولى']);
        $b = $this->complaint(['description' => 'شكوى ثانية']);
        $this->service()->transition($this->admin, $this->center, $b, 'under_review', '');
        $this->actingAs($this->admin)->get('/ar/complaints')->assertOk()->assertSee('الشكاوى');

        $list = Livewire::actingAs($this->admin)->test(Index::class)->assertSee('K1');
        $list->call('showStatus', 'under_review')->assertSet('filters.status', 'under_review');
        $list->call('showStatus', '')->assertSet('filters', []);
        $this->assertSame(['new' => 1, 'under_review' => 1, 'closed' => 0], $list->instance()->render()->getData()['counts']);

        $list->set('startCenter', $this->center)->set('startCode', 'NOPE')->call('start')->assertHasErrors('startCode');
        $list->set('startCode', 'K1')->call('start')->assertRedirect(route('complaints.create', ['locale' => 'ar', 'center' => $this->center, 'family' => $this->family]));

        Livewire::actingAs($this->admin)->test(Editor::class, ['center' => $this->center, 'family' => $this->family])
            ->set('form.description', 'من الشاشة')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertTrue(DB::table('complaints')->where('description', 'من الشاشة')->exists());

        $show = Livewire::actingAs($this->admin)->test(Show::class, ['center' => $this->center, 'complaint' => $a])->assertSee('شكوى أولى')->assertSee('سُجّلت الشكوى');
        $show->call('changeStatus', 'closed')->assertHasErrors(['note', 'within_criteria']);
        $show->call('edit')->set('form.within_criteria', 'no')->call('save')->assertHasNoErrors();
        $show->set('statusNote', 'خارج المعايير')->call('changeStatus', 'closed')->assertHasNoErrors()->assertSee('مغلقة');
        $show->set('statusNote', '')->call('changeStatus', 'under_review')->assertHasErrors('note');
    }

    public function test_a_viewer_reads_but_has_no_action_buttons(): void
    {
        $id = $this->complaint();
        $viewer = $this->account('v2', 'viewer', $this->center);
        Livewire::actingAs($viewer)->test(Show::class, ['center' => $this->center, 'complaint' => $id])->assertSee('لم نستلم المساعدة')->assertDontSee('بدء الدراسة');
        Livewire::actingAs($viewer)->test(Editor::class, ['center' => $this->center, 'family' => $this->family])->assertForbidden();
    }

    public function test_the_report_tables_add_up_to_the_total(): void
    {
        $a = $this->complaint(['within_criteria' => 'yes', 'is_priority' => true]);
        $b = $this->complaint(['received_on' => '2026-04-02', 'within_criteria' => 'no']);
        $this->complaint(['received_on' => '2025-12-30']);
        $this->service()->transition($this->admin, $this->center, $b, 'closed', 'قرار');
        $this->service()->update($this->admin, $this->center, $a, ['received_on' => '2026-03-10', 'description' => 'لم نستلم', 'within_criteria' => 'yes', 'outcome' => 'استفاد', 'is_priority' => true]);
        $this->service()->assign($this->admin, $this->center, $a, $this->admin->id);

        $all = app(ComplaintReport::class)->report($this->admin, $this->center, null);
        $this->assertSame(3, $all['total']);
        $this->assertSame(3, array_sum($all['by_within']));
        $this->assertSame(3, array_sum($all['by_month']));
        $this->assertSame(3, $all['by_assignee']->sum('total'));
        $this->assertSame(1, $all['priority_open']);
        $this->assertSame(1, $all['benefited']);

        $y = app(ComplaintReport::class)->report($this->admin, $this->center, 2026);
        $this->assertSame(2, $y['total']);
        $this->assertSame(['new' => 1, 'under_review' => 0, 'closed' => 1], $y['by_status']);
        Livewire::actingAs($this->admin)->test(Report::class)->assertSee('تقرير الشكاوى')->set('year', '2026')->assertSee('حسب المسؤول');
        $this->assertSame(403, $this->code(fn () => app(ComplaintReport::class)->report($this->account('out2', 'administrator', $this->secondCenter()), $this->center, null)));
    }

    public function test_the_family_file_links_to_complaints(): void
    {
        $id = $this->complaint();
        $this->actingAs($this->admin)->get("/ar/families/{$this->center}/{$this->family}?tab=complaints")->assertOk();
        $html = Livewire::actingAs($this->admin)->test(Profile::class, ['center' => $this->center, 'family' => $this->family])->set('tab', 'complaints')->html();
        $this->assertStringContainsString("/complaints/{$this->center}/{$id}", $html);
        $this->assertStringContainsString("/complaints/create/{$this->center}/{$this->family}", $html);
    }

    public function test_the_follow_up_date_is_set_shown_late_filtered_and_audited(): void
    {
        $this->actingAs($this->admin);
        $this->travelTo('2026-04-01 10:00:00');
        Livewire::test(Editor::class, ['center' => $this->center, 'family' => $this->family])->set('form.received_on', '2026-03-10')->set('form.description', 'شكوى')->set('form.follow_up_on', '2026-03-01')
            ->call('save')->assertHasErrors('follow_up_on')->set('form.follow_up_on', '2026-04-05')->call('save')->assertHasNoErrors();
        $id = (int) DB::table('complaints')->value('id');
        $this->assertDatabaseHas('complaints', ['id' => $id, 'follow_up_on' => '2026-04-05']);
        $none = $this->complaint();
        $this->assertDatabaseHas('complaints', ['id' => $none, 'follow_up_on' => null]);
        $list = fn (string $filter) => Livewire::test(Index::class)->set('filters.follow_up', $filter)->viewData('rows')->pluck('id')->all();
        $this->assertSame([[$id], [], [$none]], [$list('week'), $list('late'), $list('none')]);

        $this->travelTo('2026-04-10 10:00:00');
        $this->assertSame([[], [$id]], [$list('week'), $list('late')]);
        Livewire::test(Index::class)->assertSee(__('complaints.follow_up_late'));
        $page = Livewire::test(Show::class, ['center' => $this->center, 'complaint' => $id])->assertSee(__('complaints.follow_up_late'))
            ->set('followUpOn', '2026-01-01')->call('saveFollowUp')->assertHasErrors('follow_up_on')->set('followUpOn', '2026-04-20')->call('saveFollowUp')->assertHasNoErrors()->assertDontSee(__('complaints.follow_up_late'));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'complaints.follow_up_set', 'subject_id' => $id]);
        $page->set('followUpOn', '')->call('saveFollowUp')->assertHasNoErrors();
        $this->assertDatabaseHas('complaints', ['id' => $id, 'follow_up_on' => null]);

        DB::table('complaints')->where('id', $id)->update(['status' => 'closed', 'follow_up_on' => '2026-04-02']);
        $this->assertSame([], $list('late'));
        $page->set('followUpOn', '2026-05-01')->call('saveFollowUp')->assertStatus(422);
        $this->actingAs($this->account('nobody2', null));
        $this->assertSame(403, $this->code(fn () => $this->service()->followUp(auth()->user(), $this->center, $none, '2026-05-01')));
    }

    public function test_a_new_complaint_starts_from_a_window(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(Index::class)->assertDontSee('startCode', false)->call('openNew')->assertSee('startCode', false)->set('startCode', 'ZZZ')->call('start')->assertHasErrors('startCode')->assertSee('startCode', false)
            ->set('startCode', 'K1')->call('start')->assertRedirect(route('complaints.create', ['locale' => app()->getLocale(), 'center' => $this->center, 'family' => $this->family]));
    }
}
