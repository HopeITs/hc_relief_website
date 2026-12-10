<?php

namespace App\Http\Controllers;

use App\Services\Reports\Finance\PayoutExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** T20: GET /{locale}/reports/finance/export?center=&distribution=|year= — the workbook of approved payout lists. Checks are the service's. */
class FinanceExportController extends Controller
{
    public function __invoke(Request $request, string $locale, PayoutExport $export): StreamedResponse
    {
        return $export->download($request->user(), $request->integer('center'), $request->only(['distribution', 'year', 'month', 'partner', 'lists', 'rows', 'all']), (string) $request->query('format', 'xlsx'));
    }
}
