<?php

namespace App\Http\Controllers;

use App\Models\Center;
use App\Services\Desk\DeskCards;
use App\Services\Desk\HomeFacts;
use App\Support\CenterContext;
use Illuminate\View\View;

/** Home: "My desk" (the work waiting for this account, T26) and the center summary. */
class HomeController
{
    public function __invoke(HomeFacts $facts, CenterContext $context, DeskCards $desk): View
    {
        $center = Center::find($context->current());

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
