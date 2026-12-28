<?php

namespace App\Livewire\Search;

use App\Services\People\PeopleTable;
use App\Support\Navigation;
use App\Support\TableTools\TableDefinition;
use App\Support\TableTools\TableQuery;
use App\Tables\FamiliesTable;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The Ctrl+K box of the header (pattern from Micro Projects): jumps to a family, a person or a page. Records are found through the
 * same list definitions as their pages, so permissions and centers are the lists' own. The term travels in the request body only.
 */
class Palette extends Component
{
    private const RESULTS = 6;

    public string $term = '';

    #[Locked]
    public string $locale = 'ar';

    public function mount(): void
    {
        $this->locale = app()->getLocale();
    }

    /** @return list<object> */
    private function find(TableDefinition $definition, string $term): array
    {
        $tables = app(TableQuery::class);
        if ($tables->centers(auth()->user(), $definition) === []) {
            return [];
        }

        return $tables->prepare(auth()->user(), $definition, ['search' => $term])->query()->limit(self::RESULTS)->get()->all();
    }

    public function render()
    {
        app()->setLocale($this->locale);
        $term = mb_substr(trim($this->term), 0, 100);
        $items = ['pages' => [], 'families' => [], 'people' => []];
        foreach (Navigation::for(auth()->user()) as $group) {
            foreach ($group as $page) {
                $title = __('hc.nav_'.$page['key']);
                $about = __('hc.about_'.$page['key']);
                if ($term === '' ? $page['list'] : mb_stripos($title.' '.$about, $term) !== false) {
                    $items['pages'][] = ['title' => $title, 'meta' => $term === '' ? null : $about, 'url' => $page['url'], 'icon' => $page['icon']];
                }
            }
        }
        if (mb_strlen($term) >= 2) {
            foreach ($this->find(app(FamiliesTable::class), $term) as $f) {
                $items['families'][] = ['title' => $f->code, 'meta' => $f->area ?? null, 'icon' => 'home-heart',
                    'url' => route('families.show', ['locale' => $this->locale, 'center' => $f->center_id, 'family' => $f->id])];
            }
            foreach ($this->find(app(PeopleTable::class), $term) as $p) {
                $items['people'][] = ['title' => $p->name ?? '#'.$p->id, 'meta' => $p->family_code ?? null, 'icon' => 'user',
                    'url' => route('people.show', ['locale' => $this->locale, 'center' => $p->center, 'person' => $p->id])];
            }
        }

        return view('livewire.search.palette', ['items' => $items]);
    }
}
