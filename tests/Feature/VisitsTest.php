<?php

namespace Tests\Feature;

use App\Livewire\Visits\Editor;
use App\Livewire\Visits\Index;
use App\Livewire\Visits\PersonSurveyForm;
use App\Livewire\Visits\Show;
use App\Services\Visits\FixedLine;
use App\Services\Visits\VisitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** T13 stage 1: visit records — scheduling, cancelling and completing with the desktop rules, volunteers, links, story. */
class VisitsTest extends TestCase
{
    use RefreshDatabase;

    private function family(int $center, string $code = 'V001'): int
    {
        return (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => $code, 'lives_with_other_family' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function type(string $code): int
    {
        return (int) DB::table('visit_types')->where('code', $code)->value('id');
    }

    private function visitors(int $center): array
    {
        return DB::table('visitors')->where('center_id', $center)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function input(int $family, array $extra = []): array
    {
        return $extra + ['family_id' => $family, 'visit_type_id' => $this->type('me'), 'me_round' => '1', 'state' => 'scheduled', 'scheduled_on' => '2026-11-01'];
    }

    private function errors(callable $call): array
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }
        $this->fail('Expected a validation error.');
    }

    public function test_desktop_state_rules_are_enforced(): void
    {
        $center = $this->seedBase();
        $family = $this->family($center);
        $actor = $this->account('admin', 'administrator', $center);
        $service = app(VisitService::class);

        $this->assertSame(['scheduled_on'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family, ['scheduled_on' => '']))));
        $this->assertSame(['visited_on'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family, ['visited_on' => '2026-11-02']))));
        $this->assertSame(['cancel_reason'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family, ['state' => 'cancelled']))));
        $this->assertSame(['visited_on'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family, ['state' => 'done']))));
        $this->assertSame(['visited_on'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family, ['state' => 'done', 'visited_on' => '2026-10-30']))));
        $this->assertSame(['visited_on'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family, ['state' => 'done', 'visited_on' => now()->addDay()->format('Y-m-d')]))));
        $this->assertSame(['me_round'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family, ['me_round' => '7']))));
        $this->assertDatabaseCount('visits', 0);

        $id = $service->save($actor, $center, null, $this->input($family));
        $this->assertDatabaseHas('visits', ['id' => $id, 'name' => 'M&E - 1', 'me_round' => 1, 'state' => 'scheduled', 'created_by' => $actor->id]);
        $this->assertSame(['me_round'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family))));

        $service->save($actor, $center, $id, $this->input($family, ['state' => 'cancelled', 'cancel_reason' => 'العائلة مسافرة']));
        $service->save($actor, $center, $id, $this->input($family, ['state' => 'done', 'visited_on' => '2026-11-03', 'cancel_reason' => 'العائلة مسافرة']));
        $this->assertDatabaseHas('visits', ['id' => $id, 'state' => 'done', 'visited_on' => '2026-11-03']);

        $story = $service->save($actor, $center, null, $this->input($family, ['visit_type_id' => $this->type('story'), 'me_round' => '', 'name' => '']));
        $this->assertDatabaseHas('visits', ['id' => $story, 'name' => 'Story', 'me_round' => null]);
        $this->assertSame(['visits.created', 'visits.updated', 'visits.updated', 'visits.created'], DB::table('account_audit_events')->where('subject_type', 'visits')->orderBy('id')->pluck('event_type')->all());
    }

    public function test_volunteers_and_links_keep_their_history(): void
    {
        $center = $this->seedBase();
        $family = $this->family($center);
        $actor = $this->account('admin', 'administrator', $center);
        $service = app(VisitService::class);
        [$a, $b, $c] = $this->visitors($center);
        $done = $this->input($family, ['state' => 'done', 'visited_on' => '2026-11-02', 'story' => 'قصة العائلة']);

        $this->assertSame(['visitor_2'], $this->errors(fn () => $service->save($actor, $center, null, $done + ['visitor_1' => $a, 'visitor_2' => $a])));
        $this->assertSame(['link_1'], $this->errors(fn () => $service->save($actor, $center, null, $done + ['link_1' => 'javascript:alert(1)'])));
        $id = $service->save($actor, $center, null, $done + ['visitor_1' => $a, 'visitor_2' => $b, 'other_visitors' => 'أبونا جورج', 'link_1' => 'https://example.org/a']);
        $this->assertSame([1 => $a, 2 => $b], DB::table('visit_visitors')->where('visit_id', $id)->whereNull('deleted_at')->pluck('visitor_id', 'position')->map(fn ($v) => (int) $v)->all());

        // Swap, drop and bring back: the (visit, volunteer) row is reused instead of breaking the unique key.
        $service->save($actor, $center, $id, $done + ['visitor_1' => $b, 'visitor_2' => $a, 'link_2' => 'https://example.org/b']);
        $service->save($actor, $center, $id, $done + ['visitor_1' => $c]);
        $service->save($actor, $center, $id, $done + ['visitor_1' => $a, 'visitor_2' => $c, 'link_1' => 'https://example.org/c']);
        $this->assertSame([1 => $a, 2 => $c], DB::table('visit_visitors')->where('visit_id', $id)->whereNull('deleted_at')->pluck('visitor_id', 'position')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, DB::table('visit_visitors')->where('visit_id', $id)->whereNotNull('deleted_at')->count());
        $this->assertSame(['https://example.org/c'], DB::table('visit_links')->where('visit_id', $id)->whereNull('deleted_at')->pluck('url')->all());
        $this->assertSame(2, DB::table('visit_links')->where('visit_id', $id)->whereNotNull('deleted_at')->count());

        // Saving the same values writes nothing.
        $events = DB::table('account_audit_events')->count();
        $service->save($actor, $center, $id, $service->form($actor, $center, $id));
        $this->assertSame($events, DB::table('account_audit_events')->count());

        // An inactive volunteer stays on the visit that already has them, but cannot be added elsewhere.
        DB::table('visitors')->where('id', $a)->update(['is_active' => false]);
        $service->save($actor, $center, $id, $service->form($actor, $center, $id) + []);
        $this->assertSame(['visitor_1'], $this->errors(fn () => $service->save($actor, $center, null, $this->input($family, ['me_round' => '2', 'visitor_1' => $a]))));
    }

    public function test_permissions_and_center_isolation(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $family = $this->family($center);
        $foreign = $this->family($other, 'X001');
        $admin = $this->account('admin', 'administrator', $center);
        $service = app(VisitService::class);
        $id = $service->save($admin, $center, null, $this->input($family));

        $viewer = $this->account('viewer', 'viewer', $center);
        $this->assertSame('M&E - 1', $service->profile($viewer, $center, $id)['visit']['name']);
        $this->expectsStatus(403, fn () => $service->save($viewer, $center, $id, $this->input($family)));
        $monitoring = $this->account('monitor', 'monitoring', $center);
        $service->save($monitoring, $center, $id, $this->input($family, ['story' => 'من فريق المتابعة']));
        $this->expectsStatus(403, fn () => $service->delete($monitoring, $center, $id));

        $this->expectsStatus(404, fn () => $service->save($admin, $center, null, $this->input($foreign)));
        $outsider = $this->account('outsider', 'administrator', $other);
        $this->expectsStatus(403, fn () => $service->profile($outsider, $center, $id));
        $this->expectsStatus(404, fn () => $service->profile($outsider, $other, $id));
        $this->assertSame(['visitor_1'], $this->errors(fn () => $service->save($admin, $center, $id, $this->input($family, ['visitor_1' => $this->visitors($other)[0] ?? 999999]))));

        $service->delete($admin, $center, $id);
        $this->assertSoftDeleted('visits', ['id' => $id]);
        $this->expectsStatus(404, fn () => $service->profile($admin, $center, $id));
    }

    public function test_screens_list_create_show_and_family_tab(): void
    {
        $center = $this->seedBase();
        $family = $this->family($center, 'T0100');
        $admin = $this->account('admin', 'administrator', $center);
        $this->actingAs($admin);
        [$a] = $this->visitors($center);

        $this->get("/ar/families/{$center}/{$family}?tab=visits")->assertOk()->assertSee("/ar/visits/create/{$center}/{$family}", false);
        Livewire::test(Editor::class, ['center' => $center, 'family' => $family])
            ->assertSet('form.me_round', '0')->assertSet('form.state', 'scheduled')
            ->set('form.state', 'done')->assertSet('form.visited_on', now()->format('Y-m-d'))
            ->set('form.scheduled_on', now()->format('Y-m-d'))->set('form.visitor_1', (string) $a)->set('form.story', 'زيارة أولى')
            ->call('save')->assertHasNoErrors()->assertRedirectContains('/ar/visits/'.$center.'/');
        $id = (int) DB::table('visits')->where('family_id', $family)->value('id');
        $this->assertDatabaseHas('visits', ['id' => $id, 'name' => 'M&E - 0', 'state' => 'done', 'story' => 'زيارة أولى']);
        Livewire::test(Editor::class, ['center' => $center, 'family' => $family])->assertSet('form.me_round', '1');
        Livewire::test(Editor::class, ['center' => $center, 'visit' => $id])->assertSet('form.visitor_1', (string) $a)
            ->set('form.state', 'cancelled')->call('save')->assertHasErrors(['cancel_reason'])->assertSee(__('visits.errors.reason_required'));

        $this->get("/ar/visits/{$center}/{$id}")->assertOk()->assertSee('M&amp;E - 0', false)->assertSee('زيارة أولى')->assertSee('wire:name="attachments.panel"', false);
        $this->get('/ar/visits')->assertOk()->assertSee('T0100');
        $this->get("/ar/families/{$center}/{$family}?tab=visits")->assertSee("/ar/visits/{$center}/{$id}", false);
        Livewire::test(Show::class, ['center' => $center, 'visit' => $id])->call('delete')->assertRedirectContains("/ar/families/{$center}/{$family}");
        $this->assertSoftDeleted('visits', ['id' => $id]);

        $this->actingAs($this->account('viewer', 'viewer', $center));
        $this->get("/ar/visits/create/{$center}/{$family}")->assertForbidden();
        $this->get('/ar/visits')->assertOk();
    }

    private function expectsStatus(int $status, callable $call): void
    {
        try {
            $call();
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());

            return;
        }
        $this->fail("Expected HTTP {$status}.");
    }

    /** A family with a receiver and one member who left, and its done M&E visit. */
    private function visited(int $center): array
    {
        $family = $this->family($center, 'T0200');
        DB::table('families')->where('id', $family)->update(['address' => 'شارع النيل', 'mobile' => '0999111222', 'city_id' => DB::table('cities')->where('code', 'A')->value('id')]);
        $people = [];
        foreach ([['سليم', null], ['غادة', '2026-01-01']] as $i => [$first, $left]) {
            $people[] = $person = (int) DB::table('people')->insertGetId(['center_id' => $center, 'first_name' => $first, 'last_name' => 'التجربة', 'sex' => 'male', 'birth_date' => '1980-01-01', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('family_members')->insert(['center_id' => $center, 'family_id' => $family, 'person_id' => $person, 'is_receiver' => $i === 0, 'left_on' => $left, 'created_at' => now(), 'updated_at' => now()]);
        }
        $visit = app(VisitService::class)->save($this->account('maker', 'administrator', $center), $center, null, $this->input($family, ['state' => 'done', 'visited_on' => '2026-11-02']));

        return [$family, $people[0], $visit];
    }

    public function test_the_fixed_information_stands_in_one_line_with_its_edit_button(): void
    {
        $center = $this->seedBase();
        [$family, $person, $visit] = $this->visited($center);
        $line = ['class="visit-fixed"', 'سليم التجربة', 'AT0200', 'شارع النيل'];
        $edit = "/ar/families/{$center}/{$family}/edit";

        $this->actingAs($this->account('admin', 'administrator', $center));
        foreach (["/ar/visits/{$center}/{$visit}", "/ar/visits/{$center}/{$visit}/edit", "/ar/visits/create/{$center}/{$family}"] as $page) {
            $answer = $this->get($page)->assertOk()->assertSee('0999111222')->assertSee($edit, false);
            foreach ($line as $text) {
                $answer->assertSee($text, false);
            }
            // The member who left is not counted.
            $this->assertMatchesRegularExpression('~'.preg_quote(__('record.members', [], 'ar')).':</span>\s*<bdi>1</bdi>~', $answer->getContent());
        }
        Livewire::test(PersonSurveyForm::class, ['center' => $center, 'visit' => $visit])->assertSee('1980')->assertSee("/people/{$center}/{$person}/edit", false);

        // A reader sees whose visit it is: no phone, no edit button.
        $this->actingAs($this->account('viewer', 'viewer', $center));
        $this->get("/ar/visits/{$center}/{$visit}")->assertOk()->assertSee('سليم التجربة')->assertDontSee('0999111222')->assertDontSee($edit, false);
        Livewire::test(PersonSurveyForm::class, ['center' => $center, 'visit' => $visit])->assertDontSee("/people/{$center}/{$person}/edit", false);

        // Without the right to open families, or once the family is removed, there is no line (and no error).
        $this->assertNull(app(FixedLine::class)->family($this->account('nobody', null), $center, $family));
        DB::table('families')->where('id', $family)->update(['deleted_at' => now()]);
        $this->assertNull(app(FixedLine::class)->family($this->account('second', 'administrator', $center), $center, $family));
    }

    public function test_a_new_visit_starts_from_the_list_in_a_window(): void
    {
        $center = $this->seedBase();
        [$family] = $this->visited($center);
        $page = Livewire::actingAs($this->account('admin', 'administrator', $center))->test(Index::class)->assertDontSee('id="new-visit"', false)
            ->call('openNew')->assertSee('id="new-visit"', false)
            ->set('newFamily', 'ZZZZ')->call('startVisit')->assertHasErrors('newFamily')->assertNoRedirect()->assertSee(__('visits.family_not_found'))
            ->call('close')->assertDontSee('id="new-visit"', false)->call('openNew')->assertSet('newFamily', '')->assertHasNoErrors();
        foreach (['T0200', 'AT0200'] as $code) {
            $page->set('newFamily', $code)->call('startVisit')->assertRedirectContains("/visits/create/{$center}/{$family}");
        }
        Livewire::actingAs($this->account('viewer', 'viewer', $center))->test(Index::class)->assertDontSee('wire:click="openNew"', false)->call('openNew')->assertForbidden();
    }
}
