<?php

namespace App\Http\Controllers;

use App\Models\Center;
use App\Services\Desk\HomeFacts;
use App\Support\CenterContext;
use Illuminate\View\View;

/** Home: the center summary. M4 turns it into "My desk", as in Micro Projects. */
class HomeController
{
    public function __invoke(HomeFacts $facts, CenterContext $context): View
    {
        $center = Center::find($context->current());

        return view('home', [
            'center' => $center === null ? null : (app()->getLocale() === 'en' ? $center->name_en : $center->name_ar),
            'counts' => $facts->counts(),
            'programs' => $facts->programs(),
        ]);
    }
}
