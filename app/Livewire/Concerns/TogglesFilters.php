<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

/** The clicks of <x-table.filters>. The component holds $filters and paginates; TableQuery checks every key and value. */
trait TogglesFilters
{
    /** Adds or removes one value of a choice filter. */
    public function toggleFilter(string $key, string $value): void
    {
        $chosen = array_map('strval', (array) ($this->filters[$key] ?? []));
        $chosen = in_array($value, $chosen, true) ? array_values(array_diff($chosen, [$value])) : [...$chosen, $value];
        if ($chosen === []) {
            unset($this->filters[$key]);
        } else {
            $this->filters[$key] = count($chosen) === 1 ? $chosen[0] : $chosen;
        }
        $this->resetPage();
    }

    public function removeFilter(string $key): void
    {
        unset($this->filters[$key]);
        $this->resetPage();
    }
}
