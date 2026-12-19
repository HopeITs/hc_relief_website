{{-- Parts of one whole (at most five): a ring with the total in the middle and a legend that carries every number. --}}
@props(['rows', 'caption' => ''])
@php
    $rows = array_values($rows);
    $total = array_sum(array_column($rows, 1));
    $start = 0;
    $stops = [];
    foreach ($rows as $i => $row) {
        $end = $total > 0 ? $start + $row[1] * 100 / $total : $start;
        $gap = count($rows) > 1 ? min(0.6, ($end - $start) / 2) : 0;
        $stops[] = 'var(--series-'.($i + 1).') '.round($start, 2).'% '.round($end - $gap, 2).'%';
        if ($gap > 0) { $stops[] = 'var(--surface) '.round($end - $gap, 2).'% '.round($end, 2).'%'; }
        $start = $end;
    }
@endphp
<div class="hc-donut-wrap">
    <div class="hc-donut" aria-hidden="true" style="background:conic-gradient({{ $total > 0 ? implode(', ', $stops) : 'var(--line) 0 100%' }})">
        <span><strong class="num">{{ number_format($total) }}</strong><small>{{ __('statistics.columns.count') }}</small></span>
    </div>
    <table class="hc-donut-legend">
        <caption class="sr-only">{{ $caption }}</caption>
        <tbody>
            @foreach($rows as $i => $row)
                <tr><th scope="row"><i class="s{{ $i + 1 }}" aria-hidden="true"></i><span dir="auto">{{ $row[0] }}</span></th><td class="num">{{ number_format($row[1]) }}</td><td class="num muted">{{ $total > 0 ? number_format($row[1] * 100 / $total, 1) : '0' }}%</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
