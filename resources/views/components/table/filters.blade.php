{{-- The sentence box, the filter panel and the applied-filter chips of a list. Only keys and values are named here; TableQuery checks each. --}}
@props(['table', 'id', 'chips' => true])
@php
    $chosen = $table->state->filters;
@endphp
<div class="hc-list-filters" x-data="hcFilterPicks" x-on:filter-picked="pick($event.detail)" x-on:filters-apply="apply()" x-on:{{ $id }}-filters.window="open = ! open" wire:key="{{ $id }}-filter-area">
    <div id="{{ $id }}-filters" class="hc-deck" x-show="open" x-cloak>
        <div class="hc-deck-fields">
            @foreach($table->filters as $key => $item)
                @continue(! $item['filter']->range && $item['options'] === [])
                @if($item['filter']->range)
                    <fieldset class="hc-range" wire:key="{{ $id }}-f-{{ $key }}">
                        <legend class="hc-label">{{ __($item['filter']->label) }}</legend>
                        @foreach(['from', 'to'] as $end)
                            <label><span>{{ __('tables.'.$end) }}</span><input type="date" class="hc-input" wire:model="filters.{{ $key }}.{{ $end }}" x-on:change="pending = true"></label>
                        @endforeach
                    </fieldset>
                @else
                    <x-filters.multi :label="__($item['filter']->label)" :model="'filters.'.$key" :options="$item['options']" :chosen="$chosen[$key] ?? []"/>
                @endif
            @endforeach
        </div>
        <div class="hc-deck-apply" x-show="pending" x-cloak><x-hc.button size="sm" icon="filter" x-on:click="apply()">{{ __('tables.apply') }}</x-hc.button></div>
    </div>
    @if($chips)<x-table.applied :table="$table" :id="$id"/>@endif
</div>
