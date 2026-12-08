<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_root_sends_a_guest_to_the_arabic_login(): void
    {
        $this->get('/')->assertRedirect('/ar/login');
        $this->get('/ar')->assertRedirect('/ar/login');
    }

    public function test_the_login_page_is_arabic_rtl_and_english_ltr(): void
    {
        $this->get('/ar/login')->assertOk()->assertSee('dir="rtl"', false)->assertSee('عائلة لعائلة');
        $this->get('/en/login')->assertOk()->assertSee('dir="ltr"', false)->assertSee('Family To Family');
        $this->get('/fr/login')->assertNotFound();
    }

    public function test_an_account_signs_in_with_its_user_name_in_any_capitals(): void
    {
        $center = $this->seedBase();
        $account = $this->account('Rami', 'viewer', $center);

        $this->post('/ar/login', ['login' => 'rAMI', 'password' => 'correct-horse-battery'])->assertRedirect('/ar');
        $this->assertAuthenticatedAs($account);
        $this->get('/ar')->assertOk()->assertSee('أهلاً Rami');
        $this->assertDatabaseHas('account_audit_events', ['account_id' => $account->id, 'event_type' => 'login.succeeded']);
        $this->assertNotNull($account->fresh()->last_login_at);
    }

    public function test_the_password_is_stored_as_a_hash_only(): void
    {
        $account = $this->account('hashme');
        $stored = DB::table('accounts')->where('id', $account->id)->value('password');
        $this->assertNotSame('correct-horse-battery', $stored);
        $this->assertTrue(Hash::check('correct-horse-battery', $stored));
    }

    public function test_a_wrong_password_is_refused_and_audited(): void
    {
        $center = $this->seedBase();
        $this->account('rami', 'viewer', $center);

        $this->from('/ar/login')->post('/ar/login', ['login' => 'rami', 'password' => 'wrong-password'])
            ->assertRedirect('/ar/login')->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'login.denied', 'outcome' => 'denied']);
    }

    public function test_a_disabled_account_cannot_sign_in(): void
    {
        $center = $this->seedBase();
        $account = $this->account('gone', 'viewer', $center);
        $account->forceFill(['is_active' => false])->save();

        $this->post('/ar/login', ['login' => 'gone', 'password' => 'correct-horse-battery'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_an_account_disabled_while_signed_in_is_signed_out(): void
    {
        $center = $this->seedBase();
        $account = $this->account('later', 'viewer', $center);
        $this->actingAs($account)->get('/ar')->assertOk();
        $account->forceFill(['is_active' => false])->save();

        $this->actingAs($account)->get('/ar')->assertForbidden();
    }

    public function test_an_account_without_any_grant_is_refused(): void
    {
        $this->seedBase();
        $account = $this->account('nogrant', null);
        $this->actingAs($account)->get('/ar')->assertForbidden();
    }

    public function test_sign_out(): void
    {
        $center = $this->seedBase();
        $account = $this->account('rami', 'viewer', $center);
        $this->actingAs($account)->post('/ar/logout')->assertRedirect('/ar/login');
        $this->assertGuest();
        $this->assertDatabaseHas('account_audit_events', ['account_id' => $account->id, 'event_type' => 'logout.succeeded']);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->seedBase();
        for ($i = 0; $i < 6; $i++) {
            $this->post('/ar/login', ['login' => 'someone', 'password' => 'wrong-password']);
        }
        $this->post('/ar/login', ['login' => 'someone', 'password' => 'wrong-password'])->assertStatus(429);
    }

    public function test_pages_carry_the_security_headers(): void
    {
        $response = $this->get('/ar/login');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
    }
}
