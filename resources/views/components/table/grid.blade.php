{{--
    T06: the rows of a WithTable list with sortable headers, the phone "sort by" list, the empty state and the pager.
    <x-table.grid :table="$table" :rows="$rows"/>; a `cell` closure (Column, object $row) may return HTML for links, and the
    `actions` closure (object $row) adds a last column. With :pick="true" each row can be ticked and the ticked rows exported. Cell text is escaped; only the closure's own HtmlString is printed raw.
--}}
@props(['table', 'rows', 'cell' => null, 'actions' => null, 'pick' => false])
@php
    $sortable = $table->sortable();
    $span = count($table->visible) + ($actions ? 1 : 0) + ($pick ? 1 : 0);
    $ids = $pick ? collect($rows->items())->pluck('id')->map(fn ($id) => (string) $id)->all() : [];
    $pick = $ids !== [];
@endphp
@if($sortable !== [])<x-hc.sort-select :columns="$sortable" :sort="$table->state->sort" :dir="$table->state->dir"/>@endif
@if($pick)
<div class="hc-picked" x-data="hcPicked(@js($ids))" wire:key="picked-{{ md5(implode(',', $ids)) }}">
    <label class="hc-check"><input type="checkbox" :checked="all" x-on:change="page($event.target.checked)"><span>{{ __('tables.pick_page') }}</span></label>
    <div x-show="count" x-cloak role="status"><strong><span class="num" x-text="count"></span> {{ __('tables.picked') }}</strong></div>
    <div class="hc-picked-do" x-show="count" x-cloak role="group" aria-label="{{ __('tables.picked_actions') }}">
        @foreach(['xlsx' => 'download', 'pdf' => 'printer', 'csv' => 'file'] as $format => $icon)
            <x-hc.button variant="secondary" size="sm" :icon="$icon" wire:click="exportList('{{ $format }}', true)" wire:loading.attr="disabled" wire:target="exportList">{{ __('tables.export_picked', ['format' => __('tables.export_'.$format)]) }}</x-hc.button>
        @endforeach
        <x-hc.button variant="secondary" size="sm" icon="x" x-on:click="none()">{{ __('tables.pick_none') }}</x-hc.button>
    </div>
</div>
@endif
<div class="hc-table-wrap"><table class="hc-table stack">
    <thead><tr>
        @if($pick)<th scope="col" class="hc-pick"><span class="sr-only">{{ __('tables.pick') }}</span></th>@endif
        @foreach($table->visible as $column)
            @if(isset($sortable[$column->key]))
                <x-hc.sort-th :column="$column->key" :label="$column->heading()" :sort="$table->state->sort" :dir="$table->state->dir" :num="$column->numeric"/>
            @else
                <th scope="col" @class(['num' => $column->numeric])>{{ $column->heading() }}</th>
            @endif
        @endforeach
        @if($actions)<th scope="col" class="hc-row-do"><span class="sr-only">{{ __('tables.actions') }}</span></th>@endif
    </tr></thead>
    <tbody>
    @forelse($rows as $row)
        <tr wire:key="{{ $table->definition->key() }}-{{ $row->id ?? $loop->index }}">
            @if($pick)<td class="hc-pick full"><label><input type="checkbox" value="{{ $row->id }}" wire:model="picked"><span>{{ __('tables.pick') }}<span class="sr-only">: {{ collect($table->visible)->take(1)->map(fn ($c) => $c->value($row))->first() }}</span></span></label></td>@endif
            @foreach($table->visible as $column)
                @php $value = $cell ? $cell($column, $row) : null; $value ??= $column->value($row); @endphp
                <td data-label="{{ $column->heading() }}" @class(['num' => $column->numeric])>
                    @if($value instanceof \Illuminate\Support\HtmlString){{ $value }}@elseif(is_bool($value)){{ $value ? __('tables.yes') : __('tables.no') }}@elseif($value === null || $value === '')<span class="hc-muted">—</span>@else{{ $value }}@endif
                </td>
            @endforeach
            @if($actions)<td class="full hc-row-do">{{ $actions($row) }}</td>@endif
        </tr>
    @empty
        <tr><td colspan="{{ $span }}" class="full"><x-hc.empty :title="__('tables.empty')"/></td></tr>
    @endforelse
    </tbody>
</table></div>
<x-hc.live-pager :rows="$rows"/>
