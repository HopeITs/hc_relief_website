<?php

namespace App\Http\Controllers;

use App\Services\FamilyCards\FamilyCards;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** GET /{locale}/families/{center}/{family}/card[?n=]: the printable receipt card (front: QR, back: distributions). */
class FamilyCardController extends Controller
{
    public function __invoke(Request $request, string $locale, int $center, int $family, FamilyCards $cards): View
    {
        $n = $request->query('n');
        $count = is_numeric($n) ? max(1, min(60, (int) $n)) : null;
        $card = $cards->card($request->user(), $center, $family, $count, $locale);

        return view('families.card', ['c' => $card, 'center' => $center, 'family' => $family]);
    }
}
