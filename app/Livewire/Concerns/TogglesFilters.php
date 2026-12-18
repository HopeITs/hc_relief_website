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
    ];

    abstract protected function preparedTable(): PreparedTable;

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

    /**
     * Enter in the one search box: a sentence that names filters ("الإناث فوق 60 سنة") becomes those filters, and the words left over
     * stay in the box as the search. Plain names and numbers name no filter and are left exactly as typed.
     */
    public function runSearchBox(): void
    {
        $text = mb_substr(trim($this->search), 0, self::ASK_LENGTH);
        if ($text === '' || \App\Support\Filters\FilterAsk::parse($text, $this->askFields())['set'] === []) {
            return;
        }
        $this->ask = $text;
        $this->runAsk();
        $this->reset('ask', 'askUnknown', 'askDone');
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
