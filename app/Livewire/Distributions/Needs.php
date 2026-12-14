<?php

namespace App\Livewire\Distributions;

use App\Services\Distributions\Contents\Needs as NeedsSheet;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Schema v9: the needs sheet of one in-kind distribution. */
class Needs extends Component
{
    #[Locked]
    public int $centerId;

    #[Locked]
    public int $distributionId;

    #[Url(except: '')]
    public string $list = '';

    public function mount(int $center, int $distribution): void
    {
        $this->centerId = $center;
        $this->distributionId = $distribution;
        app(NeedsSheet::class)->of(auth()->user(), $center, $distribution);
    }

    public function render(): mixed
    {
        $service = app(NeedsSheet::class);
        $data = $service->of(auth()->user(), $this->centerId, $this->distributionId, is_numeric($this->list) ? (int) $this->list : null);

        return view('livewire.distributions.needs', ['chosen' => $data['list'], 'canExport' => $service->canExport(auth()->user(), $this->centerId)] + Arr::except($data, ['list']))
            ->layout('components.layouts.hc', ['title' => __('catalogue.needs_title')]);
    }
}
