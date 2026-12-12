<?php

namespace App\Http\Controllers;

use App\Services\Budgets\Budgets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** GET /{locale}/budgets/{center}/{budget}/export?format=xlsx|pdf — the checks are the service's. */
class BudgetExportController extends Controller
{
    public function __invoke(Request $request, string $locale, int $center, int $budget, Budgets $budgets): StreamedResponse
    {
        return $budgets->export($request->user(), $center, $budget, (string) $request->query('format', 'xlsx'));
    }
}
