<?php

namespace Tests\Feature;

use App\Livewire\Families\Profile;
use App\Livewire\Forms\FamilyPanel;
use App\Livewire\Forms\Index;
use App\Models\Account;
use App\Services\Forms\FamilyForms;
use App\Services\Forms\Forms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Forms the team builds, and their answers in the family file. */
class FormsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $family;

    private int $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $this->family = $this->row('families', ['code' => 'C0001']);
        $this->person = $this->row('people', ['first_name' => 'مريم', 'last_name' => 'حداد']);
        $this->row('family_members', ['family_id' => $this->family, 'person_id' => $this->person, 'is_receiver' => true]);
    }

    private function row(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function question(string $uid, string $label, string $type, array $more = []): array
    {
        return $more + ['uid' => $uid, 'id' => null, 'label' => $label, 'hint' => '', 'type' => $type, 'options' => '', 'is_required' => false, 'show_if' => '', 'show_if_value' => ''];
    }

    private function medical(array $over = []): int
    {
        return app(Forms::class)->save($this->admin, $this->center, null, $over + ['name' => 'استمارة طبية', 'kind' => 'medical', 'target' => 'family', 'description' => '', 'is_active' => true, 'questions' => [
            $this->question('a', 'هل يوجد مرض مزمن؟', 'yes_no', ['is_required' => true]),
            $this->question('b', 'ما الأمراض؟', 'multiple', ['options' => "سكري\nضغط\n\nسكري\nقلب", 'show_if' => 'a', 'show_if_value' => 'yes', 'is_required' => true]),
            $this->question('c', 'كم شخصاً؟', 'number', ['show_if' => 'b', 'show_if_value' => 'ضغط']),
        ]]);
    }

    /** @return list<int> question ids in order */
    private function ids(int $form): array
    {
        return Forms::questions([$form])->keys()->map(fn ($i) => (int) $i)->all();
    }

    private function fill(int $form, array $answers, ?int $id = null, array $more = [], ?Account $by = null): int
    {
        return app(FamilyForms::class)->save($by ?? $this->admin, $this->center, $this->family, $form, $id, $more + ['filled_on' => now()->toDateString(), 'filled_by_name' => 'سامر', 'answers' => $answers]);
    }

    /** @return list<string> the fields refused */
    private function refused(callable $do): array
    {
        try {
            $do();
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }
        $this->fail('Expected a refusal.');
    }

    public function test_a_form_is_built_and_only_the_questions_that_apply_are_kept(): void
    {
        $form = $this->medical();
        [$a, $b, $c] = $this->ids($form);
        $this->assertSame(['سكري', 'ضغط', 'قلب'], Forms::questions([$form])[$b]->options);

        $this->assertSame(['answers.'.$a], $this->refused(fn () => $this->fill($form, [])));
        $this->assertSame(['answers.'.$b], $this->refused(fn () => $this->fill($form, [$a => 'yes'])));
        $this->assertSame(['answers.'.$b], $this->refused(fn () => $this->fill($form, [$a => 'yes', $b => ['غير موجود']])));
        $this->assertSame(['answers.'.$c], $this->refused(fn () => $this->fill($form, [$a => 'yes', $b => ['ضغط'], $c => 'اثنان'])));

        $id = $this->fill($form, [$a => 'yes', $b => ['سكري', 'ضغط'], $c => '2']);
        $this->assertSame([['yes'], ['سكري', 'ضغط'], ['2']], app(FamilyForms::class)->of($this->admin, $this->center, $this->family)[0]->answers->pluck('values')->all());
        // Without the illness the questions behind it are not asked, whatever the browser sends.
        $this->fill($form, [$a => 'no', $b => ['سكري', 'ضغط'], $c => '2'], $id);
        $this->assertSame([['no']], app(FamilyForms::class)->of($this->admin, $this->center, $this->family)[0]->answers->pluck('values')->all());
        // A medical answer is named in the audit trail, never shown.
        $this->assertStringNotContainsString('سكري', DB::table('account_audit_events')->whereIn('event_type', ['forms.filled', 'forms.answers_updated'])->pluck('details')->implode(''));
    }

    public function test_changing_a_form_keeps_earlier_answers(): void
    {
        $form = $this->medical();
        [$a, $b, $c] = $this->ids($form);
        $id = $this->fill($form, [$a => 'yes', $b => ['قلب']]);
        $input = ['name' => 'استمارة طبية', 'kind' => 'medical', 'target' => 'family', 'is_active' => true];

        $this->assertSame(['questions.0.type'], $this->refused(fn () => app(Forms::class)->save($this->admin, $this->center, $form, $input + ['questions' => [$this->question('a', 'هل يوجد مرض مزمن؟', 'text', ['id' => $a])]])));
        $this->assertSame(['target'], $this->refused(fn () => app(Forms::class)->save($this->admin, $this->center, $form, ['target' => 'person'] + $input + ['questions' => [$this->question('a', 'x', 'yes_no', ['id' => $a])]])));
        // The list loses "heart" and the last question goes: what was answered stays readable and can be saved again.
        app(Forms::class)->save($this->admin, $this->center, $form, $input + ['questions' => [$this->question('a', 'مرض مزمن؟', 'yes_no', ['id' => $a]), $this->question('b', 'ما الأمراض؟', 'multiple', ['id' => $b, 'options' => "سكري\nضغط"])]]);
        $this->assertNotNull(DB::table('form_questions')->where('id', $c)->value('deleted_at'));
        $this->fill($form, [$a => 'yes', $b => ['قلب', 'سكري']], $id);
        $this->assertSame(['yes', 'قلب', 'سكري'], app(FamilyForms::class)->of($this->admin, $this->center, $this->family)[0]->answers->pluck('values')->flatten()->all());
        $this->assertSame(['record'], $this->refused(fn () => app(Forms::class)->delete($this->admin, $this->center, $form)));
        app(FamilyForms::class)->delete($this->admin, $this->center, $this->family, $id);
        app(Forms::class)->delete($this->admin, $this->center, $form);
        $this->assertCount(0, app(Forms::class)->list($this->admin, $this->center));
        $this->assertSame(['name'], $this->refused(fn () => $this->medical()), 'the name stays taken');
    }

    public function test_a_question_can_only_wait_for_an_earlier_one(): void
    {
        $this->assertSame(['questions.0.show_if'], $this->refused(fn () => $this->medical(['name' => 'ثانية', 'questions' => [
            $this->question('x', 'أول', 'text', ['show_if' => 'y', 'show_if_value' => 'yes']), $this->question('y', 'ثانٍ', 'yes_no'),
        ]])));
        $this->assertSame(['questions.0.options'], $this->refused(fn () => $this->medical(['name' => 'ثالثة', 'questions' => [$this->question('x', 'أول', 'single', ['options' => 'واحد'])]])));
        $this->assertSame(['questions'], $this->refused(fn () => $this->medical(['name' => 'رابعة', 'questions' => []])));
    }

    public function test_a_form_about_a_person_and_a_linked_distribution(): void
    {
        $form = $this->medical(['name' => 'فردية', 'target' => 'person', 'questions' => [$this->question('a', 'ملاحظة', 'text')]]);
        [$a] = $this->ids($form);
        $stranger = $this->row('people', ['first_name' => 'غريب']);
        $this->assertSame(['person_id'], $this->refused(fn () => $this->fill($form, [$a => 'x'])));
        $this->assertSame(['person_id'], $this->refused(fn () => $this->fill($form, [$a => 'x'], null, ['person_id' => $stranger])));
        $distribution = $this->row('distributions', ['name' => 'توزيع', 'kind' => 'in_kind']);
        $this->assertSame(['distribution_id'], $this->refused(fn () => $this->fill($form, [$a => 'x'], null, ['person_id' => $this->person, 'distribution_id' => $distribution])));
        $list = $this->row('distribution_partners', ['distribution_id' => $distribution, 'title' => 'قائمة']);
        $this->row('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->family, 'members_count' => 1]);
        $this->fill($form, [$a => 'x'], null, ['person_id' => $this->person, 'distribution_id' => $distribution]);
        $row = app(FamilyForms::class)->of($this->admin, $this->center, $this->family)[0];
        $this->assertSame(['مريم حداد', 'توزيع'], [$row->person_name, $row->distribution_name]);
    }

    public function test_who_may_read_fill_and_build(): void
    {
        $form = $this->medical();
        [$a] = $this->ids($form);
        $viewer = $this->account('reader', 'viewer', $this->center);
        $staff = $this->account('church', 'partner_staff', $this->center);
        $other = $this->account('far', 'administrator', $this->secondCenter());
        $this->assertCount(1, app(Forms::class)->list($viewer, $this->center));
        foreach ([fn () => $this->fill($form, [$a => 'no'], null, [], $viewer), fn () => app(Forms::class)->delete($viewer, $this->center, $form), fn () => app(Forms::class)->list($staff, $this->center),
            fn () => app(FamilyForms::class)->of($staff, $this->center, $this->family), fn () => app(Forms::class)->find($other, $this->center, $form)] as $i => $try) {
            try {
                $try();
                $this->fail('allowed: '.$i);
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->actingAs($viewer);
        Livewire::test(Index::class)->assertSee('استمارة طبية')->assertDontSee(__('forms.new'))->call('create')->assertForbidden();
        Livewire::test(FamilyPanel::class, ['centerId' => $this->center, 'familyId' => $this->family])->assertDontSee(__('forms.fill'))->call('start')->assertForbidden();
    }

    public function test_the_screens_build_fill_and_show(): void
    {
        $this->actingAs($this->admin);
        $page = Livewire::test(Index::class)->call('create')->set('form.name', 'استمارة إغاثية')->set('form.questions.0.label', 'السكن')->set('form.questions.0.type', 'single')->set('form.questions.0.options', "ملك\nأجار")
            ->call('addQuestion')->set('form.questions.1.label', 'قيمة الأجار')->set('form.questions.1.type', 'number');
        $page->set('form.questions.1.show_if', $page->get('form.questions.0.uid'))->set('form.questions.1.show_if_value', 'أجار')->call('save')->assertHasNoErrors()->assertSee('استمارة إغاثية');
        $form = (int) DB::table('forms')->value('id');
        [$a, $b] = $this->ids($form);

        Livewire::test(Profile::class, ['center' => $this->center, 'family' => $this->family])->assertSee(__('forms.fill'));
        $panel = Livewire::test(FamilyPanel::class, ['centerId' => $this->center, 'familyId' => $this->family])->set('choose', (string) $form)->call('start')->assertSee('السكن')->assertDontSee('قيمة الأجار')
            ->set('input.answers.'.$a, 'أجار')->assertSee('قيمة الأجار')->set('input.answers.'.$b, '150')->call('save')->assertHasNoErrors()->assertSee('150');
        $panel->call('edit', (int) DB::table('form_submissions')->value('id'))->assertSet('input.answers.'.$b, '150')->set('input.answers.'.$a, 'ملك')->call('save')->assertHasNoErrors()->assertDontSee('150');
        // A copy is a form of its own.
        Livewire::test(Index::class)->call('edit', $form, true)->call('save')->assertHasNoErrors();
        $this->assertSame(2, DB::table('forms')->count());
        $this->assertSame(1, DB::table('form_questions')->whereNotNull('show_if_question_id')->where('form_id', '!=', $form)->whereNotIn('show_if_question_id', [$a, $b])->count());
    }

    public function test_a_form_about_a_person_is_filled_and_read_in_their_file(): void
    {
        $this->actingAs($this->admin);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $person = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'سمير', 'last_name' => 'حداد'] + $now);
        $sister = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'ريم', 'last_name' => 'حداد'] + $now);
        foreach ([$person, $sister] as $id) {
            DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $this->family, 'person_id' => $id, 'is_receiver' => false] + $now);
        }
        $make = fn (string $name, string $target) => $this->medical(['name' => $name, 'target' => $target, 'questions' => [$this->question('a', 'سؤال', 'text')]]);
        [$about, $home] = [$make('عن الفرد', 'person'), $make('عن العائلة', 'family')];
        [$q] = $this->ids($about);
        $open = fn (int $who) => Livewire::test(FamilyPanel::class, ['centerId' => $this->center, 'familyId' => $this->family, 'personId' => $who]);
        $open($person)->assertSee('عن الفرد')->assertDontSee('عن العائلة')->set('choose', (string) $home)->call('start')->assertHasErrors('choose');
        $open($person)->set('choose', (string) $about)->call('start')->set('input.person_id', (string) $sister)->set('input.answers.'.$q, 'جواب')->call('save')->assertHasNoErrors()->assertSee('جواب');
        $this->assertDatabaseHas('form_submissions', ['form_id' => $about, 'person_id' => $person]);
        $id = (int) DB::table('form_submissions')->value('id');
        $open($sister)->assertDontSee('جواب')->call('edit', $id)->assertStatus(404);
        $open($sister)->call('delete', $id)->assertStatus(404);
        Livewire::test(FamilyPanel::class, ['centerId' => $this->center, 'familyId' => $this->family])->assertSee('جواب');
        $this->get(route('people.show', ['locale' => 'ar', 'center' => $this->center, 'person' => $person]))->assertOk()->assertSee('person-forms', false)->assertSee('جواب');
    }
}
