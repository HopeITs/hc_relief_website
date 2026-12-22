<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Support\Filters\FilterAsk;
use App\Support\Filters\Multi;

/**
 * The multi-choice filters and the sentence box of <x-filters.deck>. The component describes its filters in askFields() (see FilterAsk);
 * only the properties named there can be changed from here.
 */
trait AsksFilters
{
    public const ASK_LENGTH = 200;

    public string $ask = '';

    /** @var list<string> words of the last sentence that matched nothing */
    public array $askUnknown = [];

    public bool $askDone = false;

    /** @return array<string, array<string, mixed>> */
    abstract protected function askFields(): array;

    public function toggleChoice(string $model, string $value): void
    {
        $field = current(array_filter($this->askFields(), fn ($f) => $f['model'] === $model && ! ($f['range'] ?? false) && ! ($f['single'] ?? false)));
        if ($field === false) {
            return;
        }
        $chosen = Multi::clean(data_get($this, $model));
        $chosen = in_array($value, $chosen, true) ? array_values(array_diff($chosen, [$value])) : [...$chosen, $value];
        $this->putFilter($model, Multi::clean($chosen, $field['options']));
        $this->filtersChanged($model);
    }

    public function clearChoices(string $model): void
    {
        if (in_array($model, array_column($this->askFields(), 'model'), true)) {
            $this->putFilter($model, []);
            $this->filtersChanged($model);
        }
    }

    /** A new sentence replaces the filters with what it stands for. */
    public function runAsk(): void
    {
        $this->ask = mb_substr(trim($this->ask), 0, self::ASK_LENGTH);
        if ($this->ask === '') {
            return;
        }
        $fields = $this->askFields();
        $result = FilterAsk::parse($this->ask, $fields);
        if ($result['set'] !== []) {
            foreach ($fields as $field) {
                if (isset($field['into'])) {
                    foreach ($field['into'] as $property) {
                        $this->putFilter($property, '');
                    }
                } elseif (! ($field['single'] ?? false)) {
                    $this->putFilter($field['model'], isset($field['bound']) ? '' : []);
                }
            }
            // the screen and report first: the choices that follow belong to them
            uksort($result['set'], fn ($a, $b) => str_contains($a, '.') <=> str_contains($b, '.'));
            $into = array_column(array_filter($fields, fn ($f) => isset($f['into'])), 'into', 'model');
            foreach ($result['set'] as $model => $value) {
                // a range kept as two dates of the component
                $parts = isset($into[$model]) ? array_combine($into[$model], [$value['from'], $value['to']]) : [$model => $value];
                foreach ($parts as $property => $part) {
                    $this->putFilter($property, $part);
                    $this->filtersChanged($property);
                }
            }
        }
        $this->askUnknown = $this->leftOver($result['unknown'], $result['set'] !== [], $result['sentence']);
        $this->askDone = true;
    }

    /**
     * Enter in the one search box: a sentence that names filters ("الإناث فوق 60 سنة") becomes those filters, and the words left over
     * stay in the box as the search. Plain names and numbers name no filter and are left exactly as typed.
     */
    public function runSearchBox(): void
    {
        $box = $this->searchProperty();
        $text = $box === null ? '' : mb_substr(trim((string) data_get($this, $box)), 0, self::ASK_LENGTH);
        if ($text === '') {
            return;
        }
        $parsed = FilterAsk::parse($text, $this->askFields());
        if ($parsed['set'] === [] && ! $parsed['sentence']) {
            return;
        }
        $this->ask = $text;
        $this->runAsk();
        // what was not understood stays on screen
        $this->reset('ask');
    }

    private function putFilter(string $model, mixed $value): void
    {
        [$property, $key] = array_pad(explode('.', $model, 2), 2, null);
        if ($key === null) {
            $this->{$property} = $value;
        } elseif ($value === [] || $value === '') {
            unset($this->{$property}[$key]);
        } else {
            $this->{$property}[$key] = $value;
        }
    }

    protected function filtersChanged(string $model): void
    {
        method_exists($this, 'updated') && $this->updated($model);
        method_exists($this, 'resetPage') && $this->resetPage();
    }

    /**
     * @param  list<string>  $words
     * @return list<string> what stays unexplained
     */
    protected function leftOver(array $words, bool $understood, bool $sentence = false): array
    {
        $box = $this->searchProperty();
        if ($box === null) {
            return $words;
        }
        // words that name no filter are searched for, as in the search box
        $this->putFilter($box, implode(' ', $words));
        $this->filtersChanged($box);
        // in a sentence, a word that would only empty the list is reported instead of searched for
        if ($sentence && $words !== [] && ! $this->searchFinds()) {
            $this->putFilter($box, '');

            return $words;
        }

        return [];
    }

    protected function searchFinds(): bool
    {
        return true;
    }

    /**
     * The "apply" button: every tick made since the last one, in one request.
     *
     * @param  array<string, mixed>  $picks  model => chosen values
     */
    public function applyChoices(array $picks = []): void
    {
        foreach ($this->askFields() as $field) {
            $model = $field['model'];
            if (! array_key_exists($model, $picks) || ($field['range'] ?? false) || ($field['single'] ?? false)) {
                continue;
            }
            $this->putFilter($model, Multi::clean($picks[$model], $field['options']));
            $this->filtersChanged($model);
        }
        method_exists($this, 'resetPage') && $this->resetPage();
    }

    /** The search property of the screen, when it has one. */
    protected function searchProperty(): ?string
    {
        return null;
    }
}
