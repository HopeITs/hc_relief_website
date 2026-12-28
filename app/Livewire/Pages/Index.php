<?php

namespace App\Livewire\Pages;

use App\Support\Navigation;
use Livewire\Component;

/** R06: everything the account may open, in the order of the menu, with a pin that puts a page at the top of the menu. */
class Index extends Component
{
    public function togglePin(string $key): void
    {
        Navigation::togglePin(auth()->user(), $key);
        $this->dispatch('pins-changed');
    }

    public function render(): mixed
    {
        $user = auth()->user();

        return view('livewire.pages.index', ['groups' => Navigation::for($user), 'pins' => Navigation::pins($user)])
            ->layout('components.layouts.hc', ['title' => __('hc.nav_all_pages')]);
    }
}
