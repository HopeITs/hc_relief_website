<?php

namespace App\Livewire\Attachments;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Schema v5: the one place listing every attachment the account may read in a center, with filters, and adding a
 * file to any record. Each section's own button (x-attachments.button) opens the same drawer for its record.
 */
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'center')]
    public int $centerId = 0;

    #[Url]
    public string $owner = '';

    #[Url]
    public string $category = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $centers = $this->centers();
        abort_if($centers->isEmpty(), 403);
        if (! $centers->contains('id', $this->centerId)) {
            $this->centerId = (int) $centers->first()->id;
        }
    }

    private function centers(): mixed
    {
        AccountAccess::forget();

        return app(AccountAccess::class)->anyCenters(auth()->user());
    }

    public function updated(string $name): void
    {
        if ($name === 'centerId') {
            abort_unless($this->centers()->contains('id', $this->centerId), 403);
        }
        foreach (['from', 'to'] as $date) {
            if ($this->{$date} !== '' && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $this->{$date}) !== 1) {
                $this->{$date} = '';
            }
        }
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('owner', 'category', 'search', 'from', 'to');
        $this->resetPage();
    }

    #[On('attachments-changed')]
    public function refreshList(): void
    {
        // re-render: counts and rows changed in the drawer
    }

    /** The record's own page, when that screen exists. */
    public static function recordUrl(string $owner, int $center, int $id): ?string
    {
        $locale = app()->getLocale();

        return match ($owner) {
            'family' => Route::has('families.show') ? route('families.show', ['locale' => $locale, 'center' => $center, 'family' => $id]) : null,
            'person' => Route::has('people.show') ? route('people.show', ['locale' => $locale, 'center' => $center, 'person' => $id]) : null,
            'visit' => route('visits.show', ['locale' => $locale, 'center' => $center, 'visit' => $id]),
            default => null,
        };
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $store = app(AttachmentStore::class);
        abort_unless($this->centers()->contains('id', $this->centerId), 403);
        $rows = $store->browse($user, $this->centerId, ['owner' => $this->owner, 'category' => $this->category, 'search' => $this->search, 'from' => $this->from, 'to' => $this->to])
            ->paginate(25);
        $labels = [];
        foreach ($rows as $row) {
            $row->owner_kind = AttachmentStore::ownerOf($row);
            $row->owner_id = (int) $row->{AttachmentStore::OWNERS[$row->owner_kind]['column']};
            $labels[$row->owner_kind][] = $row->owner_id;
        }
        foreach ($labels as $kind => $ids) {
            $labels[$kind] = AttachmentStore::labels($kind, $ids);
        }

        return view('livewire.attachments.index', [
            'rows' => $rows,
            'labels' => $labels,
            'centers' => $this->centers(),
            'owners' => $store->visibleOwners($user, $this->centerId),
            'canAdd' => $store->manageableOwners($user, $this->centerId) !== [],
            'categories' => $store->categories($this->owner !== '' ? $this->owner : null),
        ])->layout('components.layouts.hc', ['title' => __('attachments.page_title')]);
    }
}
