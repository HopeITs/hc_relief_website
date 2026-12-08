<?php

namespace App\Http\Middleware;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A signed-in account that was disabled, or holds no grant in any center, is signed out at its next request. */
final class RequireCurrentAccount
{
    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        if (! $account instanceof Account || ! $this->access->active($account) || $this->access->anyCenters($account)->isEmpty()) {
            if ($account instanceof Account) {
                $this->audit->record($account->id, 'access.denied', 'denied');
            }
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403);
        }

        return $next($request);
    }
}
