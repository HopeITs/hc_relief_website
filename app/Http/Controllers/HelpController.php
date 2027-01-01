<?php

namespace App\Http\Controllers;

use App\Support\Guide;
use App\Support\Help;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The guide (the desktop beside the site) with the support contact; opening it, or closing the home notice, ends the notice for this account. */
class HelpController
{
    public function show(): View
    {
        Help::markSeen((int) auth()->id());

        return view('help', ['guide' => Guide::for(auth()->user()), 'email' => Help::supportEmail()]);
    }

    public function dismiss(): RedirectResponse
    {
        Help::markSeen((int) auth()->id());

        return back();
    }
}
