<?php

namespace App\Http\Controllers;

use App\Services\AccountAccess;
use App\Services\FamilyCards\FamilyCards;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The printable receipt cards: of one family, or of all the active families of a partner. `paper` is a4 (several to a sheet) or card (one to a page of the card's size). */
class FamilyCardController extends Controller
{
    /** GET /{locale}/families/{center}/{family}/card[?year=&paper=&note=] */
    public function __invoke(Request $request, string $locale, int $center, int $family, FamilyCards $cards): View
    {
        $options = $this->options($request, 'card');
        $card = $cards->card($request->user(), $center, $family, $options['year'], $locale);

        return view('families.cards', $options + ['cards' => [$card], 'pages' => null, 'centers' => null, 'links' => null, 'center' => $center, 'link' => 0]);
    }

    /** GET /{locale}/families/cards[?center=&link=&year=&paper=&note=&page=], or ?families=1,2,3 for the ones ticked in the list */
    public function partner(Request $request, string $locale, FamilyCards $cards, AccountAccess $access): View
    {
        $centers = $access->centers($request->user(), 'families.view');
        abort_if($centers->isEmpty(), 403);
        $center = $request->has('center') ? $request->integer('center') : $centers->first()->id;
        abort_unless($centers->contains('id', $center), 403);
        $options = $this->options($request, 'a4');
        if ($request->has('families')) {
            $ids = is_string($request->query('families')) ? array_map('intval', array_filter(explode(',', $request->query('families')), 'ctype_digit')) : [];
            [$pages, $left] = $cards->pickedCards($request->user(), $center, $ids, $options['year'], $locale);

            return view('families.cards', $options + ['cards' => $pages->items(), 'pages' => $pages, 'centers' => null, 'links' => null, 'center' => $center, 'link' => 1, 'picked' => implode(',', $ids), 'left' => $left, 'many' => count($ids) > FamilyCards::PICKED]);
        }
        $links = $cards->links($request->user(), $center);
        // The partner of another center stays in the form after the center is changed: ask again instead of failing.
        $link = $links->contains('id', $request->integer('link')) ? $request->integer('link') : 0;
        $pages = $link > 0 ? $cards->partnerCards($request->user(), $center, $link, $options['year'], $locale) : null;

        return view('families.cards', $options + ['cards' => $pages?->items() ?? [], 'pages' => $pages, 'centers' => $centers, 'links' => $links, 'center' => $center, 'link' => $link]);
    }

    /** @return array{year: int, paper: string, note: string} */
    private function options(Request $request, string $paper): array
    {
        $year = $request->integer('year');

        return ['year' => $year >= 2020 && $year <= 2100 ? $year : FamilyCards::defaultYear(),
            'paper' => in_array($request->query('paper'), ['a4', 'card'], true) ? $request->query('paper') : $paper,
            'note' => is_string($request->query('note')) ? mb_substr(trim($request->query('note')), 0, 90) : ''];
    }
}
