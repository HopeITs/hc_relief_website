{{-- The filter panel and the applied-filter chips of a WithTable list. Only keys and values are named here; TableQuery checks each. --}}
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
<div x-data="{ open: false }" x-on:{{ $id }}-filters.window="open = ! open" wire:key="{{ $id }}-filter-area">
    <div id="{{ $id }}-filters" class="hc-filter-panel" x-show="open" x-cloak>
        @foreach($table->filters as $key => $item)
            @php($options = $item['options'])
            @continue(! $item['filter']->range && $options === [])
            <fieldset class="hc-filter-group" wire:key="{{ $id }}-f-{{ $key }}" x-data="{ q: '' }">
                <legend>{{ __($item['filter']->label) }}</legend>
                @if($item['filter']->range)
                    <div class="hc-filter-range">
                        @foreach(['from', 'to'] as $end)
                            <label>{{ __('tables.'.$end) }}<input type="date" class="hc-input" wire:model.live="filters.{{ $key }}.{{ $end }}"></label>
                        @endforeach
                    </div>
                @else
                    @if(count($options) > 8)<input type="search" class="hc-input" x-model="q" placeholder="{{ __('tables.find_option') }}" aria-label="{{ __($item['filter']->label) }}">@endif
                    <div class="hc-filter-options">
                        @foreach($options as $value => $text)
                            <button type="button" class="hc-chip" wire:key="{{ $id }}-f-{{ $key }}-{{ $value }}" wire:click="toggleFilter('{{ $key }}', @js((string) $value))"
                                    aria-pressed="{{ in_array((string) $value, array_map('strval', (array) ($chosen[$key] ?? [])), true) ? 'true' : 'false' }}"
                                    x-show="q === '' || $el.textContent.toLowerCase().includes(q.toLowerCase())">{{ $text }}</button>
                        @endforeach
                    </div>
                @endif
            </fieldset>
        @endforeach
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
