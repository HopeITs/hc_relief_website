<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\Forms\FamilyForms;
use App\Services\Forms\Forms;
use App\Services\SiteSave\SiteTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** What the team entered on the site survives a new load of the desktop data, whose rows come with other inner numbers. */
class SiteSaveTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $this->folder = storage_path('framework/testing/save-'.uniqid());
        $this->desktop();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function add(string $table, array $row, bool $byStaff = true): int
    {
        return (int) DB::table($table)->insertGetId($row + (Schema::hasColumn($table, 'center_id') ? ['center_id' => $this->center] : []) + ['created_at' => now()->subDay(), 'updated_at' => now()->subDay()]
            + ($byStaff && Schema::hasColumn($table, 'created_by') ? ['created_by' => $this->admin->id, 'updated_by' => $this->admin->id] : []));
    }

    /** The desktop rows, as every load gives them: the same desktop numbers, other ids. */
    private function desktop(): void
    {
        $program = (int) DB::table('programs')->orderBy('id')->value('id');
        $partner = $this->add('partners', ['legacy_id' => 1, 'name_ar' => 'جهة قديمة', 'is_active' => true], false);
        $link = $this->add('partner_programs', ['legacy_id' => 1, 'partner_id' => $partner, 'program_id' => $program, 'is_active' => true], false);
        $scale = $this->add('payout_scales', ['legacy_id' => 1, 'name' => 'سلم', 'is_default' => true], false);
        foreach ([1 => 'A0001', 2 => 'A0002', 3 => 'A0003'] as $legacy => $code) {
            $family = $this->add('families', ['legacy_id' => $legacy, 'code' => $code], false);
            $person = $this->add('people', ['legacy_id' => $legacy, 'first_name' => 'رب'.$legacy, 'last_name' => 'عائلة', 'national_number' => '0101000000'.$legacy], false);
            $this->add('family_members', ['legacy_id' => $legacy, 'family_id' => $family, 'person_id' => $person, 'is_receiver' => true], false);
        }
        $this->add('complaints', ['legacy_id' => 9, 'family_id' => $this->family(1), 'received_on' => '2026-09-01', 'description' => 'شكوى قديمة'], false);
        $distribution = $this->add('distributions', ['legacy_id' => 5, 'name' => 'قديمة', 'kind' => 'cash', 'program_id' => $program, 'payout_scale_id' => $scale, 'distributed_on' => '2026-10-01'], false);
        $list = $this->add('distribution_partners', ['legacy_id' => 7, 'distribution_id' => $distribution, 'partner_program_id' => $link], false);
        foreach ([1, 2] as $legacy) {
            $this->add('payout_list_items', ['legacy_id' => 100 + $legacy, 'distribution_partner_id' => $list, 'family_id' => $this->family($legacy), 'members_count' => 1, 'amount' => 500], false);
        }
    }

    private function family(int $legacy): int
    {
        return (int) DB::table('families')->where('legacy_id', $legacy)->value('id');
    }

    /** What the team does on the site. */
    private function work(): void
    {
        $this->artisan('forms:standard', ['--by' => 'boss', '--center' => $this->center])->assertSuccessful();
        $q = fn (string $uid, string $type, array $over = []) => $over + ['uid' => $uid, 'id' => null, 'label' => 'سؤال '.$uid, 'hint' => '', 'type' => $type, 'options' => '', 'is_required' => false, 'show_if' => '', 'show_if_value' => ''];
        $form = app(Forms::class)->save($this->admin, $this->center, null, ['name' => 'استمارة الفريق', 'kind' => 'other', 'target' => 'person', 'is_active' => true,
            'questions' => [$q('a', 'yes_no'), $q('b', 'multiple', ['options' => "أول\nثان\nثالث", 'show_if' => 'a', 'show_if_value' => 'yes']), $q('c', 'text')]]);
        $ids = DB::table('form_questions')->where('form_id', $form)->orderBy('sort_order')->pluck('id')->all();
        $person = (int) DB::table('people')->where('legacy_id', 1)->value('id');
        app(FamilyForms::class)->save($this->admin, $this->center, $this->family(1), $form, null, ['filled_on' => '2026-12-01', 'person_id' => $person, 'answers' => [$ids[0] => 'yes', $ids[1] => ['أول', 'ثالث'], $ids[2] => 'نص']]);
        // A ready form the team changed.
        DB::table('forms')->where('form_key', 'coupon')->update(['description' => 'وصف الفريق', 'updated_at' => now()->addMinute()]);

        $city = (int) DB::table('cities')->where('code', 'H')->value('id');
        $scale = $this->add('payout_scales', ['name' => 'سلم', 'is_default' => false]);
        $this->add('payout_scale_steps', ['payout_scale_id' => $scale, 'members_count' => 1, 'amount' => 750]);
        $budget = $this->add('budgets', ['name' => 'ميزانية الفريق', 'amount' => 9000, 'currency' => 'USD', 'kind' => 'cash', 'city_id' => $city, 'payout_scale_id' => $scale, 'starts_on' => '2026-01-01', 'funder_name' => 'ممول']);
        $area = (int) DB::table('areas')->insertGetId(['center_id' => $this->center, 'name_ar' => 'منطقة تجربة', 'created_at' => now(), 'updated_at' => now()]);
        $old = (int) DB::table('distributions')->where('legacy_id', 5)->value('id');
        $new = $this->add('distributions', ['name' => 'توزيعة الفريق', 'kind' => 'cash', 'distributed_on' => '2026-12-01', 'budget_id' => $budget, 'payout_scale_id' => $scale, 'city_id' => $city, 'audience' => 'criteria',
            'audience_criteria' => json_encode(['criterion_id' => null, 'areas' => [$area], 'exclude' => [$old], 'split' => 'single'])]);
        $list = $this->add('distribution_partners', ['distribution_id' => $new, 'title' => 'القائمة', 'list_approved' => true, 'list_approved_at' => now(), 'list_approved_by' => $this->admin->id]);
        $this->add('distribution_slots', ['distribution_partner_id' => $list, 'slot_date' => '2026-12-05', 'start_time' => '09:00', 'location' => 'القاعة']);
        foreach ([2, 3] as $legacy) {
            $this->add('distribution_targets', ['distribution_id' => $new, 'distribution_partner_id' => $list, 'family_id' => $this->family($legacy), 'source' => 'criteria']);
        }
        $this->add('distribution_marks', ['distribution_id' => $new, 'distribution_partner_id' => $list, 'family_id' => $this->family(3), 'mark' => 'reviewed', 'seen_as' => '75000|1']);
        $this->add('distribution_marks', ['distribution_id' => $new, 'distribution_partner_id' => $list, 'family_id' => $this->family(1), 'mark' => 'skipped']);
        Storage::disk('local')->put('signatures/1/one.png', 'توقيع');
        $this->add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->family(2), 'members_count' => 1, 'amount' => 750, 'is_received' => true, 'received_at' => '2026-12-05 10:00:00', 'received_by' => $this->admin->id,
            'receipt_method' => 'signature', 'signature_path' => 'signatures/1/one.png', 'proxy_name' => 'وكيل', 'proxy_outside' => true]);
        $this->add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->family(3), 'members_count' => 1, 'amount' => 750]);
        Storage::disk('local')->put('attachments/1/list.pdf', 'ورقة');
        $this->add('attachments', ['distribution_id' => $new, 'distribution_partner_id' => $list, 'file_path' => 'attachments/1/list.pdf', 'original_name' => 'قائمة.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 8]);

        // On desktop rows: a receipt, and a printed card.
        DB::table('payout_list_items')->where('legacy_id', 101)->update(['is_received' => true, 'received_at' => '2026-12-06 10:00:00', 'received_by' => $this->admin->id, 'receipt_method' => 'manual', 'updated_by' => $this->admin->id, 'updated_at' => now()]);
        DB::table('families')->where('legacy_id', 1)->update(['qr_token' => 'printed-card']);
        DB::table('complaints')->where('legacy_id', 9)->update(['follow_up_on' => '2027-01-10']);

        $this->add('calendar_reminders', ['account_id' => $this->admin->id, 'title' => 'اجتماع الفريق', 'remind_on' => '2026-12-20', 'start_time' => '10:00', 'repeats' => 'weekly', 'audience' => 'team']);
        $this->add('calendar_reminders', ['account_id' => $this->admin->id, 'title' => 'محذوف', 'remind_on' => '2026-12-20', 'deleted_at' => now()]);
        // A kept month: someone of the desktop data, and someone the reload will not have.
        $month = $this->add('report_months', ['month' => '2026-11', 'version' => 1, 'as_of' => '2026-11-30', 'reason' => 'أصل'], false);
        $person = (int) DB::table('people')->whereNotNull('legacy_id')->orderBy('id')->value('id');
        $lost = $this->add('people', ['first_name' => 'غير موجود']);
        foreach ([[$person, 40], [$lost, 9]] as [$who, $age]) {
            DB::table('report_month_people')->insert(['report_month_id' => $month, 'center_id' => $this->center, 'person_id' => $who, 'family_id' => $this->family(1), 'age' => $age, 'sex' => 'male']);
        }
        $limited = $this->account('hama', 'data_entry', $this->center);
        foreach ([['city_id' => $city], ['program_id' => (int) DB::table('programs')->orderBy('id')->value('id')]] as $limit) {
            DB::table('account_data_scopes')->insert($limit + ['account_id' => $limited->id, 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Everything goes, and the desktop rows come again. */
    private function reload(bool $files = true): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['form_answers', 'complaints', 'family_members', 'people', 'families', ...array_reverse(array_diff(array_keys(SiteTables::TABLES), ['cities', 'programs', 'partner_groups', 'item_categories', 'attachment_categories']))] as $table) {
            DB::table($table)->delete();
        }
        Schema::enableForeignKeyConstraints();
        if ($files) {
            Storage::disk('local')->deleteDirectory('signatures');
            Storage::disk('local')->deleteDirectory('attachments');
        }
        $this->desktop();
    }

    /** What people see, without inner numbers. */
    private function seen(): array
    {
        $rows = fn ($query) => $query->get()->map(fn ($r) => (array) $r)->sort()->values()->all();

        return [
            'answers' => $rows(DB::table('form_answers as a')->join('form_questions as q', 'q.id', '=', 'a.form_question_id')->join('form_submissions as s', 's.id', '=', 'a.form_submission_id')->join('forms as f', 'f.id', '=', 's.form_id')
                ->join('families as fa', 'fa.id', '=', 's.family_id')->leftJoin('people as p', 'p.id', '=', 's.person_id')->select('f.name', 'q.label', 'a.value', 'fa.code', 'p.first_name', 's.filled_on')),
            'questions' => $rows(DB::table('form_questions as q')->join('forms as f', 'f.id', '=', 'q.form_id')->leftJoin('form_questions as l', 'l.id', '=', 'q.show_if_question_id')
                ->select('f.name', 'f.description', 'q.label', 'q.options', 'q.sort_order', 'l.label as lead', 'q.show_if_value')),
            'lists' => $rows(DB::table('payout_list_items as i')->join('distribution_partners as dp', 'dp.id', '=', 'i.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('families as fa', 'fa.id', '=', 'i.family_id')
                ->leftJoin('accounts as u', 'u.id', '=', 'i.received_by')->select('d.name', 'dp.title', 'dp.list_approved', 'dp.list_approved_at', 'fa.code', 'i.amount', 'i.is_received', 'i.received_at', 'i.receipt_method', 'i.signature_path', 'i.proxy_name', 'u.username')),
            'budgets' => $rows(DB::table('distributions as d')->leftJoin('budgets as b', 'b.id', '=', 'd.budget_id')->leftJoin('cities as c', 'c.id', '=', 'b.city_id')->leftJoin('payout_scales as s', 's.id', '=', 'd.payout_scale_id')
                ->leftJoin('payout_scale_steps as st', 'st.payout_scale_id', '=', 's.id')->select('d.name', 'b.name as budget', 'b.amount', 'b.currency', 'c.code', 's.legacy_id', 'st.amount as step')),
            'slots' => $rows(DB::table('distribution_slots as s')->join('distribution_partners as dp', 'dp.id', '=', 's.distribution_partner_id')->select('dp.title', 's.slot_date', 's.start_time', 's.location')),
            'targets' => $rows(DB::table('distribution_targets as t')->join('families as fa', 'fa.id', '=', 't.family_id')->join('distribution_partners as dp', 'dp.id', '=', 't.distribution_partner_id')->select('fa.code', 'dp.title', 't.source')),
            'marks' => $rows(DB::table('distribution_marks as k')->join('families as fa', 'fa.id', '=', 'k.family_id')->join('distribution_partners as dp', 'dp.id', '=', 'k.distribution_partner_id')->select('fa.code', 'dp.title', 'k.mark', 'k.seen_as')),
            'files' => $rows(DB::table('attachments as a')->join('distribution_partners as dp', 'dp.id', '=', 'a.distribution_partner_id')->select('a.original_name', 'a.file_path', 'dp.title')),
            'limits' => $rows(DB::table('account_data_scopes as s')->join('accounts as u', 'u.id', '=', 's.account_id')->leftJoin('cities as c', 'c.id', '=', 's.city_id')->leftJoin('programs as p', 'p.id', '=', 's.program_id')->select('u.username', 'c.code', 'p.name_ar')),
            'reminders' => $rows(DB::table('calendar_reminders as r')->join('accounts as u', 'u.id', '=', 'r.account_id')->select('u.username', 'r.title', 'r.remind_on', 'r.start_time', 'r.repeats', 'r.audience', 'r.deleted_at')),
            'months' => $rows(DB::table('report_month_people as rp')->join('report_months as rm', 'rm.id', '=', 'rp.report_month_id')->join('families as fa', 'fa.id', '=', 'rp.family_id')
                ->leftJoin('people as p', fn ($j) => $j->on('p.id', '=', 'rp.person_id')->whereNotNull('p.legacy_id'))->select('rm.month', 'rm.version', 'rm.as_of', 'rm.reason', 'fa.code', 'p.legacy_id', 'rp.age', 'rp.sex')),
            'follow-ups' => $rows(DB::table('complaints')->select('legacy_id', 'follow_up_on')),
            'cards' => $rows(DB::table('families')->select('code', 'qr_token')),
        ];
    }

    private function restore(array $options = [])
    {
        return $this->artisan('site:restore', ['folder' => $this->folder, '--by' => 'boss'] + $options);
    }

    public function test_everything_entered_on_the_site_comes_back_after_a_reload(): void
    {
        $this->work();
        $before = $this->seen();
        $this->assertCount(4, $before['lists']);
        $this->artisan('site:save', ['folder' => $this->folder])->assertSuccessful();
        // Restoring where the rows still are would double them.
        $this->restore()->assertFailed();

        $this->reload();
        $this->artisan('forms:standard', ['--by' => 'boss', '--center' => $this->center])->assertSuccessful();
        $this->assertNotEquals($before, $this->seen());
        // Kept by itself before the restore, from data that is not complete yet: the saved month takes its place.
        DB::table('report_months')->insert(['center_id' => $this->center, 'month' => '2026-11', 'version' => 1, 'as_of' => '2026-11-30', 'created_at' => now(), 'updated_at' => now()]);

        $this->restore(['--dry-run' => true])->assertSuccessful();
        $this->assertSame([0, 0, 0], [DB::table('budgets')->count(), DB::table('restored_site_rows')->count(), DB::table('form_submissions')->count()]);
        Storage::disk('local')->assertMissing('signatures/1/one.png');

        $this->restore()->expectsOutputToContain('Saved and checked: everything')->assertSuccessful();
        $this->assertEquals($before, $this->seen());
        $this->assertSame('توقيع', Storage::disk('local')->get('signatures/1/one.png'));
        Storage::disk('local')->assertExists('attachments/1/list.pdf');
        $criteria = json_decode((string) DB::table('distributions')->where('name', 'توزيعة الفريق')->value('audience_criteria'), true);
        $this->assertSame([(int) DB::table('distributions')->where('legacy_id', 5)->value('id')], $criteria['exclude']);
        $this->assertSame([(int) DB::table('areas')->where('name_ar', 'منطقة تجربة')->value('id')], $criteria['areas']);

        // Again: nothing twice, and what the team changed after the restore stays.
        DB::table('budgets')->where('name', 'ميزانية الفريق')->update(['amount' => 12000]);
        $rows = fn () => array_map(fn ($t) => DB::table($t)->count(), array_keys(SiteTables::TABLES));
        $counts = $rows();
        $this->restore()->assertSuccessful();
        $this->assertSame($counts, $rows());
        $this->assertSame('12000.00', (string) DB::table('budgets')->where('name', 'ميزانية الفريق')->value('amount'));
    }

    public function test_a_receipt_of_the_new_data_is_kept_and_other_desktop_values_are_replaced_only_where_the_site_changed_the_row(): void
    {
        $this->work();
        DB::table('payout_list_items')->where('legacy_id', 102)->update(['members_count' => 4, 'updated_by' => $this->admin->id]);
        $this->artisan('site:save', ['folder' => $this->folder])->assertSuccessful();
        $this->reload();
        DB::table('payout_list_items')->where('legacy_id', 102)->update(['is_received' => true, 'receipt_method' => 'legacy']);
        DB::table('distributions')->where('legacy_id', 5)->update(['notes' => 'من المكتبي']);
        $this->restore()->assertSuccessful();

        $row = DB::table('payout_list_items')->where('legacy_id', 102)->first();
        $this->assertSame([4, 1, 'legacy'], [(int) $row->members_count, (int) $row->is_received, $row->receipt_method]);
        $this->assertSame('من المكتبي', DB::table('distributions')->where('legacy_id', 5)->value('notes'));
        $this->assertStringContainsString('"desktop 102",members_count,1,4', (string) file_get_contents($this->folder.'/replaced.csv'));
    }

    public function test_a_row_without_its_family_stops_the_restore_and_a_reused_code_is_not_taken_for_the_family(): void
    {
        $this->work();
        $family = $this->add('families', ['code' => 'A0004']);
        $person = $this->add('people', ['first_name' => 'جديد', 'last_name' => 'موقع', 'national_number' => '09090000001']);
        $this->add('family_members', ['family_id' => $family, 'person_id' => $person, 'is_receiver' => true]);
        $list = (int) DB::table('distribution_partners')->where('title', 'القائمة')->value('id');
        $this->add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $family, 'members_count' => 1, 'amount' => 750]);
        $this->artisan('site:save', ['folder' => $this->folder])->expectsOutputToContain('NOT in this save: families, 1 entered')->assertSuccessful();

        $this->reload();
        // The desktop gave the number to another family meanwhile.
        $other = $this->add('families', ['legacy_id' => 4, 'code' => 'A0004'], false);
        $this->restore()->expectsOutputToContain('its families A0004 cannot be found here')->assertFailed();
        $this->assertSame(0, DB::table('budgets')->count());
        Storage::disk('local')->assertMissing('signatures/1/one.png');

        $this->restore(['--skip-problems' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('payout_list_items')->where('family_id', $other)->count());
        $this->assertSame(4, DB::table('payout_list_items')->count());

        // Entered again under another code: found by the national number, and only its row is added.
        $family = $this->add('families', ['code' => 'A0005']);
        $person = $this->add('people', ['first_name' => 'جديد', 'last_name' => 'موقع', 'national_number' => '9090000001']);
        $this->add('family_members', ['family_id' => $family, 'person_id' => $person, 'is_receiver' => true]);
        $this->restore()->assertSuccessful();
        $this->assertSame([5, 1], [DB::table('payout_list_items')->count(), DB::table('payout_list_items')->where('family_id', $family)->count()]);
    }

    public function test_the_same_distribution_name_on_the_desktop_and_a_damaged_save_are_refused(): void
    {
        $this->work();
        $this->artisan('site:save', ['folder' => $this->folder])->assertSuccessful();
        $this->artisan('site:save', ['folder' => $this->folder])->assertFailed();
        $this->artisan('site:save', ['folder' => public_path('save')])->assertFailed();
        $this->reload();
        $this->add('distributions', ['legacy_id' => 6, 'name' => 'توزيعة الفريق', 'kind' => 'cash'], false);
        $this->restore()->expectsOutputToContain('was made on the site and also on the desktop')->assertFailed();

        File::append($this->folder.'/budgets.json', ' ');
        $this->restore()->expectsOutputToContain('budgets.json is missing or was altered')->assertFailed();
    }
}
