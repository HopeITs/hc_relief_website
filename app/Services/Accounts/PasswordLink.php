<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Forgot password": a new password is chosen only from a link mailed to the account's own e-mail; the old one is never asked.
 * A visitor who is not signed in can only ask for a link to the address already stored. A signed-in account without an address gives
 * one first; once a link from it has been used the address is confirmed, and only an administrator changes it.
 */
final class PasswordLink
{
    public const MINUTES = 60;

    public function __construct(private AccountAuditTrail $audit) {}

    /** A site that only writes its mail to the log cannot deliver a link, and the screens say so. */
    public static function available(): bool
    {
        return config('mail.default') !== 'log' || app()->environment('local');
    }

    /**
     * A signed-in account.
     *
     * @param  array<string, mixed>  $input  email, while none is confirmed
     * @return string the address the link went to
     */
    public function send(Account $account, array $input): string
    {
        abort_unless(self::available(), 503, __('password.unavailable'));
        $input['email'] = $account->email_verified_at !== null ? $account->email : mb_strtolower(trim((string) ($input['email'] ?? $account->email)));
        $data = Validator::make($input, ['email' => ['required', 'email', 'max:190', Rule::unique('accounts', 'email')->ignore($account->id)]], [], __('password.fields'))->validate();
        if ($data['email'] !== $account->email) {
            $account->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
            $this->audit->record($account->id, 'account.email_added', 'succeeded', null, 'account', $account->id);
        }
        if (! $this->mail($account)) {
            throw ValidationException::withMessages(['email' => __('password.not_sent')]);
        }

        return (string) $account->email;
    }

    /** From the sign-in page: the user name or e-mail of an active account with a stored address. Says nothing about whether it exists. */
    public function forgot(string $login): void
    {
        $login = mb_strtolower(trim($login));
        if ($login === '' || ! self::available()) {
            return;
        }
        $matches = str_contains($login, '@') ? Account::where('email', $login)->get() : Account::whereRaw('LOWER(username) = ?', [$login])->get();
        if ($matches->count() === 1 && $matches->first()->is_active && filled($matches->first()->email)) {
            $this->mail($matches->first());
        }
    }

    private function mail(Account $account): bool
    {
        // The address in the mail comes from APP_URL, never from the host a request claims to be for.
        $root = (string) config('app.url');
        URL::forceRootUrl($root);
        URL::forceScheme(parse_url($root, PHP_URL_SCHEME) ?: null);
        try {
            $url = URL::temporarySignedRoute('password.edit', now()->addMinutes(self::MINUTES), ['locale' => app()->getLocale(), 'account' => $account->id, 'key' => $this->key($account)]);
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
        try {
            Mail::send('mail.password-link', ['name' => $account->name, 'url' => $url, 'minutes' => self::MINUTES], fn ($m) => $m->to($account->email)->subject(__('password.mail_subject')));
        } catch (Throwable $e) {
            report($e);
            $this->audit->record($account->id, 'account.password_link', 'failed', null, 'account', $account->id);

            return false;
        }
        $this->audit->record($account->id, 'account.password_link', 'succeeded', null, 'account', $account->id);

        return true;
    }

    /** The account of a link that still stands: active, and neither its password nor its e-mail changed since it was sent. */
    public function account(int $id, string $key): Account
    {
        $account = Account::find($id);
        abort_unless($account !== null && $account->is_active && hash_equals($this->key($account), $key), 403, __('password.expired'));

        return $account;
    }

    /** @param  array<string, mixed>  $input  password, password_confirmation */
    public function change(Account $account, array $input): void
    {
        $data = Validator::make($input, ['password' => ['required', 'string', 'min:12', 'max:72', 'confirmed', function ($attribute, $value, $fail) use ($account): void {
            if (strlen((string) $value) > 72) {
                $fail(__('accounts.password_bytes'));
            } elseif (Hash::check((string) $value, $account->password)) {
                $fail(__('password.same'));
            }
        }]], [], __('password.fields'))->validate();
        DB::transaction(function () use ($account, $data) {
            $account->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60), 'email_verified_at' => now()])->save();
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $account->id)->delete();
            $this->audit->record($account->id, 'account.password_changed', 'succeeded', null, 'account', $account->id);
        });
    }

    private function key(Account $account): string
    {
        return hash_hmac('sha256', $account->password.'|'.$account->email, (string) config('app.key'));
    }
}
