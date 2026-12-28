<?php

namespace App\Livewire\Search;

use App\Livewire\Concerns\WithTable;
use App\Services\People\PeopleTable;
use App\Support\TableTools\TableQuery;
use App\Tables\DistributionsTable;
use App\Tables\FamiliesTable;
use App\Tables\PartnersTable;
use App\Tables\VisitsTable;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * T22: the unified search. One search box and one tab per record kind (families, people, visits, partners, distributions); each tab is the
 * list of that kind, so its columns, filters (including eligibility for families), sort and Excel/CSV export are the list's own, and every
 * capability and center check is the list's (TableQuery). A tab the account may not read is not offered and is refused if requested.
 */
class Index extends Component
{
    use WithTable;

    public const SCOPES = [
        'families' => FamiliesTable::class,
        'people' => PeopleTable::class,
        'visits' => VisitsTable::class,
        'partners' => PartnersTable::class,
        'distributions' => DistributionsTable::class,
    ];

    #[Url]
    public string $scope = 'families';

    /** @var array{text?: string, tabs?: array<string, int>} the numbers on the tabs: they follow the typed text, not the filters */
    #[Locked]
    public array $counted = [];

    /** @return list<string> the tabs the account may open */
    private function allowed(): array
    {
        $user = auth()->user();

        return array_values(array_filter(array_keys(self::SCOPES), fn ($s) => app(TableQuery::class)->centers($user, app(self::SCOPES[$s])) !== []));
    }

    public function mount(): void
    {
        $allowed = $this->allowed();
        abort_if($allowed === [], 403);
        $this->scope = in_array($this->scope, $allowed, true) ? $this->scope : $allowed[0];
    }

    protected function tableDefinition(): string
    {
        return self::SCOPES[$this->scope] ?? self::SCOPES['families'];
    }

    public function openScope(string $scope): void
    {
        abort_unless(in_array($scope, $this->allowed(), true), 403);
        $this->scope = $scope;
        $this->reset('filters', 'sort', 'dir', 'columns', 'exportError');
        $this->resetPage();
    }

    /** The cell links of each tab. */
    private function cells(): \Closure
    {
        $locale = app()->getLocale();
        $link = fn (string $url, string $text, string $class = '') => new HtmlString('<a class="row-link '.$class.'" href="'.e($url).'">'.e($text).'</a>');

        return match ($this->scope) {
            'families' => fn ($c, $r) => $c->key === 'code' ? $link(route('families.show', ['locale' => $locale, 'center' => $r->center_id, 'family' => $r->id]), (string) $r->code, 'ltr') : null,
            'people' => fn ($c, $r) => $c->key === 'name' ? $link(route('people.show', ['locale' => $locale, 'center' => $r->center, 'person' => $r->id]), (string) ($r->name ?? '')) : null,
            'visits' => fn ($c, $r) => $c->key === 'family' ? $link(route('visits.show', ['locale' => $locale, 'center' => $r->center_id, 'visit' => $r->id]), (string) $r->family, 'ltr') : null,
            default => fn () => null,
        };
    }

    public function render(): mixed
    {
        $allowed = $this->allowed();
        abort_unless(in_array($this->scope, $allowed, true), 403);
        $user = auth()->user();
        if (($this->counted['text'] ?? null) !== $this->search || array_diff($allowed, array_keys($this->counted['tabs'])) !== []) {
            $this->counted = ['text' => $this->search, 'tabs' => []];
            foreach ($allowed as $scope) {
                $this->counted['tabs'][$scope] = app(TableQuery::class)->prepare($user, app(self::SCOPES[$scope]), ['search' => $this->search])->count();
            }
        }

        return view('livewire.search.index', $this->table() + ['allowed' => $allowed, 'counts' => $this->counted['tabs'], 'cell' => $this->cells()])
            ->layout('components.layouts.hc', ['title' => __('search.title')]);
    }
}
