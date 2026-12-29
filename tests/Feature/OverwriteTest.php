<?php

namespace Tests\Feature;

use App\Livewire\Complaints\Show as ComplaintShow;
use App\Livewire\Families\Editor as FamilyEditor;
use App\Livewire\Forms\FamilyPanel;
use App\Livewire\People\Editor as PersonEditor;
use App\Livewire\Visits\Editor as VisitEditor;
use App\Livewire\Visits\FamilySurveyForm;
use App\Livewire\Visits\PersonSurveyForm;
use App\Models\Account;
use App\Services\Complaints\ComplaintService;
use App\Services\Families\FamilyService;
use App\Services\Forms\Forms;
use App\Support\Edits;
use Database\Seeders\VisitSurveyListsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** R13: two people edit the same record; the second is told and nothing is lost. */
class OverwriteTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $me;

    private Account $other;

    private int $family;

    private int $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->seed(VisitSurveyListsSeeder::class);
        $this->me = $this->account('me', 'administrator', $this->center);
        $this->other = $this->account('other', 'administrator', $this->center);
        $this->actingAs($this->other);
        $this->family = app(FamilyService::class)->save($this->other, $this->center, null, ['code' => 'A0001', 'address' => 'شارع أول', 'notes' => 'قديم',
            'denomination_id' => DB::table('denominations')->value('id'), 'area_id' => $this->row('areas', ['center_id' => $this->center, 'name_ar' => 'حي', 'name_en' => 'Area', 'is_active' => true])]);
        $this->person = $this->row('people', ['center_id' => $this->center, 'first_name' => 'سمير', 'father_name' => 'جورج', 'last_name' => 'حداد', 'sex' => 'male', 'birth_date' => '1970-01-01', 'is_educated' => false]);
        $this->row('family_members', ['center_id' => $this->center, 'family_id' => $this->family, 'person_id' => $this->person, 'is_receiver' => true]);
        $this->actingAs($this->me);
    }

    private function row(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    /** Opens the same screen twice, saves the other person's change, then mine. */
    private function both(callable $open, array $theirs, array $mine): Testable
    {
        $page = $open();
        $this->actingAs($this->other);
        $second = $open();
        foreach ($theirs as $k => $v) {
            $second->set($k, $v);
        }
        $second->call('save')->assertHasNoErrors()->assertSet('clashes', []);
        $this->actingAs($this->me);
        foreach ($mine as $k => $v) {
            $page->set($k, $v);
        }

        return $page->call('save')->assertHasNoErrors();
    }

    public function test_the_merge_keeps_every_single_change_and_reports_only_real_clashes(): void
    {
        $seen = ['a' => 1, 'b' => '', 'list' => [], 'rows' => [['id' => 1, 'v' => 'x'], ['id' => 2, 'v' => 'y'], ['id' => 3, 'v' => 'z']]];
        $now = ['a' => 2, 'b' => null, 'list' => ['q'], 'rows' => [['id' => 1, 'v' => 'x'], ['id' => 2, 'v' => 'theirs'], ['id' => 4, 'v' => 'new']]];
        $mine = ['a' => '1', 'b' => 'typed', 'list' => [], 'rows' => [['id' => '1', 'v' => 'mine'], ['id' => '3', 'v' => 'edited'], ['id' => '', 'v' => 'added']]];
        $r = Edits::merge($seen, $now, $mine);
        $this->assertSame(2, $r['form']['a']);
        $this->assertSame('typed', $r['form']['b']);
        $this->assertSame(['q'], $r['form']['list']);
        $this->assertSame(['mine', 'theirs', 'new', 'edited', 'added'], array_column($r['form']['rows'], 'v'));
        $this->assertSame(['rows.1'], array_keys($r['clashes'])); // I removed row 2 while it was being changed
        $this->assertSame('', $r['form']['rows'][3]['id']);

        $r = Edits::merge(['a' => 'old'], ['a' => 'x'], ['a' => 'y']);
        $this->assertSame(['a' => ['theirs' => 'x', 'mine' => 'y', 'row' => false]], $r['clashes']);
        $this->assertSame([], Edits::merge(['a' => 'old'], ['a' => 'x'], ['a' => 'x'])['clashes']);
    }

    public function test_family_changes_to_different_fields_are_joined_and_the_same_field_asks(): void
    {
        $open = fn () => Livewire::test(FamilyEditor::class, ['center' => $this->center, 'family' => $this->family]);
        $this->both($open, ['form.address' => 'شارع ثان'], ['form.notes' => 'ملاحظتي'])->assertRedirect();
        $this->assertDatabaseHas('families', ['id' => $this->family, 'address' => 'شارع ثان', 'notes' => 'ملاحظتي']);

        $page = $this->both($open, ['form.address' => 'من الآخر'], ['form.address' => 'مني', 'form.floor' => '3'])->assertNoRedirect()
            ->assertSee('Other')->assertSee('من الآخر')->assertSee(__('entry.use_theirs'))->assertSet('form.address', 'مني');
        $this->assertDatabaseHas('families', ['id' => $this->family, 'address' => 'من الآخر', 'floor' => null]);
        $page->call('save')->assertRedirect(); // saving again keeps mine
        $this->assertDatabaseHas('families', ['id' => $this->family, 'address' => 'مني', 'floor' => 3]);

        $this->both($open, ['form.address' => 'من الآخر'], ['form.address' => 'مني ٢', 'form.floor' => '5'])->call('useTheirs', 'address')->assertSet('clashes', [])->call('save')->assertRedirect();
        $this->assertDatabaseHas('families', ['id' => $this->family, 'address' => 'من الآخر', 'floor' => 5]);
    }

    public function test_person_changes_are_joined_and_the_same_field_asks(): void
    {
        $this->row('person_status_history', ['center_id' => $this->center, 'family_id' => $this->family, 'person_id' => $this->person, 'person_status_id' => DB::table('person_statuses')->value('id'), 'recorded_on' => now()->toDateString(), 'is_current' => true]);
        $open = fn () => Livewire::test(PersonEditor::class, ['center' => $this->center, 'person' => $this->person]);
        $this->both($open, ['identity.last_name' => 'خوري', 'status.address_text' => 'هناك'], ['identity.father_name' => 'الياس'])->assertRedirect();
        $this->assertDatabaseHas('people', ['id' => $this->person, 'last_name' => 'خوري', 'father_name' => 'الياس']);
        $this->assertDatabaseHas('person_status_history', ['person_id' => $this->person, 'is_current' => true, 'address_text' => 'هناك']);

        $page = $this->both($open, ['identity.first_name' => 'سامر'], ['identity.first_name' => 'سمعان'])->assertNoRedirect()->assertSee('سامر');
        $this->assertDatabaseHas('people', ['id' => $this->person, 'first_name' => 'سامر']);
        $page->call('save')->assertRedirect();
        $this->assertDatabaseHas('people', ['id' => $this->person, 'first_name' => 'سمعان']);
    }

    public function test_visit_and_both_questionnaires(): void
    {
        $visit = $this->row('visits', ['center_id' => $this->center, 'family_id' => $this->family, 'visit_type_id' => DB::table('visit_types')->where('code', 'me')->value('id'), 'me_round' => 1, 'name' => 'M&E - 1',
            'state' => 'done', 'scheduled_on' => '2026-10-01', 'visited_on' => '2026-10-02']);
        $open = fn () => Livewire::test(VisitEditor::class, ['center' => $this->center, 'visit' => $visit]);
        $this->both($open, ['form.other_visitors' => 'فريق'], ['form.story' => 'قصة'])->assertRedirect();
        $this->assertDatabaseHas('visits', ['id' => $visit, 'other_visitors' => 'فريق', 'story' => 'قصة']);
        $this->both($open, ['form.story' => 'قصته'], ['form.story' => 'قصتي'])->assertNoRedirect()->assertSee('قصته');

        $open = fn () => Livewire::test(FamilySurveyForm::class, ['center' => $this->center, 'visit' => $visit]);
        $this->both($open, ['form.h.rooms_count' => '3'], ['form.h.family_note' => 'ملاحظة'])->assertSet('clashes', []);
        $this->assertDatabaseHas('visit_households', ['visit_id' => $visit, 'rooms_count' => 3, 'family_note' => 'ملاحظة']);
        $page = $this->both($open, ['form.h.rooms_count' => '4'], ['form.h.rooms_count' => '5'])->assertSee(__('survey.fields.rooms_count'))->assertSet('form.h.rooms_count', '5');
        $this->assertDatabaseHas('visit_households', ['visit_id' => $visit, 'rooms_count' => 4]);
        $page->call('save');
        $this->assertDatabaseHas('visit_households', ['visit_id' => $visit, 'rooms_count' => 5]);

        // Both add an asset: both stay.
        $page = $open()->call('addRow', 'assets')->set('form.grids.assets.0.address', 'أرضي');
        $this->actingAs($this->other);
        $open()->call('addRow', 'assets')->set('form.grids.assets.0.address', 'أرضه')->call('save')->assertHasNoErrors();
        $this->actingAs($this->me);
        $page->call('save')->assertHasNoErrors()->assertSet('clashes', []);
        $this->assertEqualsCanonicalizing(['أرضي', 'أرضه'], DB::table('visit_assets')->where('visit_id', $visit)->whereNull('deleted_at')->pluck('address')->all());

        $open = fn () => Livewire::test(PersonSurveyForm::class, ['center' => $this->center, 'visit' => $visit]);
        $this->both($open, ['form.r.operation_name' => 'عملية'], ['form.r.has_disease' => '1'])->assertSet('clashes', []);
        $this->assertDatabaseHas('person_visit_records', ['visit_id' => $visit, 'person_id' => $this->person, 'operation_name' => 'عملية', 'has_disease' => 1]);
        $this->both($open, ['form.r.operation_name' => 'أولى'], ['form.r.operation_name' => 'ثانية'])->assertSee('أولى')->assertSee(__('survey.person.fields.operation_name'));
        $this->assertDatabaseHas('person_visit_records', ['visit_id' => $visit, 'operation_name' => 'أولى']);
    }

    public function test_a_filled_form_and_a_complaint(): void
    {
        $form = app(Forms::class)->save($this->me, $this->center, null, ['name' => 'استمارة', 'kind' => 'other', 'target' => 'family', 'description' => '', 'is_active' => true, 'questions' => array_map(fn ($uid) => ['uid' => $uid, 'id' => null, 'label' => 'سؤال '.$uid,
            'hint' => '', 'type' => 'text', 'options' => '', 'is_required' => false, 'show_if' => '', 'show_if_value' => ''], ['a', 'b'])]);
        [$a, $b] = DB::table('form_questions')->where('form_id', $form)->orderBy('id')->pluck('id')->all();
        Livewire::test(FamilyPanel::class, ['centerId' => $this->center, 'familyId' => $this->family])->set('choose', (string) $form)->call('start')->set("input.answers.$a", 'أ')->call('save')->assertHasNoErrors();
        $id = (int) DB::table('form_submissions')->value('id');
        $open = fn () => Livewire::test(FamilyPanel::class, ['centerId' => $this->center, 'familyId' => $this->family])->call('edit', $id);
        $this->both($open, ["input.answers.$a" => 'جوابه'], ["input.answers.$b" => 'جوابي'])->assertSet('clashes', []);
        $this->assertEqualsCanonicalizing(['جوابه', 'جوابي'], DB::table('form_answers')->where('form_submission_id', $id)->pluck('value')->all());
        $this->both($open, ["input.answers.$a" => 'أول'], ["input.answers.$a" => 'ثان'])->assertSee('أول')->assertSee('سؤال')->assertNotSet('clashes', []);

        $c = app(ComplaintService::class)->create($this->me, $this->center, ['family_id' => $this->family, 'received_on' => '2026-03-10', 'description' => 'نص']);
        $open = fn () => Livewire::test(ComplaintShow::class, ['center' => $this->center, 'complaint' => $c])->call('edit');
        $this->both($open, ['form.outcome' => 'نتيجته'], ['form.description' => 'نصي'])->assertSet('editing', false);
        $this->assertDatabaseHas('complaints', ['id' => $c, 'outcome' => 'نتيجته', 'description' => 'نصي']);
        $this->both($open, ['form.outcome' => 'ثانية'], ['form.outcome' => 'ثالثة'])->assertSet('editing', true)->assertSee('ثانية');
        $this->assertDatabaseHas('complaints', ['id' => $c, 'outcome' => 'ثانية']);
    }
}
