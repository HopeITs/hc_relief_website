{{--
    T06: the rows of a WithTable list with sortable headers, the phone "sort by" list, the empty state and the pager.
    <x-table.grid :table="$table" :rows="$rows"/>; a `cell` closure (Column, object $row) may return HTML for links, and the
    `actions` closure (object $row) adds a last column. Cell text is escaped; only the closure's own HtmlString is printed raw.
--}}
@props(['table', 'rows', 'cell' => null, 'actions' => null])
@php
    $sortable = $table->sortable();
    $span = count($table->visible) + ($actions ? 1 : 0);
@endphp
@if($sortable !== [])<x-hc.sort-select :columns="$sortable" :sort="$table->state->sort" :dir="$table->state->dir"/>@endif
<div class="hc-table-wrap"><table class="hc-table stack">
    <thead><tr>
        @foreach($table->visible as $column)
            @if(isset($sortable[$column->key]))
                <x-hc.sort-th :column="$column->key" :label="$column->heading()" :sort="$table->state->sort" :dir="$table->state->dir" :num="$column->numeric"/>
            @else
                <th scope="col" @class(['num' => $column->numeric])>{{ $column->heading() }}</th>
            @endif
        @endforeach
        @if($actions)<th scope="col"><span class="sr-only">{{ __('tables.actions') }}</span></th>@endif
    </tr></thead>
    <tbody>
    @forelse($rows as $row)
        <tr wire:key="{{ $table->definition->key() }}-{{ $row->id ?? $loop->index }}">
            @foreach($table->visible as $column)
                @php $value = $cell ? $cell($column, $row) : null; $value ??= $column->value($row); @endphp
                <td data-label="{{ $column->heading() }}" @class(['num' => $column->numeric])>
                    @if($value instanceof \Illuminate\Support\HtmlString){{ $value }}@elseif(is_bool($value)){{ $value ? __('tables.yes') : __('tables.no') }}@elseif($value === null || $value === '')<span class="hc-muted">—</span>@else{{ $value }}@endif
                </td>
            @endforeach
            @if($actions)<td class="full">{{ $actions($row) }}</td>@endif
        </tr>
    @empty
        <tr><td colspan="{{ $span }}" class="full"><x-hc.empty :title="__('tables.empty')"/></td></tr>
    @endforelse
    </tbody>
</table></div>
<x-hc.live-pager :rows="$rows"/>
