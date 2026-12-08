{{--
    T06: the toolbar of a list using App\Livewire\Concerns\WithTable — search box, choice filters, column picker, export and the count.
    <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('...')"/>
    Everything here only names keys; the server rechecks each one (TableQuery).
--}}
@props(['table', 'rows', 'canExport' => false, 'exportError' => null, 'placeholder' => null])
@php
    $id = 'tbl-'.$table->definition->key();
    $label = fn ($center) => app()->getLocale() === 'ar' ? $center->name_ar : ($center->name_en ?: $center->name_ar);
    $dirty = $table->state->search !== '' || $table->state->filters !== [];
@endphp
<div class="hc-ts hc-table-bar" role="search">
    <label class="sr-only" for="{{ $id }}-search">{{ __('tables.search') }}</label>
    <input id="{{ $id }}-search" type="search" class="hc-input hc-ts-search" wire:model.live.debounce.400ms="search"
           maxlength="{{ \App\Support\TableTools\TableSearch::MAX_LENGTH }}" placeholder="{{ $placeholder ?? __('tables.search_placeholder') }}" autocomplete="off">
    @foreach($table->filters as $key => $item)
        <label class="sr-only" for="{{ $id }}-f-{{ $key }}">{{ __($item['filter']->label) }}</label>
        <select id="{{ $id }}-f-{{ $key }}" class="hc-select" wire:model.live="filters.{{ $key }}" wire:key="{{ $id }}-f-{{ $key }}">
            <option value="">{{ __($item['filter']->label) }}: {{ __('tables.any') }}</option>
            @foreach($item['options'] as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
        </select>
    @endforeach
    @if($dirty)<button type="button" class="hc-chip" wire:click="clearTable">{{ __('tables.clear') }}</button>@endif

    <div class="hc-table-picker" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.stop="open = false">
        <button type="button" class="hc-chip" @click="open = ! open" :aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $id }}-columns">
            <x-hc.icon name="table" :size="14"/>{{ __('tables.columns') }}
        </button>
        <div id="{{ $id }}-columns" class="hc-dropdown hc-column-menu" x-show="open" x-cloak role="group" aria-label="{{ __('tables.columns') }}">
            <ul class="hc-column-list">
                @foreach($table->columns as $column)
                    <li wire:key="{{ $id }}-c-{{ $column->key }}"><label>
                        <input type="checkbox" wire:click="toggleColumn('{{ $column->key }}')" @checked(in_array($column->key, $table->state->columns, true))>
                        <span>{{ $column->heading() }}</span>
                    </label></li>
                @endforeach
            </ul>
            <button type="button" class="hc-column-reset" wire:click="resetColumns">{{ __('tables.columns_reset') }}</button>
        </div>
    </div>

    @if($canExport)
        <div class="hc-export" role="group" aria-label="{{ __('tables.export') }}">
            <x-hc.button variant="secondary" size="sm" icon="download" wire:click="exportList('xlsx')" wire:loading.attr="disabled" wire:target="exportList">{{ __('tables.export_xlsx') }}</x-hc.button>
            <x-hc.button variant="secondary" size="sm" wire:click="exportList('csv')" wire:loading.attr="disabled" wire:target="exportList">{{ __('tables.export_csv') }}</x-hc.button>
        </div>
    @endif
    <span class="hc-ts-count" role="status">{{ trans_choice('tables.results', $rows->total(), ['count' => number_format($rows->total())]) }}</span>
</div>
@if($exportError)<div class="hc-table-alert"><x-hc.alert type="danger">{{ $exportError }}</x-hc.alert></div>@endif
