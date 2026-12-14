<?php

namespace App\Http\Controllers;

use App\Services\Distributions\Contents\Needs;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** GET /{locale}/distributions/{center}/needs/{distribution}/export?format=xlsx|pdf&list= — the checks are the service's. */
class NeedsExportController extends Controller
{
    public function __invoke(Request $request, string $locale, int $center, int $distribution, Needs $needs): StreamedResponse
    {
        $list = $request->query('list');

        return $needs->export($request->user(), $center, $distribution, is_numeric($list) ? (int) $list : null, (string) $request->query('format', 'xlsx'));
    }
}
