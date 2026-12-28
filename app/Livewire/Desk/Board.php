<?php

namespace App\Livewire\Desk;

use App\Services\Desk\DeskWidgets;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "My desk": the home page. A fixed greeting line, then the widgets this account chose (or the defaults for its role) in its own order.
 * Every page and number of the program that the account can open is offered in the catalogue; adding, removing and moving only
 * changes the saved list (account_desk_layouts), never any data.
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
        $user = auth()->user();
        abort_unless(isset($this->desk()->available($user, $this->centerId)[$key]), 422);
        $layout = $this->desk()->layout($user, $this->centerId);
        if (! in_array($key, $layout, true)) {
            $this->desk()->save($user, $this->centerId, [...$layout, $key]);
        }
    }

    public function remove(string $key): void
    {
        $user = auth()->user();
        $this->desk()->save($user, $this->centerId, array_values(array_filter($this->desk()->layout($user, $this->centerId), fn ($k) => $k !== $key)));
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
        $available = $desk->available($user, $this->centerId);
        $layout = $desk->layout($user, $this->centerId);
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

        return view('livewire.desk.board', [
            'widgets' => $widgets,
            'catalogue' => $catalogue,
            'buckets' => $desk->buckets($user, $this->centerId),
            'partnerLists' => isset($available['partner_lists']) ? count($desk->partnerLists($user, $this->centerId)) : 0,
            'isDefault' => ! DB::table('account_desk_layouts')->where('account_id', $user->id)->whereNotNull('widgets')->exists(),
        ]);
    }
}
