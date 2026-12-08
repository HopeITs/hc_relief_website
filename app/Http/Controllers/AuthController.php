<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Services\AuthenticateAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request, AuthenticateAccount $authenticate): RedirectResponse
    {
        $data = $request->validated();
        $account = $authenticate->attempt($data['login'], $data['password']);
        if ($account === null) {
            return back()->withErrors(['login' => __('hc.login_error')])->withInput($request->only('login', 'remember'));
        }
        Auth::login($account, ! empty($data['remember']));
        $request->session()->regenerate();

        // Never trust an intended URL from a previous session.
        return redirect()->route('home', ['locale' => app()->getLocale()]);
    }

    public function logout(Request $request, AccountAuditTrail $audit): RedirectResponse
    {
        $account = $request->user();
        if ($account instanceof Account) {
            $audit->record($account->id, 'logout.succeeded', 'succeeded', subjectType: 'account', subjectId: $account->id);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login', ['locale' => app()->getLocale()]);
    }
}
