{{-- The sentence box, the filter panel and the applied-filter chips of a list. Only keys and values are named here; TableQuery checks each. --}}
@props(['table', 'id'])
@php
    $chosen = $table->state->filters;
    $describe = function (string $key, array $item) use ($chosen) {
        $value = $chosen[$key];
        if ($item['filter']->range) {
            return trim(($value['from'] !== '' ? __('tables.from').' '.$value['from'] : '').' '.($value['to'] !== '' ? __('tables.to').' '.$value['to'] : ''));
        }

        return collect((array) $value)->map(fn ($v) => $item['options'][$v] ?? $v)->implode('، ');
    };
@endphp
<div class="hc-list-filters" x-data="{ open: false }" x-on:{{ $id }}-filters.window="open = ! open" wire:key="{{ $id }}-filter-area">
    <x-filters.ask :done="$this->askDone" :unknown="$this->askUnknown"/>
    <div id="{{ $id }}-filters" class="hc-deck" x-show="open" x-cloak>
        <div class="hc-deck-fields">
            @foreach($table->filters as $key => $item)
                @continue(! $item['filter']->range && $item['options'] === [])
                @if($item['filter']->range)
                    <fieldset class="hc-range" wire:key="{{ $id }}-f-{{ $key }}">
                        <legend class="hc-label">{{ __($item['filter']->label) }}</legend>
                        @foreach(['from', 'to'] as $end)
                            <label><span>{{ __('tables.'.$end) }}</span><input type="date" class="hc-input" wire:model.live="filters.{{ $key }}.{{ $end }}"></label>
                        @endforeach
                    </fieldset>
                @else
                    <x-filters.multi :label="__($item['filter']->label)" :model="'filters.'.$key" :options="$item['options']" :chosen="$chosen[$key] ?? []"/>
                @endif
            @endforeach
        </div>
    </div>
    @if($chosen !== [])
        <div class="hc-applied-filters">
            @foreach($table->filters as $key => $item)
                @continue(! isset($chosen[$key]))
                <button type="button" class="hc-chip" aria-pressed="true" wire:click="removeFilter('{{ $key }}')" wire:key="{{ $id }}-applied-{{ $key }}" title="{{ __('tables.remove_filter') }}">
                    {{ __($item['filter']->label) }}: {{ $describe($key, $item) }}<x-hc.icon name="x" :size="14"/>
                </button>
            @endforeach
        </div>
    @endif
</div>
