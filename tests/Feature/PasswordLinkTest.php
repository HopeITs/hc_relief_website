<?php

namespace Tests\Feature;

use App\Services\Accounts\PasswordLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_changes_only_from_the_mailed_link_once(): void
    {
        config(['mail.default' => 'array']);
        $center = $this->seedBase();
        $account = $this->account('clerk', 'data_entry', $center);
        $account->forceFill(['password' => 'old-password-123', 'email' => null, 'email_verified_at' => null])->save();
        $this->actingAs($account)->get('/ar/account/password')->assertOk()->assertSee('name="email"', false);

        // No old password is asked.
        $this->post('/ar/account/password', ['email' => 'Clerk@Example.test'])->assertSessionHasNoErrors();
        $this->assertSame('clerk@example.test', $account->fresh()->email);

        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        preg_match('#href="([^"]+/password/[^"]+)"#', $sent[0]->getOriginalMessage()->getHtmlBody(), $m);
        $link = html_entity_decode($m[1]);

        $this->get(preg_replace('/signature=\w+/', 'signature=0', $link))->assertForbidden();
        $this->get($link)->assertOk();
        $this->post($link, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($link, ['password' => 'a-new-password-456', 'password_confirmation' => 'a-new-password-456'])->assertRedirect(url('/ar/login'));

        $account->refresh();
        $this->assertTrue(Hash::check('a-new-password-456', $account->password));
        $this->assertNotNull($account->email_verified_at);
        $this->assertGuest();
        $this->get($link)->assertForbidden();
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'account.password_changed', 'account_id' => $account->id]);

        // A confirmed address stays: a different one sent in the form is ignored.
        app(PasswordLink::class)->send($account, ['email' => 'other@example.test']);
        $this->assertSame('clerk@example.test', $account->fresh()->email);
    }

    public function test_forgot_password_from_sign_in_answers_the_same_and_never_takes_an_address(): void
    {
        config(['mail.default' => 'array', 'app.url' => 'https://site.example.test']);
        $center = $this->seedBase();
        $known = $this->account('known', 'data_entry', $center);
        $known->forceFill(['email' => 'known@example.test'])->save();
        $bare = $this->account('bare', 'data_entry', $center);
        $bare->forceFill(['email' => null])->save();
        $this->get('/ar/login')->assertSee('/ar/forgot-password', false);
        $this->get('/ar/forgot-password')->assertOk();

        foreach (['known', 'bare', 'nobody'] as $login) {
            $this->post('/ar/forgot-password', ['login' => $login, 'email' => 'thief@example.test'], ['HOST' => 'evil.example.test'])
                ->assertSessionHas('password_status', __('password.forgot_sent'));
        }
        $this->assertNull($bare->fresh()->email);
        $this->assertSame('known@example.test', $known->fresh()->email);
        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $body = $sent[0]->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('https://site.example.test/ar/password/', $body);
        $this->assertStringNotContainsString('evil.example.test', $body);
    }

    public function test_a_site_without_outgoing_mail_says_so(): void
    {
        config(['mail.default' => 'log']);
        $this->get('/ar/forgot-password')->assertOk()->assertSee(__('password.unavailable'))->assertDontSee('name="login"', false);
    }
}
