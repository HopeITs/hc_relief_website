{{-- T23: complaint figures; every table is a breakdown of the same complaints and adds up to the total. --}}
@php($ar = app()->getLocale() === 'ar')
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('complaints.report_title') }}</h1><p>{{ __('complaints.report_intro') }}</p></div>
        <div><x-hc.button icon="back" variant="secondary" :href="route('complaints.index', ['locale' => app()->getLocale()])">{{ __('complaints.back') }}</x-hc.button></div></header>
    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown">
        @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="rc">{{ __('complaints.center') }}</label><select id="rc" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select></div>@endif
    </x-filters.deck>
    <div class="hc-tiles">
        <div class="hc-tile"><span>{{ __('complaints.total') }}</span><strong class="num">{{ number_format($report['total']) }}</strong></div>
        <div class="hc-tile"><span>{{ __('complaints.priority_open') }}</span><strong class="num">{{ number_format($report['priority_open']) }}</strong></div>
        <div class="hc-tile"><span>{{ __('complaints.benefited') }}</span><strong class="num">{{ number_format($report['benefited']) }}</strong></div>
        <div class="hc-tile"><span>{{ __('complaints.avg_days') }}</span><strong class="num">{{ $report['avg_days'] === null ? '—' : $report['avg_days'] }}</strong></div>
    </div>
    <div class="hc-report-grid">
        @foreach(['by_status' => 'complaints.statuses.', 'by_within' => 'complaints.within.'] as $set => $labels)
            <x-reports.card :title="__('complaints.'.$set)" span="6" wire:key="cr-{{ $set }}">
                <x-reports.bars :rows="array_map(fn ($k, $n) => [__($labels.$k), $n], array_keys($report[$set]), array_values($report[$set]))" :share="true" :caption="__('complaints.'.$set)"/>
            </x-reports.card>
        @endforeach
        <x-reports.card :title="__('complaints.by_month')" span="12">
            <x-reports.bars :rows="array_map(fn ($m, $n) => [\Illuminate\Support\Carbon::create(2000, $m, 1)->locale(app()->getLocale())->translatedFormat('F'), $n], array_keys($report['by_month']), array_values($report['by_month']))" :caption="__('complaints.by_month')"/>
        </x-reports.card>
    </div>
    <x-hc.card flush style="margin-block-start:16px"><div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('complaints.by_assignee') }}</caption>
        <thead><tr><th scope="col">{{ __('complaints.assignee') }}</th><th scope="col" class="num">{{ __('complaints.total') }}</th><th scope="col" class="num">{{ __('complaints.open') }}</th><th scope="col" class="num">{{ __('complaints.closed') }}</th><th scope="col" class="num">{{ __('complaints.avg_days') }}</th></tr></thead>
        <tbody>@forelse($report['by_assignee'] as $a)<tr wire:key="as-{{ $a->id ?? 'none' }}"><td data-label="{{ __('complaints.assignee') }}">{{ $a->name ?: __('complaints.unassigned') }}</td><td class="num" data-label="{{ __('complaints.total') }}">{{ $a->total }}</td><td class="num" data-label="{{ __('complaints.open') }}">{{ $a->open }}</td><td class="num" data-label="{{ __('complaints.closed') }}">{{ $a->closed }}</td><td class="num" data-label="{{ __('complaints.avg_days') }}">{{ $a->avg_days ?? '—' }}</td></tr>@empty<tr><td colspan="5"><x-hc.empty :title="__('complaints.empty')" icon="clipboard"/></td></tr>@endforelse</tbody></table></div></x-hc.card>
</div>
