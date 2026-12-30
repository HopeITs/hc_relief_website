<?php

namespace App\Livewire\Desk;

use App\Services\Desk\DeskFollows;
use App\Services\Desk\DeskStart;
use App\Services\Desk\DeskWidgets;
use App\Services\Entry\Drafts;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "My desk": the home page. A greeting line and "start here" (R24), then the widgets this account chose (or the defaults for its role)
 * in its own order and sizes. Every page and number of the program that the account can open is offered in the catalogue, and one record
 * can be followed; adding, removing, moving and sizing only changes the saved layout (account_desk_layouts), never any data.
 */
class Board extends Component
{
    #[Locked]
    public int $centerId = 0;

    public bool $editing = false;

    public bool $picking = false;

    public string $find = '';

    public function mount(int $center): void
    {
        $this->centerId = $center;
    }

    private function desk(): DeskWidgets
    {
        return app(DeskWidgets::class);
    }

    public function toggleEdit(): void
    {
        $this->editing = ! $this->editing;
        $this->picking = false;
    }

    public function openPicker(): void
    {
        $this->editing = true;
        $this->picking = true;
        $this->find = '';
    }

    public function closePicker(): void
    {
        $this->picking = false;
    }

    public function add(string $key): void
    {
        $this->desk()->put(auth()->user(), $this->centerId, $key);
    }

    public function remove(string $key): void
    {
        $this->desk()->take(auth()->user(), $this->centerId, $key);
    }

    public function resize(string $key): void
    {
        $this->desk()->resize(auth()->user(), $this->centerId, $key);
        $this->dispatch('desk-kept', key: $key, step: 0);
    }

    /** Drops a dragged card on another one: it takes that place and the cards between them move over. */
    public function place(string $key, string $target): void
    {
        $user = auth()->user();
        $layout = $this->desk()->layout($user, $this->centerId);
        [$from, $to] = [array_search($key, $layout, true), array_search($target, $layout, true)];
        if ($from === false || $to === false || $from === $to) {
            return;
        }
        array_splice($layout, $from, 1);
        array_splice($layout, $to, 0, [$key]);
        $this->desk()->save($user, $this->centerId, $layout);
    }

    public function move(string $key, int $step): void
    {
        $user = auth()->user();
        $layout = $this->desk()->layout($user, $this->centerId);
        $i = array_search($key, $layout, true);
        $j = $i === false ? false : $i + ($step < 0 ? -1 : 1);
        if ($i === false || $j < 0 || $j >= count($layout)) {
            return;
        }
        [$layout[$i], $layout[$j]] = [$layout[$j], $layout[$i]];
        $this->desk()->save($user, $this->centerId, $layout);
        $this->dispatch('desk-kept', key: $key, step: $j - $i);
    }

    public function resetLayout(): void
    {
        $this->desk()->reset(auth()->user());
        $this->picking = false;
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $desk = $this->desk();
        $layout = $desk->layout($user, $this->centerId);
        $available = $desk->usable($user, $this->centerId, $layout);
        $follows = app(DeskFollows::class);
        $widgets = [];
        foreach ($layout as $key) {
            $meta = $available[$key];
            $data = match ($meta['kind']) {
                'stat' => $desk->stat($key, $user, $this->centerId),
                'tasks' => $desk->tasks($user, $this->centerId),
                'stage' => $desk->stage($user, $this->centerId),
                'attention' => $desk->attention($user, $this->centerId),
                'week' => $desk->week($user, $this->centerId),
                'activity' => $desk->activity($user, $this->centerId),
                'partner_lists' => $desk->partnerLists($user, $this->centerId),
                'partner_share' => $desk->partnerShare($user, $this->centerId),
                'budgets' => $desk->budgets($user, $this->centerId),
                'forms' => $desk->forms($user, $this->centerId),
                'drafts' => app(Drafts::class)->of($user, $this->centerId),
                'follow' => $follows->data($user, $this->centerId, $key),
                default => null,
            };
            $widgets[] = ['key' => $key, 'meta' => $meta, 'data' => $data];
        }
        // The catalogue, grouped, without what is already on the desk.
        $catalogue = [];
        foreach ($available as $key => $meta) {
            if (! in_array($key, $layout, true)) {
                $catalogue[$meta['group']][$key] = $meta;
            }
        }

        $start = app(DeskStart::class);

        return view('livewire.desk.board', [
            'start' => $start->tasks($desk->tasks($user, $this->centerId)),
            'dates' => $start->dates($user, $this->centerId),
            'canFollow' => $follows->may($user, $this->centerId),
            'found' => $this->picking ? array_filter(array_map(fn ($rows) => array_diff_key($rows, array_flip($layout)), $follows->search($user, $this->centerId, $this->find))) : [],
            'widgets' => $widgets,
            'catalogue' => $catalogue,
            'buckets' => $desk->buckets($user, $this->centerId),
            'partnerLists' => isset($available['partner_lists']) ? count($desk->partnerLists($user, $this->centerId)) : 0,
            'isDefault' => ! DB::table('account_desk_layouts')->where('account_id', $user->id)->whereNotNull('widgets')->exists(),
        ]);
    }
}
