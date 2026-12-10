<?php

namespace App\Livewire\Families;

use App\Livewire\Concerns\WithTable;
use App\Services\AccountAccess;
use App\Support\TableTools\TableQuery;
use App\Tables\FamiliesTable;
use Livewire\Component;

class Index extends Component
{
    use WithTable;

    protected $queryString = [
        'filters' => ['except' => []],
        'columns' => ['except' => []],
        'sort' => ['except' => null],
        'dir' => ['except' => 'asc'],
    ];

    public function mount(): void
    {
        abort_if(app(TableQuery::class)->centers(auth()->user(), app(FamiliesTable::class)) === [], 403);
        if (request()->routeIs('families.active')) {
            $this->filters['active'] ??= 'yes';
        }
    }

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
