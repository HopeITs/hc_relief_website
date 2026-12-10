<?php

namespace App\Http\Controllers;

use App\Services\Exports\RecordExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** GET /{locale}/records/{type}/{center}/{id}/export?format=xlsx|pdf — the file of one family or person. Checks are the service's. */
class RecordExportController extends Controller
{
    public function __invoke(Request $request, string $locale, string $type, int $center, int $id, RecordExport $export): StreamedResponse
    {
        return $export->download($request->user(), $type, $center, $id, (string) $request->query('format', 'xlsx'));
    }
}
