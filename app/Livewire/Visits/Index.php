<?php

namespace App\Livewire\Visits;

use App\Livewire\Concerns\WithTable;
use App\Tables\VisitsTable;
use Livewire\Component;

class Index extends Component
{
    use WithTable;

    protected function tableDefinition(): string
    {
        return VisitsTable::class;
    }

    public function render()
    {
        return view('livewire.visits.index', $this->table())->layout('components.layouts.hc', ['title' => __('visits.title')]);
    }
}
