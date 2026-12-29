<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\WithSummary;
use App\Livewire\Concerns\WithTable;
use App\Services\AccountAccess;
use App\Services\People\PeopleTable;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Livewire\Component;

class Index extends Component
{
    use WithSummary;
    use WithTable;

    protected function tableDefinition(): string
    {
        return PeopleTable::class;
    }

    public function render()
    {
        $canAdd = app(AccountAccess::class)->centers(auth()->user(), 'people.manage')->isNotEmpty();

        $locale = app()->getLocale();
        $families = Route::has('families.show');
        // Names open the person's file and family codes the family file; every other cell is the column's plain text.
        $cell = function ($column, $row) use ($locale, $families) {
            if ($column->key === 'name') {
                $url = route('people.show', ['locale' => $locale, 'center' => $row->center, 'person' => $row->id]);

                return new HtmlString('<a class="row-link" href="'.e($url).'">'.e($row->name ?: '#'.$row->id).'</a>');
            }
            if ($column->key === 'family_code' && $row->family_code !== null && $families) {
                $url = route('families.show', ['locale' => $locale, 'center' => $row->center, 'family' => $row->family_id]);

                return new HtmlString('<a class="row-link ltr" href="'.e($url).'">'.e($row->family_code).'</a>');
            }

            return null;
        };

        $data = $this->table();

        return view('livewire.people.index', $data + ['canAdd' => $canAdd, 'cell' => $cell, 'summary' => $this->shape === 'summary' ? $this->summary($data['table']) : null])
            ->layout('components.layouts.hc', ['title' => __('people.title')]);
    }
}
