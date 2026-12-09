<?php

namespace App\Http\Controllers;

use App\Services\Reports\Operations\OperationsExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** T24: GET /{locale}/reports/export/{report}?center=&format=&… — the file of an operations report. Checks are the service's. */
class OperationsExportController extends Controller
{
    public function __invoke(Request $request, string $locale, string $report, OperationsExport $export): StreamedResponse
    {
        return $export->download($request->user(), $request->integer('center'), $report, $request->query(), (string) $request->query('format', 'xlsx'));
    }
}
