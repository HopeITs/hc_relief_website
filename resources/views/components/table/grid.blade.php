{{--
    T06: the rows of a WithTable list with sortable headers, the phone "sort by" list, the empty state and the pager.
    <x-table.grid :table="$table" :rows="$rows"/>; a `cell` closure (Column, object $row) may return HTML for links, and the
    `actions` closure (object $row) adds a last column. With :pick="true" each row can be ticked; what can be done with the ticked rows (:export, and the slot) then stands at the bottom of the screen. Cell text is escaped; only the closure's own HtmlString is printed raw.
--}}
@props(['table', 'rows', 'cell' => null, 'actions' => null, 'pick' => false, 'export' => true])
@php
    $sortable = $table->sortable();
    $span = count($table->visible) + ($actions ? 1 : 0) + ($pick ? 1 : 0);
    $ids = $pick ? collect($rows->items())->pluck('id')->map(fn ($id) => (string) $id)->all() : [];
    $pick = $ids !== [];
@endphp
@if($sortable !== [])<x-hc.sort-select :columns="$sortable" :sort="$table->state->sort" :dir="$table->state->dir"/>@endif
<div @if($pick) x-data="hcPicked(@js($ids))" @endif wire:key="rows-{{ md5(implode(',', $ids)) }}">
@if($pick)<div class="hc-pick-page"><label class="hc-check"><input type="checkbox" :checked="all" x-on:change="page($event.target.checked)"><span>{{ __('tables.pick_page') }}</span></label></div>@endif
<div class="hc-table-wrap"><table class="hc-table stack">
    <thead><tr>
        @if($pick)<th scope="col" class="hc-pick"><label title="{{ __('tables.pick_page') }}"><input type="checkbox" :checked="all" x-on:change="page($event.target.checked)"><span>{{ __('tables.pick_page') }}</span></label></th>@endif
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
@if($pick)
<div class="hc-picked" x-show="count" x-cloak>
    <strong role="status"><span class="num" x-text="count"></span> {{ __('tables.picked') }}</strong>
    <div class="hc-picked-do" role="group" aria-label="{{ __('tables.picked_actions') }}">
        {{ $slot }}
        @if($export)<x-table.export :id="'tbl-'.$table->definition->key().'-export-picked'" :picked="true"/>@endif
        <x-hc.button variant="secondary" size="sm" icon="x" x-on:click="none()">{{ __('tables.pick_none') }}</x-hc.button>
    </div>
</div>
@endif
</div>
