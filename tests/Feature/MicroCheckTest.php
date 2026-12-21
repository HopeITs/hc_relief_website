<?php

namespace Tests\Feature;

use App\Livewire\Search\MicroCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The reverse national number check: a simulated Micro database (in-memory SQLite, same table and column names). */
class MicroCheckTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        config(['database.connections.micro' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'micro.database' => 'm']);
        DB::purge('micro');
        $db = DB::connection('micro');
        $db->statement("ATTACH DATABASE ':memory:' AS m");
        foreach ([
            'cities (id INTEGER PRIMARY KEY, code TEXT, name_ar TEXT, name_en TEXT)',
            'people (id INTEGER PRIMARY KEY, city_id INTEGER, first_name TEXT, father_name TEXT, last_name TEXT, national_number TEXT, deleted_at TEXT)',
            'families (id INTEGER PRIMARY KEY, family_number TEXT, deleted_at TEXT)',
            'family_members (id INTEGER PRIMARY KEY, family_id INTEGER, person_id INTEGER, relation_id INTEGER, provider_person_id INTEGER, deleted_at TEXT)',
            'relations (id INTEGER PRIMARY KEY, name_ar TEXT, name_en TEXT)',
            'projects (id INTEGER PRIMARY KEY, city_id INTEGER, project_number INTEGER, application_stage TEXT, request_date TEXT, deleted_at TEXT)',
            'project_applicants (id INTEGER PRIMARY KEY, project_id INTEGER, person_id INTEGER, deleted_at TEXT)',
            'project_states (id INTEGER PRIMARY KEY, name_ar TEXT, name_en TEXT)',
            'project_state_history (id INTEGER PRIMARY KEY, project_id INTEGER, project_state_id INTEGER, is_current INTEGER, deleted_at TEXT)',
        ] as $table) {
            $db->statement('CREATE TABLE m.'.$table);
        }
        $db->table('m.cities')->insert(['id' => 1, 'code' => 'dam', 'name_ar' => 'دمشق', 'name_en' => 'Damascus']);
        $db->table('m.people')->insert([
            ['id' => 1, 'city_id' => 1, 'first_name' => 'صاحب', 'father_name' => 'تجريبي', 'last_name' => 'مشروع', 'national_number' => '4012345678'],
            ['id' => 2, 'city_id' => 1, 'first_name' => 'ابن', 'father_name' => 'تجريبي', 'last_name' => 'مشروع', 'national_number' => '05011112222'],
        ]);
        $db->table('m.families')->insert(['id' => 1, 'family_number' => 'F-77']);
        $db->table('m.family_members')->insert(['family_id' => 1, 'person_id' => 2, 'provider_person_id' => 1]);
        $db->table('m.projects')->insert(['id' => 9, 'city_id' => 1, 'project_number' => 42, 'application_stage' => 'accepted']);
        $db->table('m.project_applicants')->insert(['project_id' => 9, 'person_id' => 1]);
        $db->table('m.project_states')->insert(['id' => 1, 'name_ar' => 'منتج', 'name_en' => 'Productive']);
        $db->table('m.project_state_history')->insert(['project_id' => 9, 'project_state_id' => 1, 'is_current' => 1]);
        $this->actingAs($this->account('checker', 'administrator', $this->center));
    }

    public function test_project_owner_and_family_member_are_found(): void
    {
        $this->get('/ar/micro-check')->assertOk()->assertSeeLivewire(MicroCheck::class);
        Livewire::test(MicroCheck::class)->set('number', '04012345678')->call('check')->assertHasNoErrors()
            ->assertSee('صاحب تجريبي مشروع')->assertSee(__('national.project_owner'))->assertSee('DAM-42')->assertSee('منتج');
        Livewire::test(MicroCheck::class)->set('number', '0501-111-2222')->call('check')
            ->assertSee(__('national.member_of_beneficiary'))->assertSee('F-77')->assertSee('DAM-42');
        // Logged without the number.
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'micro.checked')->count());
    }

    public function test_unknown_invalid_off_and_unreachable(): void
    {
        Livewire::test(MicroCheck::class)->set('number', '12')->call('check')->assertHasErrors('number')
            ->set('number', '99999999991')->call('check')->assertSee(__('national.none_title'));
        DB::connection('micro')->statement('DROP TABLE m.people');
        Livewire::test(MicroCheck::class)->set('number', '99999999991')->call('check')->assertSee(__('national.unavailable'));
        config(['micro.database' => null]);
        Livewire::test(MicroCheck::class)->set('number', '99999999991')->call('check')->assertSee(__('national.off'));
    }

    public function test_an_account_without_contact_access_is_refused(): void
    {
        $this->actingAs($this->account('nobody', null));
        Livewire::test(MicroCheck::class)->assertForbidden();
    }
}
