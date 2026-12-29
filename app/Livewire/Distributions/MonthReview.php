<?php

namespace App\Livewire\Distributions;

use App\Services\Payouts\MonthReview as Review;
use App\Services\Payouts\PayoutLists;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/** R18: what changed since each partner's last closed list, above the lists of a distribution. The rules live in the MonthReview service. */
class MonthReview extends Component
{
    use WithPagination;

    private const PER_PAGE = 25;

    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $distributionId = 0;

    public string $group = '';

    public string $list = '';

    /** Family ids ticked. */
    public array $picked = [];

    public string $notice = '';

    public function mount(int $center, int $distribution): void
    {
        $this->centerId = $center;
        $this->distributionId = $distribution;
    }

    #[On('lists-changed')]
    public function listsChanged(): void
    {
        $this->picked = [];
    }

    public function openGroup(string $group): void
    {
        abort_unless(in_array($group, Review::GROUPS, true), 422);
        $this->group = $group;
        $this->clear();
    }

    public function updatedList(): void
    {
        $this->clear();
    }

    public function clear(): void
    {
        $this->picked = [];
        $this->notice = '';
        $this->resetPage('changes');
    }

    /** @param list<int> $ids */
    public function pickAll(array $ids): void
    {
        $this->picked = array_map('strval', array_slice(array_map('intval', $ids), 0, 5000));
    }

    public function review(): void
    {
        $n = app(Review::class)->review(auth()->user(), $this->centerId, $this->distributionId, $this->picked);
        $this->picked = [];
        $this->notice = __('review.done', ['count' => number_format($n)]);
    }

    public function skip(): void
    {
        $r = app(Review::class)->skip(auth()->user(), $this->centerId, $this->distributionId, $this->picked);
        $this->picked = [];
        $this->notice = __('review.skipped_done', ['count' => number_format($r['done'])]).($r['refused'] === null ? '' : ' '.$r['refused']);
        $this->dispatch('names-changed');
    }

    public function putBack(int $family): void
    {
        try {
            app(PayoutLists::class)->putBack(auth()->user(), $this->centerId, $this->distributionId, $family);
            $this->notice = __('review.back_done');
        } catch (ValidationException $e) {
            $this->notice = (string) collect($e->errors())->flatten()->first();
        }
        $this->dispatch('names-changed');
    }

    public function render(): mixed
    {
        $r = app(Review::class)->of(auth()->user(), $this->centerId, $this->distributionId);
        $counts = collect(Review::GROUPS)->mapWithKeys(fn ($g) => [$g => $r['families']->filter(fn ($f) => in_array($g, $f->groups, true))->count()]);
        $shown = $r['compared'] ? Review::GROUPS : ['attention', 'skipped'];
        $r['cash'] || $shown = array_values(array_diff($shown, ['amount']));
        if (! in_array($this->group, $shown, true)) {
            $this->group = collect($shown)->first(fn ($g) => $counts[$g] > 0) ?? $shown[0];
        }
        $in = $r['families']->filter(fn ($f) => in_array($this->group, $f->groups, true) && ($this->list === '' || $f->list === (int) $this->list))->values();
        $page = max(1, min((int) $this->getPage('changes'), (int) ceil(max(1, $in->count()) / self::PER_PAGE)));

        return view('livewire.distributions.month-review', ['r' => $r, 'counts' => $counts, 'shown' => $shown,
            'rows' => new LengthAwarePaginator($in->forPage($page, self::PER_PAGE), $in->count(), self::PER_PAGE, $page, ['pageName' => 'changes']),
            // What may be ticked: reviewing needs nothing else, taking off needs an open draft.
            'pickable' => $this->group === 'skipped' || ! ($r['can_review'] || ($r['can_skip'] && $this->group !== 'left')) ? [] : $in->filter(fn ($f) => $f->open)->pluck('id')->all(),
        ]);
    }
}
