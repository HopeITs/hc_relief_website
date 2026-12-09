<?php

namespace App\Livewire\LegacyScoring;

use App\Services\LegacyScoring\ScoreArchive;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The archived desktop marks of one visit, read only. As a page (legacy-scores.show) it says when a visit has no archived marks; embedded
 * in the visit screen (T13: <livewire:legacy-scoring.visit-score :center="..." :visit="..." embedded />) it renders nothing then.
 */
class VisitScore extends Component
{
    #[Locked]
    public int $centerId;

    #[Locked]
    public int $visitId;

    #[Locked]
    public bool $embedded = false;

    public function mount(int $center, int $visit, bool $embedded = false): void
    {
        $this->centerId = $center;
        $this->visitId = $visit;
        $this->embedded = $embedded;
        app(ScoreArchive::class)->visit(auth()->user(), $center, $visit);
    }

    public function render()
    {
        $score = app(ScoreArchive::class)->visit(auth()->user(), $this->centerId, $this->visitId);
        $view = view('livewire.legacy-scoring.visit-score', ['score' => $score]);

        return $this->embedded ? $view : $view->layout('components.layouts.hc', ['title' => __('legacy-scoring.title')]);
    }
}
