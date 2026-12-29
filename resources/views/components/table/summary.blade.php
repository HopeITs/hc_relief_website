{{-- "Summary and chart" of a list (App\Livewire\Concerns\WithSummary): each number opens its rows. --}}
@props(['table', 'summary'])
@php
    use App\Support\TableTools\ListSummary;
    $groups = ListSummary::groups($table);
    $id = 'sum-'.$table->definition->key();
    $number = fn (float $n) => number_format($n, floor($n) === $n ? 0 : 2);
    $max = max(1, ...array_column($summary['rows'], 'total'), ...[0]);
    $total = $summary['total'];
@endphp
<div class="hc-summary">
    <div class="hc-summary-pick">
        <x-hc.field :label="__('tables.group_by')" :for="$id.'-by'"><select id="{{ $id }}-by" class="hc-select" wire:model.live="by">@foreach($groups as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></x-hc.field>
        <x-hc.field :label="__('tables.group_then')" :for="$id.'-by2'"><select id="{{ $id }}-by2" class="hc-select" wire:model.live="by2"><option value="">{{ __('tables.group_only') }}</option>@foreach($groups as $key => $label)@continue($key === $summary['by'])<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></x-hc.field>
        @if(count(ListSummary::measures($table)) > 1)<x-hc.field :label="__('tables.measure')" :for="$id.'-ms'"><select id="{{ $id }}-ms" class="hc-select" wire:model.live="measure">@foreach(ListSummary::measures($table) as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></x-hc.field>@endif
    </div>
    @if($summary['rows'] === [])<x-hc.empty :title="__('tables.empty')"/>
    @elseif($summary['by2'] === '')
        <table class="hc-bars hc-summary-bars">
            <caption class="sr-only">{{ __('tables.group_by') }}: {{ $groups[$summary['by']] }}</caption>
            <thead class="sr-only"><tr><th scope="col">{{ $groups[$summary['by']] }}</th><th scope="col">{{ __('tables.measure') }}</th></tr></thead>
            <tbody>
            @foreach($summary['rows'] as $row)
                <tr wire:key="{{ $id }}-{{ $row['key'] }}">
                    <th scope="row" dir="auto">@if($row['link'])<button type="button" class="hc-link" wire:click="openGroup(@js($row['key']))">{{ $row['label'] }}</button>@else{{ $row['label'] }}@endif</th>
                    <td><span class="hc-bar-track" aria-hidden="true"><span class="hc-bar s1" style="inline-size:{{ round($row['total'] * 100 / $max, 2) }}%"></span></span>
                        <span class="hc-bar-value num">{{ $number($row['total']) }}@if($total > 0)<small>{{ number_format($row['total'] * 100 / $total, 1) }}%</small>@endif</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <div class="hc-table-wrap"><table class="hc-table hc-summary-grid">
            <thead><tr><th scope="col">{{ $groups[$summary['by']] }}</th>@foreach($summary['columns'] as $column)<th scope="col" class="num" dir="auto">{{ $column['label'] }}</th>@endforeach<th scope="col" class="num">{{ __('tables.total') }}</th></tr></thead>
            <tbody>
            @foreach($summary['rows'] as $row)
                <tr wire:key="{{ $id }}-{{ $row['key'] }}">
                    <th scope="row" dir="auto">{{ $row['label'] }}</th>
                    @foreach($summary['columns'] as $column)
                        @php $n = $row['cells'][$column['key']] ?? 0; @endphp
                        <td class="num">@if($n > 0 && $row['link'] && $column['link'])<button type="button" class="hc-link" wire:click="openGroup(@js($row['key']), @js($column['key']))">{{ $number($n) }}</button>@else{{ $number($n) }}@endif</td>
                    @endforeach
                    <td class="num">@if($row['link'])<button type="button" class="hc-link" wire:click="openGroup(@js($row['key']))"><strong>{{ $number($row['total']) }}</strong></button>@else<strong>{{ $number($row['total']) }}</strong>@endif</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><th scope="row">{{ __('tables.total') }}</th>@foreach($summary['columns'] as $column)<td class="num">{{ $number(array_sum(array_map(fn ($row) => $row['cells'][$column['key']] ?? 0, $summary['rows']))) }}</td>@endforeach<td class="num">{{ $number($total) }}</td></tr></tfoot>
        </table></div>
    @endif
    @if($summary['rows'] !== [])<p class="hc-hint">{{ __('tables.group_hint') }}</p>@endif
</div>
