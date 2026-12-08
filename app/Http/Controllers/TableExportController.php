<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Exports\TableExporter;
use App\Support\TableTools\ExportSnapshot;
use App\Support\TableTools\TableRegistry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** GET /{locale}/exports/{list}?snapshot=…&format=xlsx|csv — the file of a registered list, from a single-use ExportSnapshot. */
final class TableExportController extends Controller
{
    public function __invoke(Request $request, string $locale, string $list, TableExporter $exporter): StreamedResponse
    {
        $definition = TableRegistry::get($list) ?? abort(404);
        $state = ExportSnapshot::pull($request, $list);

        return $exporter->download($request->user(), $definition, $state, (string) $request->query('format', 'xlsx'));
    }
}
