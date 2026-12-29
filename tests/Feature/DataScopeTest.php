<?php

namespace Tests\Feature;

use App\Livewire\Accounts\Index as Accounts;
use App\Livewire\Families\Index as Families;
use App\Livewire\Families\Profile as FamilyFile;
use App\Livewire\Search\Palette;
use App\Livewire\Visits\FromVisit;
use App\Livewire\Visits\Index as Visits;
use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\AccountAccess;
use App\Services\Budgets\Budgets;
use App\Services\Entry\DesktopRules;
use App\Services\Families\FamilyService;
use App\Services\Payouts\PayoutLists;
use App\Services\Reports\Operations\OperationsReports;
use App\Services\Reports\Statistics\StatisticsReports;
use App\Support\DataScope;
use App\Support\TableTools\ExportSnapshot;
use App\Support\TableTools\TableRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * R08: an account limited to governorates and/or funders. Three equal sets of records are made: "in" (Hama, MCC), "city" (Aleppo, MCC)
 * and "funder" (Hama, CP). Every page, list, search, report, export and direct address is then opened by limited accounts, and the
 * names and codes of the sets outside their limit must not be found anywhere.
 */
class DataScopeTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = ['in' => ['ZINSIDE', 'XIN01'], 'city' => ['ZCITYOUT', 'XCT01'], 'funder' => ['ZPROGOUT', 'XPR01']];

    private int $center;

    /** @var array<string, array<string, int>> set => record => id */
    private array $ids = [];

    /** @var array<string, int> */
    private array $city;

    /** @var array<string, int> */
    private array $program;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->center = $this->seedBase();
        $this->city = DB::table('cities')->pluck('id', 'code')->map(fn ($i) => (int) $i)->all();
        $this->program = DB::table('programs')->pluck('id', 'code')->map(fn ($i) => (int) $i)->all();
        foreach (['in' => ['H', 'MCC'], 'city' => ['A', 'MCC'], 'funder' => ['H', 'CP']] as $set => [$city, $program]) {
            $this->ids[$set] = $this->records($set, $this->city[$city], $this->program[$program]);
        }
        // The permitted family once received from the other funder, and the other funder's family once received from this one.
        $this->row('payout_list_items', ['distribution_partner_id' => $this->ids['funder']['list'], 'family_id' => $this->ids['in']['family'], 'members_count' => 1, 'amount' => 7, 'is_received' => true, 'received_at' => now()]);
        $this->row('payout_list_items', ['distribution_partner_id' => $this->ids['in']['list'], 'family_id' => $this->ids['funder']['family'], 'members_count' => 1, 'amount' => 9, 'is_received' => true, 'received_at' => now()]);
    }

    private function row(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, int> */
    private function records(string $set, int $city, int $program): array
    {
        [$name, $code] = self::NAMES[$set];
        $today = now()->toDateString();
        $id = ['family' => $this->row('families', ['code' => $code, 'city_id' => $city, 'address' => $name, 'mobile' => '0944000000', 'latitude' => 35.1, 'longitude' => 36.7])];
        // Partners are a directory of names that a governorate does not limit, so this one carries no mark.
        $shared = $set === 'city' ? 'SHARED' : $name;
        $id['partner'] = $this->row('partners', ['name_ar' => $shared.' شريك', 'name_en' => $shared.' partner', 'is_active' => true]);
        $id['link'] = $this->row('partner_programs', ['partner_id' => $id['partner'], 'program_id' => $program, 'is_active' => true]);
        $this->row('family_enrollments', ['family_id' => $id['family'], 'partner_program_id' => $id['link'], 'is_active' => true, 'activated_on' => '2025-01-01']);
        $id['person'] = $this->row('people', ['first_name' => $name, 'father_name' => 'أب', 'last_name' => 'كنية', 'first_name_en' => $name, 'sex' => 'female', 'birth_date' => '1980-01-01', 'national_number' => '0'.$id['family'].'1234567']);
        $this->row('family_members', ['family_id' => $id['family'], 'person_id' => $id['person'], 'is_receiver' => true]);
        $id['visit'] = $this->row('visits', ['family_id' => $id['family'], 'visit_type_id' => DB::table('visit_types')->value('id'), 'state' => 'scheduled', 'scheduled_on' => $today, 'name' => $name]);
        $id['complaint'] = $this->row('complaints', ['family_id' => $id['family'], 'within_criteria' => 'yes', 'status' => 'under_review', 'received_on' => $today, 'description' => $name]);
        $scale = DB::table('payout_scales')->where('name', 'سلم')->value('id') ?? $this->row('payout_scales', ['name' => 'سلم', 'is_default' => true]);
        $id['budget'] = $this->row('budgets', ['name' => $name.' ميزانية', 'program_id' => $program, 'city_id' => $city, 'kind' => 'cash', 'amount' => 1000, 'currency' => 'SYP', 'starts_on' => now()->year.'-01-01']);
        $id['distribution'] = $this->row('distributions', ['name' => $name.' توزيع', 'kind' => 'cash', 'program_id' => $program, 'city_id' => $city, 'budget_id' => $id['budget'], 'payout_scale_id' => $scale, 'distributed_on' => $today, 'location' => $name]);
        $id['list'] = $this->row('distribution_partners', ['distribution_id' => $id['distribution'], 'partner_program_id' => $id['link'], 'list_approved' => true]);
        $this->row('distribution_slots', ['distribution_partner_id' => $id['list'], 'slot_date' => $today, 'location' => $name]);
        $this->row('payout_list_items', ['distribution_partner_id' => $id['list'], 'family_id' => $id['family'], 'members_count' => 1, 'amount' => 100, 'is_received' => true, 'received_at' => now(), 'proxy_name' => $name]);
        foreach (['family', 'person', 'visit', 'partner', 'distribution', 'complaint'] as $owner) {
            Storage::disk('local')->put("attachments/$set-$owner.pdf", '%PDF-1.4 '.$name);
            $id['file_'.$owner] = $this->row('attachments', [$owner.'_id' => $id[$owner], 'file_path' => "attachments/$set-$owner.pdf", 'original_name' => ($owner === 'partner' ? $shared : $name)."-$owner.pdf", 'mime_type' => 'application/pdf', 'size_bytes' => 20, 'title' => $owner === 'partner' ? $shared : $name]);
        }
        $form = DB::table('forms')->where('name', 'استمارة')->value('id') ?? $this->row('forms', ['name' => 'استمارة', 'kind' => 'relief', 'target' => 'family']);
        $this->row('form_submissions', ['form_id' => $form, 'family_id' => $id['family'], 'filled_on' => $today, 'source_ref' => $name]);

        return $id;
    }

    /** Entry, monitoring and finance together, so that every page but those of the whole center opens. */
    private function limited(string $name, array $cities, array $programs, array $roles = ['data_entry', 'monitoring', 'finance']): Account
    {
        $account = $this->account($name, null, null);
        foreach ($roles as $role) {
            app(AccessRoles::class)->assign($account, $this->center, $role);
        }
        foreach ([['city_id', $this->city, $cities], ['program_id', $this->program, $programs]] as [$column, $ids, $codes]) {
            foreach ($codes as $code) {
                DB::table('account_data_scopes')->insert(['account_id' => $account->id, $column => $ids[$code], 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        AccountAccess::forget();

        return $account;
    }

    /** @return array<string, array{0: Account, 1: list<string>}> account and the sets it must never meet */
    private function accounts(): array
    {
        return ['city' => [$this->limited('hama', ['H'], []), ['city']], 'funder' => [$this->limited('mcc', [], ['MCC']), ['funder']], 'both' => [$this->limited('hama-mcc', ['H'], ['MCC']), ['city', 'funder']]];
    }

    /** What a reader of the answer sees: the page, or the text inside the Excel or CSV file. */
    private function text(TestResponse $response): string
    {
        $body = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
        if (! str_starts_with($body, 'PK')) {
            return $body;
        }
        $file = tempnam(sys_get_temp_dir(), 'scope');
        file_put_contents($file, $body);
        $zip = new ZipArchive;
        $zip->open($file);
        $text = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $text .= $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($file);

        return $text;
    }

    /** @param list<string> $sets */
    private function assertNothingOf(array $sets, string $text, string $where): void
    {
        foreach ($sets as $set) {
            foreach (self::NAMES[$set] as $name) {
                $this->assertFalse(str_contains($text, $name), "$where shows $name");
            }
        }
    }

    /** @return array<string, string> addresses that need no record: every GET page of the site, with each report and tab */
    private function pages(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (in_array('GET', $route->methods(), true) && in_array('auth', $route->gatherMiddleware(), true) && str_starts_with($route->uri(), '{locale}')) {
                $out[$name] = '/ar'.substr($route->uri(), 8);
            }
        }
        $c = $this->center;
        $year = now()->year;
        foreach (OperationsReports::REPORTS as $report) {
            $all = "center=$c&year=$year&from=$year-01-01&to=$year-12-31";
            $out["reports.index $report"] = "/ar/reports?report=$report&year[]=$year&from=$year-01-01&to=$year-12-31";
            $out["reports.index $report distributions"] = "/ar/reports?report=$report&scope=distribution&distribution[]=".$this->ids['city']['distribution'].'&distribution[]='.$this->ids['funder']['distribution'].'&distribution[]='.$this->ids['in']['distribution'];
            foreach (['xlsx', 'pdf'] as $format) {
                $out["reports.export $report $format"] = "/ar/reports/export/$report?$all&format=$format";
            }
        }
        foreach (array_keys(StatisticsReports::GROUPS) as $group) {
            $out["reports.statistics $group"] = "/ar/reports/statistics?group=$group";
        }
        foreach (['partner', 'program', 'distribution', 'budget', 'city', 'place'] as $by) {
            $out["reports.finance $by"] = "/ar/reports/finance?by=$by&then=partner";
            $out["reports.finance.summary $by"] = "/ar/reports/finance/summary?center=$c&by=$by&then=partner";
        }
        foreach (['families', 'people', 'visits', 'partners', 'distributions'] as $tab) {
            $out["search.index $tab"] = "/ar/search?scope=$tab&q=Z";
        }
        $out['reports.finance.export'] = "/ar/reports/finance/export?center=$c&all=1&year=$year";
        $out['distributions.orphans.csv'] = "/ar/distributions/orphans/csv?center=$c";
        foreach (['in', 'city', 'funder'] as $set) {
            $out["families.cards $set"] = "/ar/families/cards?center=$c&link=".$this->ids[$set]['link'];
        }

        return array_filter($out, fn ($address) => ! str_contains($address, '{'));
    }

    /** @return array<string, string> the direct addresses of one set */
    private function addresses(string $set): array
    {
        $c = $this->center;
        $i = $this->ids[$set];
        $out = ['families.show' => "families/$c/{$i['family']}", 'families.edit' => "families/$c/{$i['family']}/edit", 'families.card' => "families/$c/{$i['family']}/card", 'people.create' => "people/create/{$i['family']}",
            'people.show' => "people/$c/{$i['person']}", 'people.edit' => "people/$c/{$i['person']}/edit", 'complaints.create' => "complaints/create/$c/{$i['family']}", 'complaints.show' => "complaints/$c/{$i['complaint']}",
            'visits.create' => "visits/create/$c/{$i['family']}", 'visits.show' => "visits/$c/{$i['visit']}", 'visits.edit' => "visits/$c/{$i['visit']}/edit",
            'payouts.show' => "distributions/$c/{$i['list']}", 'payouts.print' => "distributions/$c/{$i['list']}/print",
            'budgets.export' => "budgets/$c/{$i['budget']}/export", 'records.export family' => "records/family/$c/{$i['family']}/export", 'records.export person' => "records/person/$c/{$i['person']}/export"];
        foreach (['family', 'person', 'visit', 'partner', 'distribution', 'complaint'] as $owner) {
            $out["attachments.show $owner"] = "attachments/{$i['file_'.$owner]}";
        }

        return array_map(fn ($path) => '/ar/'.$path, $out);
    }

    public function test_every_page_report_and_file_keeps_to_the_scope(): void
    {
        foreach ($this->accounts() as $who => [$account, $outside]) {
            $this->actingAs($account);
            $opened = $met = 0;
            foreach ($this->pages() as $name => $address) {
                $response = $this->get($address);
                $this->assertLessThan(500, $response->getStatusCode(), "$who $name");
                $opened += $response->getStatusCode() === 200 ? 1 : 0;
                $text = $this->text($response);
                $met += str_contains($text, self::NAMES['in'][0]) || str_contains($text, self::NAMES['in'][1]) ? 1 : 0;
                $this->assertNothingOf($outside, $text, "$who $name");
            }
            $this->assertGreaterThan(50, $opened, "$who opened too few pages for this to mean anything");
            $this->assertGreaterThan(20, $met, "$who did not meet its own records on enough pages");
        }
    }

    public function test_direct_addresses_outside_the_scope_do_not_exist(): void
    {
        foreach ($this->accounts() as $who => [$account, $outside]) {
            $this->actingAs($account);
            foreach ($this->addresses('in') as $name => $address) {
                $response = $this->get($address);
                $this->assertSame(200, $response->getStatusCode(), "$who may open $name");
                $this->assertNothingOf($outside, $this->text($response), "$who $name");
            }
            foreach ($outside as $set) {
                foreach ($this->addresses($set) as $name => $address) {
                    if ($set === 'city' && $name === 'attachments.show partner') {
                        continue;
                    }
                    // A form for adding someone may open empty; everything else is not there.
                    $response = $this->get($address);
                    $name === 'people.create' && $response->getStatusCode() === 200 || $this->assertContains($response->getStatusCode(), [403, 404], "$who opened $name of $set");
                    $this->assertNothingOf($outside, $this->text($response), "$who $name");
                }
            }
        }
    }

    /** Someone moved between a permitted family and one outside the limit; the visits of both families asked about them. */
    public function test_the_family_and_person_files_hide_the_other_side_of_a_move(): void
    {
        $member = fn (string $set, int $person, ?string $left) => $this->row('family_members', ['family_id' => $this->ids[$set]['family'], 'person_id' => $person, 'joined_on' => '2025-01-01', 'left_on' => $left]);
        $new = fn (string $name) => $this->row('people', ['first_name' => $name, 'last_name' => 'كنية', 'sex' => 'male', 'birth_date' => '1990-01-01']);
        $moved = [];
        foreach (['city', 'funder'] as $other) {
            $came = $new('جاء'.$other);
            $left = $new('ذهب'.$other);
            foreach ([[$came, $other, 'in'], [$left, 'in', $other]] as [$person, $from, $to]) {
                $member($from, $person, '2026-01-01');
                $member($to, $person, null);
                foreach ([$from, $to] as $set) {
                    $this->row('person_visit_records', ['visit_id' => $this->ids[$set]['visit'], 'person_id' => $person]);
                    $this->row('person_status_history', ['family_id' => $this->ids[$set]['family'], 'person_id' => $person, 'recorded_on' => '2026-01-01', 'support_note' => self::NAMES[$set][0]]);
                    $this->row('person_work_records', ['visit_id' => $this->ids[$set]['visit'], 'person_id' => $person, 'business_name' => self::NAMES[$set][0]]);
                }
            }
            $this->row('family_cohabitations', ['family_id' => $this->ids['in']['family'], 'other_family_id' => $this->ids[$other]['family'], 'note' => self::NAMES[$other][0]]);
            $moved[$other] = [$came, $left];
        }
        foreach ($this->accounts() as $who => [$account, $outside]) {
            $this->actingAs($account);
            $family = $this->ids['in']['family'];
            foreach ($outside as $set) {
                [$came, $left] = $moved[$set];
                $theirs = $this->ids[$set]['visit'];
                foreach (["families/{$this->center}/$family", "families/{$this->center}/$family?visit=$theirs", "people/{$this->center}/$came", "people/{$this->center}/$came?visit=$theirs", "records/family/{$this->center}/$family/export", "records/person/{$this->center}/$came/export"] as $address) {
                    $this->assertNothingOf($outside, $this->text($this->get('/ar/'.$address)->assertOk()), "$who $address");
                }
                foreach (["people/{$this->center}/$left", "people/{$this->center}/$left/edit", "families/{$this->center}/{$this->ids[$set]['family']}?visit=$theirs"] as $address) {
                    $this->get('/ar/'.$address)->assertNotFound();
                }
                foreach ([['familyId' => $family], ['personId' => $came]] as $file) {
                    $page = Livewire::test(FromVisit::class, ['centerId' => $this->center] + $file);
                    $this->assertSame([$this->ids['in']['visit']], $page->viewData('visits')->pluck('id')->all(), "$who the switcher");
                    $page->call('show', $this->ids['in']['visit'])->assertOk()->call('show', $theirs)->assertNotFound();
                    Livewire::withQueryParams(['visit' => $theirs])->test(FromVisit::class, ['centerId' => $this->center] + $file)->assertSet('visit', '');
                }
                // The windows that look for another family do not find it either.
                Livewire::test(FamilyFile::class, ['center' => $this->center, 'family' => $family])->call('openLink')->set('relatedSearch', self::NAMES[$set][1])->assertViewHas('candidates', fn ($c) => count($c) === 0);
            }
        }
    }

    public function test_the_summary_cards_and_dates_of_the_families_list_keep_to_the_scope(): void
    {
        $all = array_map(fn ($ids) => $ids['family'], $this->ids);
        foreach ($this->accounts() as $who => [$account, $outside]) {
            $this->actingAs($account);
            $inside = array_values(array_diff_key($all, array_flip($outside)));
            foreach (['area', 'partner', 'program', 'city', 'aid'] as $by) {
                $page = Livewire::test(Families::class)->set('shape', 'summary')->set('by', $by)->set('by2', 'active');
                $this->assertEquals(count($inside), $page->viewData('summary')['total'], "$who $by");
                $this->assertNothingOf($outside, $page->html(), "$who summary $by");
            }
            $this->assertNothingOf($outside, $this->text($this->get('/ar/families/cards?families='.implode(',', $all))->assertOk()), "$who cards");
            $day = now()->addDays(3)->toDateString();
            $page = Livewire::test(Families::class)->set('picked', array_values($all))->call('openAppointment')
                ->set('appointment.type', (string) DB::table('visit_types')->where('code', 'follow_up')->value('id'))->set('appointment.date', $day)->call('saveAppointment')->assertHasNoErrors();
            $this->assertNothingOf($outside, $page->html(), "$who dates");
            $this->assertEqualsCanonicalizing($inside, DB::table('visits')->where('scheduled_on', $day)->pluck('family_id')->map(fn ($id) => (int) $id)->all(), $who);
            DataScope::everything(fn () => DB::table('visits')->where('scheduled_on', $day)->delete());
        }
    }

    public function test_searches_and_list_files_keep_to_the_scope(): void
    {
        foreach ($this->accounts() as $who => [$account, $outside]) {
            $this->actingAs($account);
            foreach ([...$outside, 'in'] as $set) {
                foreach (self::NAMES[$set] as $word) {
                    $html = Livewire::test(Palette::class)->set('term', $word)->html();
                    $set === 'in' ? $this->assertStringContainsString($word, $html) : $this->assertStringNotContainsString("/{$this->center}/".$this->ids[$set]['family'].'"', $html);
                }
            }
            foreach (TableRegistry::LISTS as $class) {
                $list = app($class)->key();
                // All columns, and a try at rows picked by number.
                foreach ([[], ['only' => array_merge(...array_map(fn ($i) => array_values($i), array_values($this->ids)))]] as $state) {
                    $token = ExportSnapshot::put($account->id, $list, $state + ['columns' => array_map(fn ($c) => $c->key, app($class)->columns())]);
                    $response = $this->get("/ar/exports/$list?snapshot=$token&format=csv")->assertOk();
                    $text = $this->text($response);
                    $this->assertNothingOf($outside, $text, "$who file of $list");
                    $state === [] && $this->assertTrue(str_contains($text, 'ZINSIDE') || str_contains($text, 'XIN01'), "$who file of $list is empty");
                }
            }
        }
    }

    public function test_an_unlimited_account_still_sees_everything(): void
    {
        $this->actingAs($this->account('boss', 'administrator', $this->center));
        $this->assertNull(DataScope::current());
        foreach (['in', 'city', 'funder'] as $set) {
            foreach ($this->addresses($set) as $name => $address) {
                $this->assertSame(200, $this->get($address)->getStatusCode(), "$set $name");
            }
        }
    }

    public function test_an_old_receipt_follows_the_funder_who_paid_it(): void
    {
        $this->actingAs($this->limited('mcc', [], ['MCC']));
        $amounts = DB::table('payout_list_items')->orderBy('amount')->pluck('amount')->map(fn ($a) => (int) $a)->all();
        $this->assertSame([9, 100, 100], $amounts, 'the 9 was paid by MCC to a family now with CP; the 7 was paid by CP');
        $this->assertSame([null], DB::table('payout_list_items as i')->leftJoin('families as f', 'f.id', '=', 'i.family_id')->where('i.amount', 9)->pluck('f.code')->all());
        // The family ends its funding: it stays with its last funder until another takes it.
        DB::table('family_enrollments')->where('family_id', $this->ids['in']['family'])->update(['is_active' => false]);
        $this->assertTrue(DB::table('families')->where('id', $this->ids['in']['family'])->exists());
        $this->row('family_enrollments', ['family_id' => $this->ids['in']['family'], 'partner_program_id' => $this->ids['funder']['link'], 'is_active' => true, 'activated_on' => '2026-01-01']);
        $this->assertFalse(DB::table('families')->where('id', $this->ids['in']['family'])->exists());
    }

    public function test_nested_conditions_outer_joins_and_writes_are_built_correctly(): void
    {
        $this->actingAs($this->limited('hama', ['H'], []));
        $out = $this->ids['city']['family'];
        // "or" beside the limit never escapes it.
        $this->assertSame(['XIN01', 'XPR01'], DB::table('families')->where('code', 'XIN01')->orWhere('id', '>', 0)->orderBy('code')->pluck('code')->all());
        $this->assertSame(['XPR01'], DB::table('families as f')->whereNot(fn ($q) => $q->where('f.code', 'XIN01')->orWhere('f.code', 'none'))->pluck('code')->all());
        $this->assertSame(2, DB::table('centers as c')->join('families as f', fn ($j) => $j->on('f.center_id', '=', 'c.id')->orOn('f.id', '>', 'c.id'))->where('c.id', $this->center)->count());
        $this->assertSame(2, DB::query()->fromSub(DB::table('families')->select('id'), 'x')->count());
        $this->assertNull(DB::table('families')->where('id', $out)->lockForUpdate()->first());
        $this->assertSame(3, DataScope::everything(fn () => DB::table('families')->count()));
        // A write that already knows its row is not limited by accident.
        $this->assertSame(1, DB::table('families')->where('id', $out)->update(['address' => 'ZCITYOUT 2']));
    }

    public function test_every_table_that_belongs_to_a_record_is_known_to_the_scope(): void
    {
        $columns = ['family_id', 'person_id', 'visit_id', 'program_id', 'partner_program_id', 'city_id', 'distribution_id', 'distribution_partner_id', 'complaint_id', 'budget_id', 'form_submission_id', 'person_visit_record_id'];
        $tables = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->whereIn('column_name', $columns)
            ->select('table_name as name')->distinct()->pluck('name')->all(); // MySQL names the column TABLE_NAME, MariaDB table_name
        // The limits themselves, and a table the loader of old lists fills, are not records a page shows.
        $this->assertSame([], array_values(array_diff($tables, DataScope::tables(), ['account_data_scopes'])), 'add these tables to DataScope');
    }

    public function test_entering_a_registered_family_says_so_without_its_data(): void
    {
        $account = $this->limited('hama', ['H'], []);
        $this->actingAs($account);
        $rules = app(DesktopRules::class);
        $this->assertSame(__('scope.family_registered'), $rules->family(['code' => 'XCT01'], null, $this->center, null)['errors']['code']);
        $this->assertSame(__('entry.code_taken'), $rules->family(['code' => 'XPR01'], null, $this->center, null)['errors']['code']);
        $number = DataScope::everything(fn () => DB::table('people')->where('id', $this->ids['city']['person'])->value('national_number'));
        $error = $rules->person(['identity' => ['national_number' => $number]], null, $this->center, null, false, true)['errors']['person.national_number'];
        $this->assertSame(__('scope.person_registered'), $error);
        Livewire::test(Visits::class)->set('newFamily', 'XCT01')->call('startVisit')->assertNoRedirect()->assertSee(__('scope.family_registered'));
        Livewire::test(Visits::class)->set('newFamily', 'XIN01')->call('startVisit')->assertRedirect();

        foreach (['XCT01' => 'code', 'NEW01' => 'city_id'] as $code => $field) {
            try {
                app(FamilyService::class)->save($account, $this->center, null, ['code' => $code, 'city_id' => $this->city['A']]);
                $this->fail('saved outside the scope');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
        $id = app(FamilyService::class)->save($account, $this->center, null, ['code' => 'NEW01', 'city_id' => $this->city['H']]);
        $this->assertTrue(DB::table('families')->where('id', $id)->exists());
    }

    public function test_a_family_just_entered_stays_with_the_one_who_entered_it(): void
    {
        $mine = $this->limited('mcc', [], ['MCC']);
        $this->actingAs($mine);
        $id = app(FamilyService::class)->save($mine, $this->center, null, ['code' => 'NEW01', 'city_id' => $this->city['H']]);
        $this->get("/ar/families/{$this->center}/$id")->assertOk();
        $this->actingAs($this->limited('mcc2', [], ['MCC']))->get("/ar/families/{$this->center}/$id")->assertNotFound();
    }

    public function test_money_checks_see_the_whole_budget_and_lists_are_changed_whole(): void
    {
        $account = $this->limited('hama', ['H'], []);
        $budget = $this->ids['in']['budget'];
        // Another governorate spends from the same budget of all governorates.
        DB::table('budgets')->where('id', $budget)->update(['city_id' => null]);
        DB::table('distributions')->where('id', $this->ids['city']['distribution'])->update(['budget_id' => $budget]);
        $this->actingAs($account);
        $seen = app(Budgets::class)->find($account, $this->center, $budget);
        $this->assertSame([10900, 1000_00 - 20900], [$seen->delivered, $seen->remaining]);
        $this->assertCount(1, $seen->distributions);
        $this->assertNothingOf(['city'], $this->text($this->get("/ar/budgets/{$this->center}/$budget/export")), 'budget file');

        // One family of Aleppo is on the Hama list: the account may read the list but not change or approve it.
        $list = $this->ids['in']['list'];
        DB::table('distribution_partners')->where('id', $list)->update(['list_approved' => false]);
        $this->row('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->ids['city']['family'], 'members_count' => 1, 'amount' => 5]);
        $this->expectExceptionMessage(__('scope.partly'));
        app(PayoutLists::class)->approve($account, $this->center, $list);
    }

    public function test_the_accounts_page_sets_the_scope_and_the_joined_role(): void
    {
        $boss = $this->account('boss', 'administrator', $this->center);
        $page = Livewire::actingAs($boss)->test(Accounts::class)->call('create')->assertSee(__('accounts.entry_monitoring'))->assertSee(__('accounts.scope'))->assertDontSee(__('accounts.data_entry'));
        $page->set('name', 'سلمى')->set('username', 'salma')->set('password', 'correct-horse-battery')->set('password_confirmation', 'correct-horse-battery')
            ->set('grants.'.$this->center, ['entry_monitoring', 'finance'])->set('scopeCities', [(string) $this->city['H']])->set('scopePrograms', [(string) $this->program['MCC']])->call('save')->assertHasNoErrors();
        $salma = Account::where('username', 'salma')->sole();
        $this->assertSame(['data_entry', 'finance', 'monitoring'], app(AccessRoles::class)->roles($salma, $this->center));
        $this->assertSame([[$this->city['H']], [$this->program['MCC']]], [DataScope::of($salma->id)->cities, DataScope::of($salma->id)->programs]);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'account.scope_changed', 'subject_id' => $salma->id]);
        $this->assertFalse(app(AccountAccess::class)->check($salma, $this->center, 'balances.close_year'));

        // Opening and saving again changes nothing; an administrator cannot be limited; removing the choices lifts the limit.
        $page->call('edit', $salma->id)->assertSet('grants.'.$this->center, ['entry_monitoring', 'finance'])->assertSet('scopeCities', [(string) $this->city['H']])->call('save')->assertHasNoErrors();
        $this->assertSame(['data_entry', 'finance', 'monitoring'], app(AccessRoles::class)->roles($salma, $this->center));
        $page->call('edit', $salma->id)->set('grants.'.$this->center, ['administrator'])->call('save')->assertHasErrors('scope');
        $page->call('edit', $salma->id)->set('scopeCities', [])->set('scopePrograms', [])->call('save')->assertHasNoErrors();
        $this->assertNull(DataScope::of($salma->id));

        // An account with one of the two roles keeps it, and it can still be chosen alone.
        $alone = $this->account('alone', 'monitoring', $this->center);
        $page->call('edit', $alone->id)->assertSee(__('accounts.monitoring'))->call('save')->assertHasNoErrors();
        $this->assertSame(['monitoring'], app(AccessRoles::class)->roles($alone, $this->center));
    }
}
