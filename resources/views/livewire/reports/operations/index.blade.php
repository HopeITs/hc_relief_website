{{-- T24: operations reports. Every table adds up to its own total; the file export is built from the same data as the screen. --}}
@php
    $ar = app()->getLocale() === 'ar';
    $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
    $reports = array_values(array_filter(\App\Services\Reports\Operations\OperationsReports::REPORTS, fn ($r) => $r !== 'productivity' || $canProductivity));
    $params = ['locale' => app()->getLocale(), 'report' => $report, 'center' => $centerId, 'scope' => $scope, 'program' => $program, 'distribution' => $distribution, 'partner' => $partner, 'year' => $year, 'from' => $from, 'to' => $to];
    $ready = ! (in_array($report, ['distribution_age_gender', 'compare'], true) && $distribution === '');
@endphp
<div>
    @vite('resources/js/operation-charts.js')
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('operations.title') }}</h1><p>{{ __('operations.intro') }}</p></div>
        <x-hc.button variant="secondary" icon="chart" :href="route('reports.statistics', ['locale' => app()->getLocale()])">{{ __('statistics.open') }}</x-hc.button>
        @if($canExport && $ready)<div style="display:flex;gap:8px"><x-hc.button variant="secondary" icon="table" :href="route('reports.export', $params + ['format' => 'xlsx'])">Excel</x-hc.button><x-hc.button variant="secondary" icon="printer" :href="route('reports.export', $params + ['format' => 'pdf'])">PDF</x-hc.button></div>@endif</header>

    <nav aria-label="{{ __('operations.reports_label') }}" style="display:flex;flex-wrap:wrap;gap:8px;margin-block-end:12px">
        @foreach($reports as $r)<button type="button" class="hc-chip" aria-pressed="{{ $r === $report ? 'true' : 'false' }}" wire:click="$set('report', '{{ $r }}')" wire:key="rp-{{ $r }}">{{ __('operations.reports.'.$r) }}</button>@endforeach
    </nav>

    <x-hc.card style="margin-block-end:16px">
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="op-center">{{ __('operations.center') }}</label><select id="op-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $name($c) }}</option>@endforeach</select></div>@endif
            @if($report === 'age_gender')
                <div class="hc-field"><label class="hc-label" for="op-scope">{{ __('operations.scope') }}</label><select id="op-scope" class="hc-select" wire:model.live="scope"><option value="all">{{ __('operations.scope_all') }}</option><option value="active">{{ __('operations.scope_active') }}</option></select></div>
            @endif
            @if(in_array($report, ['age_gender', 'schedule'], true))
                <div class="hc-field"><label class="hc-label" for="op-program">{{ __('operations.program') }}</label><select id="op-program" class="hc-select" wire:model.live="program"><option value="">{{ __('operations.all_programs') }}</option>@foreach($programs as $p)<option value="{{ $p->id }}">{{ $p->code }} — {{ $name($p) }}</option>@endforeach</select></div>
            @endif
            @if(in_array($report, ['distribution_age_gender', 'compare'], true))
                <div class="hc-field"><label class="hc-label" for="op-dist">{{ __('operations.distribution') }}</label><select id="op-dist" class="hc-select" wire:model.live="distribution"><option value="">{{ __('operations.choose') }}</option>@foreach($distributions as $d)<option value="{{ $d->id }}">{{ $d->name }}@if($d->distributed_on) — {{ $d->distributed_on }}@endif</option>@endforeach</select></div>
                <div class="hc-field"><label class="hc-label" for="op-partner">{{ __('operations.partner') }}</label><select id="op-partner" class="hc-select" wire:model.live="partner"><option value="">{{ __('operations.all_partners') }}</option>@foreach($partners as $p)<option value="{{ $p->id }}">{{ $name($p) }}</option>@endforeach</select></div>
            @endif
            @if(in_array($report, ['schedule', 'indicators'], true))
                <div class="hc-field"><label class="hc-label" for="op-year">{{ __('operations.year') }}</label><input id="op-year" class="hc-input" type="number" min="2000" max="2100" style="inline-size:110px" wire:model.live.debounce.500ms="year"></div>
            @endif
            @if($report === 'productivity')
                <div class="hc-field"><label class="hc-label" for="op-from">{{ __('operations.from') }}</label><input id="op-from" class="hc-input" type="date" wire:model.live="from"></div>
                <div class="hc-field"><label class="hc-label" for="op-to">{{ __('operations.to') }}</label><input id="op-to" class="hc-input" type="date" wire:model.live="to"></div>
            @endif
        </div>
    </x-hc.card>

    @if(! $ready)
        <x-hc.card><x-hc.empty :title="__('operations.pick_distribution')" icon="chart">{{ __('operations.pick_distribution_hint') }}</x-hc.empty></x-hc.card>
    @elseif(in_array($report, ['age_gender', 'distribution_age_gender'], true))
        <x-hc.card flush>
            <p class="muted" style="padding:12px 16px 0">{{ __('operations.age_note', ['families' => number_format($data['families'])]) }}</p>
            <div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('operations.reports.'.$report) }}</caption>
                <thead><tr><th scope="col">{{ __('operations.age_range') }}</th><th scope="col" class="num">{{ __('operations.male') }}</th><th scope="col" class="num">{{ __('operations.female') }}</th><th scope="col" class="num">{{ __('operations.unspecified') }}</th><th scope="col" class="num">{{ __('operations.total') }}</th></tr></thead>
                <tbody>@foreach($data['rows'] as $row)<tr wire:key="ag-{{ $loop->index }}"><td data-label="{{ __('operations.age_range') }}">{{ $row['label'] }}</td><td class="num" data-label="{{ __('operations.male') }}">{{ number_format($row['male']) }}</td><td class="num" data-label="{{ __('operations.female') }}">{{ number_format($row['female']) }}</td><td class="num" data-label="{{ __('operations.unspecified') }}">{{ number_format($row['unspecified']) }}</td><td class="num" data-label="{{ __('operations.total') }}"><strong>{{ number_format($row['total']) }}</strong></td></tr>@endforeach</tbody>
                <tfoot><tr><th scope="row">{{ __('operations.total') }}</th><th class="num">{{ number_format($data['totals']['male']) }}</th><th class="num">{{ number_format($data['totals']['female']) }}</th><th class="num">{{ number_format($data['totals']['unspecified']) }}</th><th class="num">{{ number_format($data['totals']['total']) }}</th></tr></tfoot></table></div>
        </x-hc.card>
    @elseif($report === 'compare')
        <x-hc.card style="margin-block-end:16px">
            <p><strong>{{ $data['current']->name }}</strong> {{ $data['current']->distributed_on }} — {{ __('operations.previous') }}: <strong>{{ $data['previous']?->name ?? __('operations.none') }}</strong> {{ $data['previous']?->distributed_on }}</p>
            <p class="muted">{{ __('operations.compare_counts', ['new' => $data['new']->count(), 'dropped' => $data['dropped']->count(), 'kept' => $data['kept']]) }}</p>
        </x-hc.card>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px">
            @foreach(['new' => 'new_families', 'dropped' => 'dropped_families'] as $key => $title)
            <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('operations.'.$title) }}</caption><thead><tr><th scope="col">{{ __('operations.'.$title) }} ({{ $data[$key]->count() }})</th><th scope="col">{{ __('operations.receiver') }}</th></tr></thead>
                <tbody>@forelse($data[$key] as $f)<tr wire:key="cmp-{{ $key }}-{{ $f['code'] }}"><td class="ltr"><strong>{{ $f['code'] }}</strong></td><td dir="auto">{{ $f['receiver'] ?: '—' }}</td></tr>@empty<tr><td colspan="2" class="muted">{{ __('operations.none') }}</td></tr>@endforelse</tbody></table></div></x-hc.card>
            @endforeach
        </div>
    @elseif($report === 'schedule')
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('operations.reports.schedule') }}</caption>
            <thead><tr><th scope="col">{{ __('operations.partner') }}</th><th scope="col">{{ __('operations.program') }}</th>@foreach($data['distributions'] as $id => $dn)<th scope="col" wire:key="sh-{{ $id }}">{{ $dn }}</th>@endforeach</tr></thead>
            <tbody>@forelse($data['rows'] as $row)<tr wire:key="sc-{{ $loop->index }}"><td><strong dir="auto">{{ $row['partner'] }}</strong></td><td>{{ $row['program'] }}</td>@foreach($row['cells'] as $cell)<td>{{ $cell ?? __('operations.no_date') }}</td>@endforeach</tr>@empty<tr><td colspan="{{ 2 + count($data['distributions']) }}"><x-hc.empty :title="__('operations.empty')" icon="calendar"/></td></tr>@endforelse</tbody></table></div></x-hc.card>
    @elseif($report === 'indicators')
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px">
            @foreach($data as $group => $items)
            @php
                $chartItems = array_diff_key($items, ['cash_delivered' => true]);
                $chartData = ['labels' => array_map(fn ($key) => __('operations.indicators.'.$key), array_keys($chartItems)), 'values' => array_values($chartItems), 'unit' => __('operations.count')];
            @endphp
            <x-hc.card :title="__('operations.groups.'.$group)" flush wire:key="ig-{{ $group }}">
                <figure style="margin:0;padding:16px" aria-describedby="indicators-table-{{ $group }}">
                    <figcaption class="sr-only">{{ __('operations.chart_summary', ['group' => __('operations.groups.'.$group)]) }}</figcaption>
                    <operation-indicator-chart style="display:block;position:relative;block-size:{{ max(200, count($chartItems) * 58) }}px;min-inline-size:0" data-chart="{{ json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}" wire:key="chart-{{ $group }}">
                        <div data-chart-canvas wire:ignore style="position:relative;block-size:100%"></div>
                    </operation-indicator-chart>
                    @if($group === 'distributions')<p class="muted" style="font-size:.85rem;margin-block-start:8px">{{ __('operations.chart_cash_note') }}</p>@endif
                </figure>
                <div class="hc-table-wrap"><table class="hc-table" id="indicators-table-{{ $group }}"><caption class="sr-only">{{ __('operations.groups.'.$group) }}</caption><thead><tr><th scope="col">{{ __('operations.groups.'.$group) }}</th><th scope="col" class="num">{{ __('operations.value') }}</th></tr></thead>
                <tbody>@foreach($items as $key => $value)<tr><td>{{ __('operations.indicators.'.$key) }}</td><td class="num ltr"><strong>{{ is_int($value) ? number_format($value) : number_format((float) $value, 2) }}</strong></td></tr>@endforeach</tbody></table></div></x-hc.card>
            @endforeach
        </div>
        <p class="muted" style="margin-block-start:8px">{{ __('operations.indicators_note') }}</p>
    @elseif($report === 'productivity')
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('operations.reports.productivity') }}</caption>
            <thead><tr><th scope="col">{{ __('operations.account') }}</th>@foreach(['families', 'people', 'visits', 'complaints', 'closed', 'receipts', 'events'] as $k)<th scope="col" class="num">{{ __('operations.cols.'.$k) }}</th>@endforeach</tr></thead>
            <tbody>@forelse($data as $row)<tr wire:key="pr-{{ $row->account_id }}"><td data-label="{{ __('operations.account') }}"><strong>{{ $row->name }}</strong></td>@foreach(['families', 'people', 'visits', 'complaints', 'closed', 'receipts', 'events'] as $k)<td class="num" data-label="{{ __('operations.cols.'.$k) }}">{{ number_format($row->{$k}) }}</td>@endforeach</tr>@empty<tr><td colspan="8"><x-hc.empty :title="__('operations.empty')" icon="user"/></td></tr>@endforelse</tbody></table></div></x-hc.card>
    @endif
</div>
