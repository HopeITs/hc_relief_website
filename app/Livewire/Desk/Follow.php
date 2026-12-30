<?php

namespace App\Livewire\Desk;

use App\Services\Desk\DeskFollows;
use App\Services\Desk\DeskWidgets;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The button on the page of a family, a partner, a distribution or a budget that puts it on "my desk" and takes it off (R24). */
class Follow extends Component
{
    #[Locked]
    public string $key = '';

    #[Locked]
    public int $centerId = 0;

    public function mount(string $record, int $center): void
    {
        $this->key = $record;
        $this->centerId = $center;
    }

    private function on(): bool
    {
        return in_array($this->key, app(DeskWidgets::class)->layout(auth()->user(), $this->centerId), true);
    }

    public function toggle(): void
    {
        $this->on() ? app(DeskWidgets::class)->take(auth()->user(), $this->centerId, $this->key) : app(DeskWidgets::class)->put(auth()->user(), $this->centerId, $this->key);
    }

    public function render(): mixed
    {
        return view('livewire.desk.follow', ['on' => $this->on(), 'may' => app(DeskFollows::class)->cards(auth()->user(), $this->centerId, [$this->key]) !== []]);
    }
}
