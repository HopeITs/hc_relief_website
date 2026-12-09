<?php

namespace App\Livewire\Desk;

use App\Livewire\Concerns\WithTable;
use App\Support\TableTools\TableQuery;
use App\Tables\ActiveFamiliesTable;
use Livewire\Component;

/** T26: families funded now (read only). Rules, columns and filters are in ActiveFamiliesTable. */
class Active extends Component
{
    use WithTable;

    public function mount(): void
    {
        abort_if(app(TableQuery::class)->centers(auth()->user(), app(ActiveFamiliesTable::class)) === [], 403);
    }

    protected function tableDefinition(): string
    {
        return ActiveFamiliesTable::class;
    }

    public function render(): mixed
    {
        return view('livewire.desk.active', $this->table())->layout('components.layouts.hc', ['title' => __('desk.active.title')]);
    }
}
