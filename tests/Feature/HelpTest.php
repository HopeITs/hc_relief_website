<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\AccessRoles;
use Database\Seeders\CentersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HelpTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_notice_shows_until_the_page_is_opened_and_support_shows_only_with_an_address(): void
    {
        $this->seed(CentersSeeder::class);
        $account = new Account;
        $account->forceFill(['username' => 'help-user', 'name' => 'Help', 'is_active' => true, 'password' => 'a-long-test-password'])->save();
        app(AccessRoles::class)->assign($account, (int) \DB::table('centers')->value('id'), 'viewer');

        config(['f2f.support_email' => '']);
        $this->get('/ar/login')->assertOk()->assertDontSee('mailto:', false);
        $this->actingAs($account)->get('/ar')->assertOk()->assertSee(__('whatsnew.notice', [], 'ar'));
        $this->get('/ar/help')->assertOk()->assertDontSee('mailto:', false);
        $this->get('/ar')->assertDontSee(__('whatsnew.notice', [], 'ar'));

        config(['f2f.support_email' => 'support@example.org']);
        $this->get('/en/help')->assertOk()->assertSee('mailto:support@example.org', false);
        $this->post('/en/logout');
        $this->get('/en/login')->assertSee('mailto:support@example.org', false);
    }
}
