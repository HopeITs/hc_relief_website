<?php

namespace App\Livewire\Families;

use App\Livewire\Concerns\WithTable;
use App\Services\AccountAccess;
use App\Tables\FamiliesTable;
use Livewire\Component;

class Index extends Component
{
    use WithTable;

    protected function tableDefinition(): string
    {
        return FamiliesTable::class;
    }

    public function render()
    {
        return view('livewire.families.index', $this->table() + ['canCreate' => app(AccountAccess::class)->centers(auth()->user(), 'families.manage')->isNotEmpty()])
            ->layout('components.layouts.hc', ['title' => __('family-ui.title')]);
    }
}
