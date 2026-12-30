{{-- Why did the number change: two moments, each person under one reason, and the names behind each reason. --}}
@php($signed = fn (int $n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')).number_format(abs($n)))
<div class="hc-tiles">
    @foreach([$moments[0]->label() => number_format($data['from']), $moments[1]->label() => number_format($data['to']), __('months.difference') => $signed($data['to'] - $data['from'])] as $label => $value)
        <div class="hc-tile" wire:key="wt-{{ $loop->index }}"><span>{{ $label }}</span><strong class="num ltr">{{ $value }}</strong></div>
    @endforeach
</div>
<div class="hc-report-grid">
    <x-reports.card :title="__('months.why_title')" span="6" class="is-whole" :note="__('months.why_note').' '.__('months.press')">
        <div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('months.why_title') }}</caption>
            <thead><tr><th scope="col">{{ __('months.kind') }}</th><th scope="col">{{ __('months.reason_of_change') }}</th><th scope="col" class="num">{{ __('operations.count') }}</th></tr></thead>
            <tbody>@foreach(['joined' => 1, 'left' => -1, 'same' => 0] as $group => $sign)@foreach($data['reasons'] as $key => $r)@continue($r['group'] !== $group)<tr wire:key="wr-{{ $key }}">
                <td data-label="{{ __('months.kind') }}">{{ __('months.groups.'.$group) }}</td><td data-label="{{ __('months.reason_of_change') }}"><strong>{{ $r['label'] }}</strong></td>
                <td class="num" data-label="{{ __('operations.count') }}">@include('livewire.reports.operations.number', ['of' => (string) $key, 'label' => $r['label'], 'n' => count($r['rows']), 'shown' => $sign === 0 ? number_format(count($r['rows'])) : $signed($sign * count($r['rows']))])</td>
            </tr>@endforeach @endforeach
            @if($data['reasons'] === [])<tr><td colspan="3" class="muted">{{ __('months.no_change') }}</td></tr>@endif</tbody></table></div>
    </x-reports.card>
    <x-reports.card :title="__('months.ranges_title')" span="6" class="is-whole">
        <div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('months.ranges_title') }}</caption>
            <thead><tr><th scope="col">{{ __('operations.age_range') }}</th><th scope="col" class="num">{{ __('months.before') }}</th><th scope="col" class="num">{{ __('months.after') }}</th><th scope="col" class="num">{{ __('months.difference') }}</th></tr></thead>
            <tbody>@foreach($data['ranges'] as $r)<tr wire:key="wg-{{ $loop->index }}"><td><bdi>{{ $r['label'] }}</bdi></td><td class="num">{{ number_format($r['before']) }}</td><td class="num">{{ number_format($r['after']) }}</td><td class="num ltr">{{ $signed($r['after'] - $r['before']) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><th scope="row">{{ __('operations.total') }}</th><th class="num">{{ number_format($data['from']) }}</th><th class="num">{{ number_format($data['to']) }}</th><th class="num ltr">{{ $signed($data['to'] - $data['from']) }}</th></tr></tfoot></table></div>
    </x-reports.card>
</div>
