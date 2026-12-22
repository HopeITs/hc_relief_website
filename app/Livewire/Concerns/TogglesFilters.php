<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Support\TableTools\PreparedTable;

/**
 * The filters of a list (<x-table.filters>): multi-choice lists, date ranges and the sentence box. The component holds $filters and
 * $search and paginates; TableQuery checks every key and value.
 */
trait TogglesFilters
{
    use AsksFilters;

    /** Other ways to say a choice in the sentence box, by filter key. */
    private const SAY = [
        'sex' => ['male' => ['ذكور', 'رجال', 'male'], 'female' => ['إناث', 'نساء', 'female']],
        'kind' => ['cash' => ['نقدي', 'نقدية', 'مالي', 'مالية', 'cash'], 'in_kind' => ['عيني', 'عينية', 'in kind']],
        'aid' => ['received' => ['المستلمة', 'مستلمة', 'استلمت', 'استلموا', 'received'], 'none' => ['غير المستلمة', 'غير مستلمة', 'لم تستلم', 'ما استلمت', 'ما استلموا']],
        'active' => ['yes' => ['فعالين', 'مفعلة', 'المفعلة'], 'no' => ['غير فعالين', 'غير مفعلة', 'موقوفة']],
    ];

    abstract protected function preparedTable(): PreparedTable;

    protected function searchFinds(): bool
    {
        return $this->preparedTable()->count() > 0;
    }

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

    /** @return array<string, array<string, mixed>> the list's own filters, described for the sentence box */
    protected function askFields(): array
    {
        $yesNo = ['yes' => __('tables.yes'), 'no' => __('tables.no')];
        $fields = [];
        foreach ($this->preparedTable()->filters as $key => $item) {
            $options = $item['options'];
            $fields[$key] = ['model' => 'filters.'.$key, 'label' => __($item['filter']->label), 'options' => $options, 'range' => $item['filter']->range,
                'ages' => $key === 'age', 'yesno' => $options !== [] && array_intersect_assoc($options, $yesNo) === $options, 'words' => self::SAY[$key] ?? []];
        }

        return $fields;
    }

    protected function searchProperty(): ?string
    {
        return 'search';
    }
}
