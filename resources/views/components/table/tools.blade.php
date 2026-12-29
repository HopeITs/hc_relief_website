{{--
    T06: the toolbar of a list using App\Livewire\Concerns\WithTable — search box, choice filters, column picker and export in one row; what is in use, the page's own controls (slot) and the count in the next (:counted="true" when the page shows <x-table.count> beside its title).
    <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('...')"/>
    Everything here only names keys; the server rechecks each one (TableQuery).
--}}
@props(['table', 'rows', 'canExport' => false, 'exportError' => null, 'placeholder' => null, 'all' => null, 'counted' => false])
@php
    $id = 'tbl-'.$table->definition->key();
    $label = fn ($center) => app()->getLocale() === 'ar' ? $center->name_ar : ($center->name_en ?: $center->name_ar);
    $dirty = $table->state->search !== '' || $table->state->filters !== [];
@endphp
<div class="hc-ts hc-table-bar" role="search">
    <label class="sr-only" for="{{ $id }}-search">{{ __('tables.search') }}</label>
    <div class="hc-ts-box">
        <x-hc.icon name="search" :size="18"/>
        <input id="{{ $id }}-search" type="search" class="hc-input hc-ts-search" wire:model.live.debounce.400ms="search" wire:keydown.enter="runSearchBox" dir="auto"
               maxlength="{{ \App\Support\TableTools\TableSearch::MAX_LENGTH }}" placeholder="{{ ($placeholder ?? __('tables.search_placeholder')).' — '.__('tables.search_or_say') }}" autocomplete="off">
        @if($table->filters !== [])<button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" wire:click="runSearchBox"><x-hc.icon name="spark" :size="16"/>{{ __('tables.smart_go') }}</button>@endif
    </div>
    @if($table->filters !== [])
        <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" x-on:click="$dispatch('{{ $id }}-filters')" aria-controls="{{ $id }}-filters">
            <x-hc.icon name="filter" :size="16"/>{{ __('tables.filters') }}@if($table->state->filters !== [])<span class="hc-filter-count num">{{ count($table->state->filters) }}</span>@endif
        </button>
    @endif

    <div class="hc-table-picker" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.stop="open = false">
        <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" @click="open = ! open" :aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $id }}-columns">
            <x-hc.icon name="table" :size="16"/>{{ __('tables.columns') }}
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

    @if($canExport)<x-table.export :id="$id.'-export'"/>@endif
</div>
@if(($__livewire->askUnknown ?? []) !== [])<p class="hc-ask-note" role="status">{{ __('tables.ask_unknown') }} <bdi>{{ implode('، ', $__livewire->askUnknown) }}</bdi></p>@endif
@if($table->filters !== [])<x-table.filters :table="$table" :id="$id" :chips="false"/>@endif
<div class="hc-list-use">
    {{ $slot }}
    <x-table.applied :table="$table" :id="$id"/>
    @if($dirty)<button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" wire:click="clearTable"><x-hc.icon name="x" :size="16"/>{{ __('tables.clear') }}</button>@endif
    @unless($counted)<x-table.count :rows="$rows" :all="$all"/>@endunless
</div>
@if($exportError)<div class="hc-table-alert"><x-hc.alert type="danger">{{ $exportError }}</x-hc.alert></div>@endif
