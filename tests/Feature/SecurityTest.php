<?php

namespace Tests\Feature;

use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** T31: no address and no screen gives a guest, or an account of another center, a record of this center. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETS = ['SECRETFAMILY', 'SECRETPERSON', 'SECRETPARTNER', 'SECRETDIST', 'SECRETCOMPLAINT', 'SECRETFILE', 'SECRETBUDGET', 'SECRETFUNDER'];

    private int $center;

    /** @var array<string, int> */
    private array $ids = [];

    private Account $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->center = $this->seedBase();
        $this->outsider = $this->account('outsider', 'administrator', $this->secondCenter());
        $program = (int) DB::table('programs')->value('id');
        $this->ids['family'] = $this->add('families', ['code' => 'ZZ99', 'address' => 'SECRETFAMILY']);
        $this->ids['person'] = $this->add('people', ['first_name' => 'SECRETPERSON']);
        $this->add('family_members', ['family_id' => $this->ids['family'], 'person_id' => $this->ids['person'], 'is_receiver' => true]);
        $partner = $this->add('partners', ['name_ar' => 'SECRETPARTNER', 'partner_group_id' => DB::table('partner_groups')->value('id')]);
        $link = $this->add('partner_programs', ['partner_id' => $partner, 'program_id' => $program]);
        $distribution = $this->add('distributions', ['name' => 'SECRETDIST', 'kind' => 'cash', 'program_id' => $program, 'distributed_on' => now()->toDateString()]);
        $this->ids['budget'] = $this->add('budgets', ['name' => 'SECRETBUDGET', 'funder_name' => 'SECRETFUNDER', 'amount' => 1, 'currency' => 'SYP', 'starts_on' => now()->toDateString()]);
        $this->ids['partner'] = $this->add('distribution_partners', ['distribution_id' => $distribution, 'partner_program_id' => $link]);
        $this->ids['visit'] = $this->add('visits', ['family_id' => $this->ids['family'], 'visit_type_id' => DB::table('visit_types')->value('id'), 'state' => 'done', 'visited_on' => now()->toDateString()]);
        $this->ids['complaint'] = $this->add('complaints', ['family_id' => $this->ids['family'], 'within_criteria' => 'not_studied', 'status' => 'new', 'description' => 'SECRETCOMPLAINT']);
        Storage::disk('local')->put('attachments/x.pdf', '%PDF-1.4');
        $this->ids['attachment'] = $this->add('attachments', ['family_id' => $this->ids['family'], 'file_path' => 'attachments/x.pdf', 'original_name' => 'SECRETFILE.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 8]);
        $this->ids['id'] = $partner;
        $this->ids['distribution'] = $distribution;
    }

    private function add(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<array{0: string, 1: bool}> every signed-in page: its address, and whether it names a record */
    private function pages(): array
    {
        $pages = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            $values = $this->ids + ['locale' => 'ar', 'center' => $this->center, 'report' => 'age_gender', 'list' => 'families', 'owner' => 'partner', 'type' => 'family', 'token' => str_repeat('a', 24), 'id' => $this->ids['family']];
            $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) $values[$m[1]], $route->uri());
            // export addresses take the center in the query
            $query = str_contains($uri, 'export') ? '?center='.$this->center.'&year='.now()->year : '';
            $pages[] = ['/'.$uri.$query, preg_match('/\{(?!locale)/', $route->uri()) === 1 || $query !== ''];
        }

        return $pages;
    }

    public function test_every_page_sends_a_guest_to_the_login(): void
    {
        $pages = $this->pages();
        $this->assertGreaterThan(40, count($pages));
        foreach ($pages as [$url]) {
            $response = $this->get($url);
            $this->assertSame(302, $response->getStatusCode(), $url);
            $this->assertStringEndsWith('/login', (string) $response->headers->get('Location'), $url);
        }
    }

    public function test_an_administrator_of_another_center_sees_no_record_of_this_one(): void
    {
        foreach ($this->pages() as [$url, $namesRecord]) {
            $this->app->forgetScopedInstances();
            $response = $this->actingAs($this->outsider)->get($url);
            $status = $response->getStatusCode();
            $body = $status === 200 ? (string) ($response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : $response->getContent()) : '';
            if ($namesRecord) {
                $this->assertContains($status, [403, 404], $url);
            } else {
                $this->assertContains($status, [200, 403, 404], $url);
            }
            foreach (self::SECRETS as $secret) {
                $this->assertStringNotContainsString($secret, $body, $url);
            }
        }
        $this->assertTrue(DB::table('account_audit_events')->where('account_id', $this->outsider->id)->where('outcome', 'denied')->exists());
    }

    public function test_changing_the_center_in_the_browser_does_not_open_it(): void
    {
        $screens = [];
        foreach (glob(app_path('Livewire/{*,*/*,*/*/*}.php'), GLOB_BRACE) as $file) {
            $class = 'App\\'.str_replace('/', '\\', substr($file, strlen(app_path()) + 1, -4));
            $class = str_replace('\\\\', '\\', $class);
            if (! property_exists($class, 'centerId')) {
                continue;
            }
            $property = new \ReflectionProperty($class, 'centerId');
            if ($property->getAttributes(Locked::class) === []) {
                $screens[] = $class;
            }
        }
        $this->assertNotEmpty($screens);
        foreach ($screens as $class) {
            $this->app->forgetScopedInstances();
            $component = Livewire::actingAs($this->outsider)->test($class);
            try {
                $component->set('centerId', $this->center);
                $body = (string) $component->html();
            } catch (\Throwable $e) {
                // a refusal is the other accepted outcome
                $this->assertContains($e instanceof HttpException ? $e->getStatusCode() : 403, [403, 404], $class);

                continue;
            }
            foreach (self::SECRETS as $secret) {
                $this->assertStringNotContainsString($secret, $body, $class);
            }
        }
    }

    public function test_one_account_cannot_be_guessed_from_many_addresses(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.'.intdiv($i, 5).'.'.($i % 5 + 1)])->post('/ar/login', ['login' => 'outsider', 'password' => 'wrong-'.$i])->assertRedirect();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->post('/ar/login', ['login' => 'OUTSIDER ', 'password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_a_refusal_for_a_center_that_does_not_exist_is_refused_and_recorded(): void
    {
        $this->actingAs($this->outsider)->get('/ar/reports/finance/export?center=999999&year=2026')->assertForbidden();
        $this->assertTrue(DB::table('account_audit_events')->where('event_type', 'exports.payouts')->where('outcome', 'denied')->whereNull('center_id')->exists());
    }
}
