<?php

namespace App\Http\Controllers;

use App\Models\Center;
use App\Support\CenterContext;
use Illuminate\View\View;

/** Home: "My desk" (the widgets this account chose, see App\Livewire\Desk\Board). Partner staff get their partner's lists on the same page. */
class HomeController
{
    public function __invoke(CenterContext $context): View
    {
        return view('home', ['centerId' => Center::find($context->current())?->id]);
    }
}
