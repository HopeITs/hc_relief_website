<?php

namespace App\Livewire\Desk;

use App\Livewire\Concerns\WithTable;
use App\Support\TableTools\TableQuery;
use App\Tables\AidHistoryTable;
use Livewire\Component;

/** T26: every recorded receipt (read only). Rules, columns and filters are in AidHistoryTable. */
class AidHistory extends Component
{
    use WithTable;

    public function mount(): void
    {
        abort_if(app(TableQuery::class)->centers(auth()->user(), app(AidHistoryTable::class)) === [], 403);
    }

    protected function tableDefinition(): string
    {
        return AidHistoryTable::class;
    }

    public function render(): mixed
    {
        return view('livewire.desk.aid', $this->table())->layout('components.layouts.hc', ['title' => __('desk.aid.title')]);
    }
}
