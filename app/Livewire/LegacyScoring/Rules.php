<?php

namespace App\Livewire\LegacyScoring;

use App\Services\LegacyScoring\ScoreArchive;
use Livewire\Component;

/** The archived desktop weight tables, read only, one card per table. */
class Rules extends Component
{
    public function mount(): void
    {
        app(ScoreArchive::class)->rules(auth()->user());
    }

    public function render()
    {
        return view('livewire.legacy-scoring.rules', ['groups' => app(ScoreArchive::class)->rules(auth()->user())])
            ->layout('components.layouts.hc', ['title' => __('legacy-scoring.rules_title')]);
    }
}
