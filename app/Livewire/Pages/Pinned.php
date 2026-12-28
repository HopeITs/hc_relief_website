<?php

namespace App\Livewire\Pages;

use App\Support\Navigation;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The pinned pages at the top of the menu; drawn again when a pin changes. */
class Pinned extends Component
{
    /** The page that was open when the menu was drawn (a later request is Livewire's own address). */
    #[Locked]
    public ?string $here = null;

    public function mount(): void
    {
        $this->here = collect(Navigation::for(auth()->user()))->flatten(1)->firstWhere('current', true)['key'] ?? null;
    }

    #[On('pins-changed')]
    public function render(): mixed
    {
        $user = auth()->user();
        $items = collect(Navigation::for($user))->flatten(1)->keyBy('key');

        return view('livewire.pages.pinned', ['items' => collect(Navigation::pins($user))->map(fn ($key) => $items->get($key))->filter()
            ->map(fn ($item) => ['current' => $item['key'] === $this->here] + $item)->values()->all()]);
    }
}
