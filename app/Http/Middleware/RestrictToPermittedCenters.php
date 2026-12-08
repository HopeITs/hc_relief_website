<?php

namespace App\Http\Middleware;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Support\CenterContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every center model read in this request is limited to the centers where the account holds a grant. */
final class RestrictToPermittedCenters
{
    public function __construct(private AccountAccess $access, private CenterContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        $ids = $account instanceof Account ? $this->access->anyCenters($account)->pluck('id')->all() : [];
        $chosen = (int) $request->session()->get('center_id', 0);
        $this->context->restrictTo($ids, in_array($chosen, $ids, true) ? $chosen : null);

        return $next($request);
    }
}
