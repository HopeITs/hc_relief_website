<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** T25: GET /{locale}/admin/audit/export?center=&format=&… — the file of the log the screen shows. Checks are the service's. */
class AuditExportController extends Controller
{
    public function __invoke(Request $request, string $locale, AuditLog $log): StreamedResponse
    {
        $f = $request->only(['source', 'from', 'to', 'module', 'outcome', 'account', 'q']);
        $f = array_map(fn ($v) => is_string($v) ? $v : '', $f);

        return $log->download($request->user(), $request->integer('center'), $f, (string) $request->query('format', 'xlsx'));
    }
}
