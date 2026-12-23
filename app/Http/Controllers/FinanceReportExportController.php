<?php

namespace App\Http\Controllers;

use App\Services\Reports\Finance\FinanceReportExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** GET /{locale}/reports/finance/summary?center=&by=&then=&…&format=xlsx|csv|pdf — the finance report itself. Checks are the service's. */
class FinanceReportExportController extends Controller
{
    public function __invoke(Request $request, string $locale, FinanceReportExport $export): StreamedResponse
    {
        return $export->download($request->user(), $request->integer('center'), $request->query(), (string) $request->query('format', 'xlsx'));
    }
}
