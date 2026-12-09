<?php

namespace App\Http\Controllers;

use App\Services\AccountAuditTrail;
use App\Services\Payouts\PayoutReceipts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** T17: the A4 sign-off sheet of a partner's list (desktop signature list print). Reads through PayoutReceipts, so permissions and center scope are the service's. */
class PayoutPrintController extends Controller
{
    public function __invoke(Request $request, string $locale, int $center, int $partner, PayoutReceipts $receipts, AccountAuditTrail $audit): View
    {
        $user = $request->user();
        $header = $receipts->header($user, $center, $partner);
        $rows = $receipts->all($user, $center, $partner);
        $audit->record($user->id, 'payouts.printed', 'succeeded', $center, 'distribution_partners', $partner, AccountAuditTrail::changes([], ['rows' => $rows->count()]));

        return view('payouts.print', ['h' => $header, 'rows' => $rows, 'by' => $user->name]);
    }
}
