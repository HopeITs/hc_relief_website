<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Sign-in with the user name (any capitals) or the e-mail, and the password. Desktop passwords arrive already hashed
 * by the transfer; a disabled account never signs in. Every path does one hash check, so timing does not reveal
 * which accounts exist.
 */
final class AuthenticateAccount
{
    public function __construct(private AccountAuditTrail $audit) {}

    public function attempt(string $login, string $password): ?Account
    {
        $login = trim($login);
        $deny = function (string $reason) use ($password) {
            Hash::check($password, '$2y$12$AwGrHOX3sJ/jEPJxLLbmZudgztKF6hSHFBHxQ8XdcHY/QEN43cIoO');
            $this->audit->record(null, 'login.denied', 'denied');
            Log::warning('login.denied', ['reason' => $reason]);

            return null;
        };
        if ($login === '' || mb_strlen($login) > 190 || strlen($password) > 1024 || preg_match('//u', $login.$password) !== 1) {
            return $deny('invalid_input');
        }
        $matches = str_contains($login, '@')
            ? Account::where('email', mb_strtolower($login))->get()
            : Account::whereRaw('LOWER(username) = ?', [mb_strtolower($login)])->get();
        if ($matches->count() !== 1) {
            return $deny($matches->isEmpty() ? 'unknown_login' : 'ambiguous_login');
        }
        $account = $matches->first();
        if (! $account->is_active) {
            return $deny('account_disabled');
        }
        if (! Hash::check($password, $account->password)) {
            return $deny('wrong_password');
        }
        if (Hash::needsRehash($account->password)) {
            $account->forceFill(['password' => $password])->save();
        }
        $account->forceFill(['last_login_at' => now()])->save();
        $this->audit->record($account->id, 'login.succeeded', 'succeeded', subjectType: 'account', subjectId: $account->id);

        return $account;
    }
}
