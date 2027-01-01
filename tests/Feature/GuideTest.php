<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\AccessRoles;
use App\Support\Guide;
use Database\Seeders\CentersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The guide (/help): every role reads it in both languages, only about its own work, and its links open. */
class GuideTest extends TestCase
{
    use RefreshDatabase;

    private function reader(string $role): Account
    {
        DB::table('centers')->exists() || $this->seed(CentersSeeder::class);
        $account = new Account;
        $account->forceFill(['username' => 'guide-'.$role, 'name' => 'Guide', 'is_active' => true, 'password' => 'a-long-test-password'])->save();
        app(AccessRoles::class)->assign($account, (int) DB::table('centers')->value('id'), $role);

        return $account;
    }

    public function test_every_role_reads_the_guide_and_its_links_open(): void
    {
        $this->get('/ar/help')->assertRedirect();
        foreach (array_keys(AccessRoles::ROLES) as $role) {
            $account = $this->reader($role);
            $this->actingAs($account);
            foreach (['ar', 'en'] as $locale) {
                $page = $this->get("/$locale/help")->assertOk()->assertDontSee('guide.')->assertSee(__('guide.title', [], $locale));
                $guide = Guide::for($account);
                $this->assertSame(count($guide['tasks']), substr_count($page->getContent(), 'data-guide-task='), $role);
            }
            foreach (array_unique(array_column($guide['screens'], 'url')) as $url) {
                $this->get($url)->assertOk();
            }
        }
    }

    public function test_each_account_reads_only_about_its_own_work(): void
    {
        $tasks = [
            'administrator' => ['find', 'visit', 'distribution', 'receipt', 'complaint', 'report'], 'data_entry' => ['find', 'visit', 'distribution', 'receipt', 'complaint', 'report'],
            'finance' => ['find', 'distribution', 'receipt', 'report'], 'monitoring' => ['find', 'visit', 'complaint', 'report'], 'viewer' => ['find', 'report'], 'partner_staff' => ['receipt'],
        ];
        $this->assertSame([], array_diff(array_keys(AccessRoles::ROLES), array_keys($tasks)));
        $guides = [];
        foreach ($tasks as $role => $expected) {
            $guides[$role] = Guide::for($this->reader($role));
            $this->assertSame($expected, $guides[$role]['tasks'], $role);
        }
        $names = fn (string $role) => array_column($guides[$role]['screens'], 'old');
        $this->assertContains('User', $names('administrator'));
        $this->assertNotContains('User', $names('viewer'));
        $this->assertNotContains('Financial', $names('viewer'));
        $this->assertSame(['Partner - Distribution'], $names('partner_staff'));
        $this->assertNotContains('budgets', $guides['viewer']['new']);
        $this->assertTrue($guides['administrator']['backup']);
        $this->assertFalse($guides['finance']['backup']);

        // A viewer may not take files, so the guide does not tell it to.
        $file = last(__('guide.tasks', [], 'ar')['report'][2]);
        $this->actingAs(Account::where('username', 'guide-viewer')->firstOrFail())->get('/ar/help')->assertDontSee($file);
        $this->actingAs(Account::where('username', 'guide-finance')->firstOrFail())->get('/ar/help')->assertSee($file);
    }

    public function test_both_languages_hold_the_same_entries_and_every_button_named_is_real(): void
    {
        $words = fn (string $locale) => require lang_path($locale.'/guide.php');
        $this->assertSame(array_keys(Arr::dot($words('ar'))), array_keys(Arr::dot($words('en'))));

        foreach (['ar' => '/«([^»]+)»/u', 'en' => '/"([^"]+)"/'] as $locale => $quoted) {
            $real = [];
            foreach (glob(lang_path($locale.'/*.php')) as $file) {
                basename($file) === 'guide.php' || $real = [...$real, ...array_values(array_filter(Arr::dot(require $file), 'is_string'))];
            }
            $real = array_map(fn ($text) => trim(str_replace('(:n)', '', $text)), $real);
            $steps = Arr::flatten(array_map(fn ($task) => $task[2], $words($locale)['tasks']));
            preg_match_all($quoted, implode("\n", [...$steps, $words($locale)['places']['install'][1]]), $m);
            $this->assertNotEmpty($m[1]);
            $this->assertSame([], array_values(array_diff($m[1], $real)), "$locale: words in quotation marks are buttons and pages of the site");
        }
    }
}
