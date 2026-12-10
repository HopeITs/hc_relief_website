{{-- T23: complaint figures; every table is a breakdown of the same complaints and adds up to the total. --}}
@php($ar = app()->getLocale() === 'ar')
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('complaints.report_title') }}</h1><p>{{ __('complaints.report_intro') }}</p></div>
        <div><x-hc.button icon="back" variant="secondary" :href="route('complaints.index', ['locale' => app()->getLocale()])">{{ __('complaints.back') }}</x-hc.button></div></header>
    <x-hc.card style="margin-block-end:16px">
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="rc">{{ __('complaints.center') }}</label><select id="rc" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select></div>@endif
            <div class="hc-field"><label class="hc-label" for="ry">{{ __('complaints.year') }}</label><select id="ry" class="hc-select" wire:model.live="year"><option value="">{{ __('complaints.all_years') }}</option>@foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></div>
        </div>
        <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-block-start:12px">
            <div><dt class="muted">{{ __('complaints.total') }}</dt><dd><strong>{{ number_format($report['total']) }}</strong></dd></div>
            <div><dt class="muted">{{ __('complaints.priority_open') }}</dt><dd><strong>{{ number_format($report['priority_open']) }}</strong></dd></div>
            <div><dt class="muted">{{ __('complaints.benefited') }}</dt><dd><strong>{{ number_format($report['benefited']) }}</strong></dd></div>
            <div><dt class="muted">{{ __('complaints.avg_days') }}</dt><dd><strong>{{ $report['avg_days'] === null ? '—' : $report['avg_days'] }}</strong></dd></div>
        </dl>
    </x-hc.card>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px">
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('complaints.by_status') }}</caption><thead><tr><th scope="col">{{ __('complaints.by_status') }}</th><th scope="col" class="num">#</th></tr></thead><tbody>
            @foreach($report['by_status'] as $k => $n)<tr><td>{{ __('complaints.statuses.'.$k) }}</td><td class="num">{{ number_format($n) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><th scope="row">{{ __('complaints.total') }}</th><th class="num">{{ number_format(array_sum($report['by_status'])) }}</th></tr></tfoot></table></div></x-hc.card>
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('complaints.by_within') }}</caption><thead><tr><th scope="col">{{ __('complaints.by_within') }}</th><th scope="col" class="num">#</th></tr></thead><tbody>
            @foreach($report['by_within'] as $k => $n)<tr><td>{{ __('complaints.within.'.$k) }}</td><td class="num">{{ number_format($n) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><th scope="row">{{ __('complaints.total') }}</th><th class="num">{{ number_format(array_sum($report['by_within'])) }}</th></tr></tfoot></table></div></x-hc.card>
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('complaints.by_month') }}</caption><thead><tr><th scope="col">{{ __('complaints.by_month') }}</th><th scope="col" class="num">#</th></tr></thead><tbody>
            @foreach($report['by_month'] as $m => $n)<tr><td>{{ $m }}</td><td class="num">{{ number_format($n) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><th scope="row">{{ __('complaints.received_total') }}</th><th class="num">{{ number_format(array_sum($report['by_month'])) }}</th></tr></tfoot></table></div></x-hc.card>
    </div>
    <x-hc.card flush style="margin-block-start:16px"><div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('complaints.by_assignee') }}</caption>
        <thead><tr><th scope="col">{{ __('complaints.assignee') }}</th><th scope="col" class="num">{{ __('complaints.total') }}</th><th scope="col" class="num">{{ __('complaints.open') }}</th><th scope="col" class="num">{{ __('complaints.closed') }}</th><th scope="col" class="num">{{ __('complaints.avg_days') }}</th></tr></thead>
        <tbody>@forelse($report['by_assignee'] as $a)<tr wire:key="as-{{ $a->id ?? 'none' }}"><td data-label="{{ __('complaints.assignee') }}">{{ $a->name ?: __('complaints.unassigned') }}</td><td class="num" data-label="{{ __('complaints.total') }}">{{ $a->total }}</td><td class="num" data-label="{{ __('complaints.open') }}">{{ $a->open }}</td><td class="num" data-label="{{ __('complaints.closed') }}">{{ $a->closed }}</td><td class="num" data-label="{{ __('complaints.avg_days') }}">{{ $a->avg_days ?? '—' }}</td></tr>@empty<tr><td colspan="5"><x-hc.empty :title="__('complaints.empty')" icon="clipboard"/></td></tr>@endforelse</tbody></table></div></x-hc.card>
</div>
