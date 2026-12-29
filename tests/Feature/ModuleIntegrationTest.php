<?php

namespace Tests\Feature;

use App\Livewire\Families\Profile;
use App\Livewire\Reports\Operations\Index as Operations;
use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\AccountAccess;
use App\Services\FamilyScreens\Workspace;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

/** T27: the assembled modules must remain reachable through their real routes and related-record links. */
class ModuleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private array $records;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('integration-admin', 'administrator', $this->center);
        $base = ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()];
        $family = (int) DB::table('families')->insertGetId($base + ['code' => 'INT001']);
        $person = (int) DB::table('people')->insertGetId($base + ['first_name' => 'سامي', 'last_name' => 'اختبار', 'is_beneficiary' => true]);
        DB::table('family_members')->insert($base + ['family_id' => $family, 'person_id' => $person, 'is_receiver' => true]);
        $visit = (int) DB::table('visits')->insertGetId($base + ['family_id' => $family, 'visit_type_id' => DB::table('visit_types')->value('id'), 'name' => 'Integration visit', 'state' => 'scheduled', 'scheduled_on' => '2026-12-01']);
        $complaint = (int) DB::table('complaints')->insertGetId($base + ['family_id' => $family, 'received_on' => '2026-12-01', 'description' => 'Integration complaint', 'status' => 'new', 'within_criteria' => 'not_studied', 'is_priority' => false]);
        $program = (int) DB::table('programs')->value('id');
        $partner = (int) DB::table('partners')->insertGetId($base + ['name_ar' => 'جهة اختبار', 'name_en' => 'Integration partner', 'is_active' => true]);
        $link = (int) DB::table('partner_programs')->insertGetId($base + ['partner_id' => $partner, 'program_id' => $program, 'is_active' => true]);
        $distribution = (int) DB::table('distributions')->insertGetId($base + ['program_id' => $program, 'name' => 'Integration distribution', 'kind' => 'cash', 'distributed_on' => '2026-12-01']);
        $distributionPartner = (int) DB::table('distribution_partners')->insertGetId($base + ['distribution_id' => $distribution, 'partner_program_id' => $link, 'list_approved' => false, 'receipt_approved' => false]);
        DB::table('payout_list_items')->insert($base + ['distribution_partner_id' => $distributionPartner, 'family_id' => $family, 'members_count' => 1, 'amount' => '25.00', 'is_received' => false]);
        $inKind = (int) DB::table('distributions')->insertGetId($base + ['program_id' => $program, 'name' => 'Integration in kind', 'kind' => 'in_kind', 'distributed_on' => '2026-12-01']);
        $this->records = compact('family', 'person', 'visit', 'complaint', 'distributionPartner', 'inKind');
    }

    public function test_every_named_module_page_opens_in_both_languages(): void
    {
        $this->actingAs($this->admin);
        $pageNames = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => in_array('GET', $route->methods(), true)
            && ($route->getName() === 'home' || str_starts_with($route->getActionName(), 'App\\Livewire\\')))->map->getName()->all();
        // This is a coverage guard: adding a module route automatically adds it to this smoke test.
        $this->assertGreaterThanOrEqual(34, count($pageNames));
        // The partner's own page is for partner staff only (UnifiedFlowTest opens it).
        $pageNames = array_diff($pageNames, ['partner.home']);
        foreach (['ar', 'en'] as $locale) {
            $parameters = ['locale' => $locale, 'center' => $this->center, 'family' => $this->records['family'],
                'person' => $this->records['person'], 'visit' => $this->records['visit'],
                'complaint' => $this->records['complaint'], 'partner' => $this->records['distributionPartner'], 'distribution' => $this->records['inKind']];
            foreach ($pageNames as $name) {
                // Supply only actual route parameters, keeping unrelated fixture IDs out of query strings.
                $keys = Route::getRoutes()->getByName($name)->parameterNames();
                $url = route($name, array_intersect_key($parameters, array_flip($keys)));
                $this->get($url)->assertOk()->assertSee('dir="'.($locale === 'ar' ? 'rtl' : 'ltr').'"', false);
            }
            $this->get(route('payouts.print', ['locale' => $locale, 'center' => $this->center, 'partner' => $this->records['distributionPartner']]))->assertOk();
            $this->get(route('home', ['locale' => $locale]))->assertSee('class="hc-board"', false)
                ->assertDontSeeText($locale === 'ar' ? 'هذه المرحلة (M2)' : 'This phase (M2)');
        }
    }

    public function test_sidebar_links_open_for_all_five_roles_and_unavailable_sections_are_refused(): void
    {
        foreach (array_keys(AccessRoles::ROLES) as $role) {
            $account = $this->account('nav-'.$role, $role, $this->center);
            $this->actingAs($account);
            foreach (['ar', 'en'] as $locale) {
                app()->setLocale($locale);
                AccountAccess::forget();
                $items = collect(Navigation::for($account))->flatten(1)->keyBy('key');
                foreach (Navigation::GROUPS as $group) {
                    foreach ($group as $definition) {
                        $allowed = $definition['capability'] === null || in_array($definition['capability'], AccessRoles::capabilities($role), true)
                            || (isset($definition['or']) && in_array($definition['or'], AccessRoles::capabilities($role), true));
                        $allowed = $allowed && ! (isset($definition['not']) && in_array($definition['not'], AccessRoles::capabilities($role), true));
                        $this->assertSame($allowed, $items->has($definition['key']), $role.': '.$definition['key']);
                        $url = route($definition['route'], ['locale' => $locale] + ($definition['query'] ?? []));
                        if ($allowed) {
                            $this->assertSame($url, $items[$definition['key']]['url']);
                            $this->get($url)->assertOk();
                        } else {
                            // A choice on a page the role may open (team output is one report) falls back to that page's own choice.
                            isset($definition['query']) && in_array('reports.view', AccessRoles::capabilities($role), true) && $definition['route'] === 'reports.index'
                                ? Livewire::withQueryParams($definition['query'])->test(Operations::class)->assertSet('report', 'age_gender') : $this->get($url)->assertForbidden();
                        }
                    }
                }
            }
        }
    }

    public function test_family_sections_link_to_the_actual_related_module_pages(): void
    {
        $this->actingAs($this->admin);
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            $page = Livewire::test(Profile::class, ['center' => $this->center, 'family' => $this->records['family']]);
            $links = ['people' => ['people.show', 'person'], 'visits' => ['visits.show', 'visit'],
                'payouts' => ['payouts.show', 'distributionPartner'], 'complaints' => ['complaints.show', 'complaint']];
            foreach (array_keys(Workspace::TABS) as $tab) {
                $page->assertSee('id="family-'.$tab.'"', false);
                if (isset($links[$tab])) {
                    [$route, $record] = $links[$tab];
                    $parameter = $record === 'distributionPartner' ? 'partner' : $record;
                    $url = route($route, ['locale' => $locale, 'center' => $this->center, $parameter => $this->records[$record]]);
                    $page->assertSee('href="'.$url.'"', false);
                    $this->get($url)->assertOk();
                }
            }
        }
    }

    public function test_login_and_root_routes_reach_the_correct_destination(): void
    {
        $this->get('/')->assertRedirect(route('auth.login', ['locale' => 'ar']));
        foreach (['ar', 'en'] as $locale) {
            $this->get(route('auth.login', ['locale' => $locale]))->assertOk();
        }
        $this->actingAs($this->admin)->get('/')->assertRedirect(route('home', ['locale' => 'ar']));
    }
}
