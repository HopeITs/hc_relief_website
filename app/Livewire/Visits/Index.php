<?php

namespace App\Livewire\Visits;

use App\Livewire\Concerns\WithTable;
use App\Services\AccountAccess;
use App\Support\DataScope;
use App\Support\FamilyCodes;
use App\Tables\VisitsTable;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Index extends Component
{
    use WithTable;

    /** The code of the family a new visit is for (typed with or without its city letter). */
    public string $newFamily = '';

    /** The window of a new visit is open. */
    #[Locked]
    public bool $adding = false;

    protected function tableDefinition(): string
    {
        return VisitsTable::class;
    }

    public function openNew(): void
    {
        abort_unless(app(AccountAccess::class)->centers(auth()->user(), 'visits.manage')->isNotEmpty(), 403);
        $this->resetErrorBag('newFamily');
        $this->newFamily = '';
        $this->adding = true;
    }

    public function close(): void
    {
        $this->adding = false;
    }

    /** A visit can start from the agenda, not only from a family's file: type the family code and go to the form. */
    public function startVisit(string $route = 'visits.create'): void
    {
        abort_unless(in_array($route, ['visits.create', 'entry.family'], true), 404);
        $this->resetErrorBag('newFamily');
        foreach (app(AccountAccess::class)->centers(auth()->user(), 'visits.manage') as $center) {
            $family = FamilyCodes::resolve((int) $center->id, $this->newFamily);
            if ($family !== null) {
                $this->redirectRoute($route, ['locale' => app()->getLocale(), 'center' => $center->id, 'family' => $family]);

                return;
            }
        }
        $hidden = app(AccountAccess::class)->centers(auth()->user(), 'visits.manage')->contains(fn ($c) => DataScope::everything(fn () => FamilyCodes::resolve((int) $c->id, $this->newFamily)) !== null);
        $this->adding = true; // the message stands in the window
        $this->addError('newFamily', $hidden ? __('scope.family_registered') : __('visits.family_not_found'));
    }

    /** The visit already took place: straight to the entry page, with its questions and the members. */
    public function startEntry(): void
    {
        $this->startVisit('entry.family');
    }

    public function render()
    {
        return view('livewire.visits.index', $this->table() + ['canAdd' => app(AccountAccess::class)->centers(auth()->user(), 'visits.manage')->isNotEmpty()])
            ->layout('components.layouts.hc', ['title' => __('visits.title')]);
    }
}
