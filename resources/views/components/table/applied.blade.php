{{-- The filters in use, each taken off with one press. --}}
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
