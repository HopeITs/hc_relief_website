<?php

namespace Tests\Support;

use App\Livewire\Concerns\WithTable;
use Livewire\Component;

class FamilyListComponent extends Component
{
    use WithTable;

    protected function tableDefinition(): string
    {
        return FamilyListFixture::class;
    }

    public function render()
    {
        return view('tests::table-fixture', $this->table());
    }
}
