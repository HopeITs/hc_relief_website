<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Services\Accounts\PasswordLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** "Forgot password", from the sign-in page or the account menu: always through a link sent to the account's e-mail. Rules are in PasswordLink. */
class PasswordController extends Controller
{
    public function __construct(private PasswordLink $links) {}

    public function show(Request $request): View
    {
        return view('account.password', ['account' => $request->user(), 'locked' => $request->user()->email_verified_at !== null]);
    }

    public function send(Request $request): RedirectResponse
    {
        $email = $this->links->send($request->user(), $request->only(['email']));

        return back()->with('password_status', __('password.sent', ['email' => $email]));
    }

    public function forgot(): View
    {
        return view('account.forgot');
    }

    /** The same answer for every name, and the mail leaves after it, so neither the text nor the time tells whether an account exists. */
    public function email(Request $request): RedirectResponse
    {
        $login = (string) $request->validate(['login' => ['required', 'string', 'max:190']], [], __('password.fields'))['login'];
        $links = $this->links;
        defer(fn () => $links->forgot($login));

        return back()->with('password_status', __('password.forgot_sent'));
    }

    /** The page the e-mailed link opens; the address is signed and stops working once the password changes. */
    public function edit(string $locale, int $account, string $key): View
    {
        return view('account.reset', ['account' => $this->links->account($account, $key), 'action' => request()->fullUrl()]);
    }

    public function update(Request $request, string $locale, int $account, string $key): RedirectResponse
    {
        $row = $this->links->account($account, $key);
        $this->links->change($row, $request->only(['password', 'password_confirmation']));
        if ($request->user() instanceof Account && (int) $request->user()->id === (int) $row->id) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        $to = redirect()->route(Auth::check() ? 'home' : 'auth.login', ['locale' => $locale]);

        return $to->with('password_status', __('password.changed'))->withInput(['login' => $row->email]);
    }
}
