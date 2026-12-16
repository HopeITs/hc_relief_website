<?php

namespace App\Http\Controllers;

use App\Models\Center;
use App\Services\Desk\DeskCards;
use App\Services\Desk\HomeFacts;
use App\Services\Payouts\PartnerScope;
use App\Support\CenterContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Home: "My desk" (the work waiting for this account, T26) and the center summary. */
class HomeController
{
    public function __invoke(HomeFacts $facts, CenterContext $context, DeskCards $desk): View|RedirectResponse
    {
        $center = Center::find($context->current());
        // Partner staff have no desk: their work is the payout lists of their own partners.
        if ($center !== null && app(PartnerScope::class)->restricted(auth()->user(), $center->id)) {
            return redirect()->route('distribution-lists.index', ['locale' => app()->getLocale()]);
        }

        return view('home', [
            'center' => $center === null ? null : (app()->getLocale() === 'en' ? $center->name_en : $center->name_ar),
            'counts' => $facts->counts(),
            'programs' => $facts->programs(),
            'desk' => $center === null ? [] : $desk->for(auth()->user(), $center->id),
            'waiting' => $center === null ? [] : $desk->waiting(auth()->user(), $center->id),
            'appointments' => $center === null ? collect() : $desk->appointments(auth()->user(), $center->id),
            'centerId' => $center?->id,
        ]);
    }
}
