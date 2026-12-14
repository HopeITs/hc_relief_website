{{--
    A ranked or grouped bar list drawn in HTML: the label, the bar and the number on one line, so the chart is also its table.
    rows: list of [label, value, …]; series: one name per value column (a legend appears from two); share: show each row's part of the total.
--}}
@props(['rows', 'series' => [''], 'share' => false, 'caption' => ''])
@php
    $values = array_map(fn ($row) => array_map('floatval', array_slice(array_values($row), 1)), array_values($rows));
    $max = max(1, ...array_merge([0, 0], ...$values));
    $total = array_sum(array_column($values, 0));
    $number = fn (float $v) => number_format($v, floor($v) === $v ? 0 : (round($v, 1) === $v ? 1 : 2));
@endphp
@if(count($series) > 1)
    <ul class="hc-legend">@foreach($series as $i => $name)<li><i class="s{{ $i + 1 }}" aria-hidden="true"></i>{{ $name }}</li>@endforeach</ul>
@endif
<table class="hc-bars">
    <caption class="sr-only">{{ $caption }}</caption>
    <thead class="sr-only"><tr><th scope="col">{{ __('statistics.item') }}</th>@foreach($series as $name)<th scope="col">{{ $name ?: __('statistics.columns.count') }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach(array_values($rows) as $r => $row)
            <tr>
                <th scope="row" dir="auto">{{ array_values($row)[0] }}</th>
                @foreach($values[$r] as $i => $value)
                    <td title="{{ $series[$i] ?? '' }}">
                        <span class="hc-bar-track" aria-hidden="true"><span class="hc-bar s{{ $i + 1 }}" style="inline-size:{{ round($value * 100 / $max, 2) }}%"></span></span>
                        <span class="hc-bar-value num">{{ $number($value) }}@if($share && $total > 0)<small>{{ number_format($value * 100 / $total, 1) }}%</small>@endif</span>
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
