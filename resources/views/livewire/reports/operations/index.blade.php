{{-- T24: operations reports. Every table adds up to its own total; the file export is built from the same data as the screen. --}}
@php
    $ar = app()->getLocale() === 'ar';
    $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
    $reports = array_values(array_filter(\App\Services\Reports\Operations\OperationsReports::REPORTS, fn ($r) => $r !== 'productivity' || $canProductivity));
    $params = ['locale' => app()->getLocale(), 'report' => $report, 'center' => $centerId, 'scope' => $scope, 'program' => $program, 'distribution' => $distribution, 'partner' => $partner, 'city' => $city, 'year' => $year, 'from' => $from, 'to' => $to, 'moment' => $moment === 'day' ? $day : $moment, 'first' => $first, 'second' => $second];
    $ready = ! (in_array($report, ['distribution_age_gender', 'compare'], true) && $distribution === []);
@endphp
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('operations.title') }}</h1><p>{{ __('operations.intro') }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px"><x-hc.button variant="secondary" icon="chart" :href="route('reports.statistics', ['locale' => app()->getLocale()])">{{ __('statistics.open') }}</x-hc.button>
            @if($canExport && $ready)<x-hc.button variant="secondary" icon="table" :href="route('reports.export', $params + ['format' => 'xlsx'])">Excel</x-hc.button><x-hc.button variant="secondary" icon="printer" :href="route('reports.export', $params + ['format' => 'pdf'])">PDF</x-hc.button>@endif</div></header>

    <nav class="hc-tabs" aria-label="{{ __('operations.reports_label') }}">
        @foreach($reports as $r)<button type="button" aria-pressed="{{ $r === $report ? 'true' : 'false' }}" wire:click="$set('report', '{{ $r }}')" wire:key="rp-{{ $r }}">{{ __('operations.reports.'.$r) }}</button>@endforeach
    </nav>

    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown">
        @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="op-center">{{ __('operations.center') }}</label><select id="op-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $name($c) }}</option>@endforeach</select></div>@endif
        @if(in_array($report, ['age_gender', 'why'], true))
            <div class="hc-field"><label class="hc-label" for="op-scope">{{ __('operations.scope') }}</label><select id="op-scope" class="hc-select" wire:model.live="scope"><option value="all">{{ __('operations.scope_all') }}</option><option value="active">{{ __('operations.scope_active') }}</option></select></div>
        @endif
        @if($report === 'age_gender')
            <div class="hc-field"><label class="hc-label" for="op-moment">{{ __('months.read_as') }}</label><select id="op-moment" class="hc-select" wire:model.live="moment"><option value="today">{{ __('months.today') }}</option><option value="day">{{ __('months.choose_day') }}</option>
                @php($listed = array_filter($choices, fn ($k) => str_starts_with($k, 'm:'), ARRAY_FILTER_USE_KEY))
                @if($readAs?->month && ! isset($listed[$moment]))<option value="{{ $moment }}">{{ $readAs->label() }}</option>@endif
                @foreach($listed as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
            @if($moment === 'day')<div class="hc-field"><label class="hc-label" for="op-day">{{ __('months.day') }}</label><input id="op-day" class="hc-input" type="date" min="2021-01-01" max="{{ now()->toDateString() }}" wire:model.live="day"></div>@endif
        @endif
        @if($report === 'why')
            @foreach(['first', 'second'] as $side => $which)<div class="hc-field" wire:key="why-{{ $which }}"><label class="hc-label" for="op-{{ $which }}">{{ __('months.'.$which) }}</label><select id="op-{{ $which }}" class="hc-select" wire:model.live="{{ $which }}"><option value="today">{{ __('months.today') }}</option>
                @if($$which !== 'today' && ! isset($choices[$$which]))<option value="{{ $$which }}">{{ $moments[$side]->label() }}</option>@endif
                @foreach($choices as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>@endforeach
        @endif
        @if($report === 'compare')
            <div class="hc-field"><label class="hc-label" for="op-dist">{{ __('operations.distribution') }}</label><select id="op-dist" class="hc-select" wire:model.live="distribution.0"><option value="">{{ __('operations.choose') }}</option>@foreach($distributions as $d)<option value="{{ $d->id }}">{{ $d->name }}@if($d->distributed_on) — {{ substr($d->distributed_on, 0, 7) }}@endif</option>@endforeach</select></div>
        @endif
        @if(in_array($report, ['productivity', 'received_families'], true))
            <div class="hc-field"><label class="hc-label" for="op-from">{{ __('operations.from') }}</label><input id="op-from" class="hc-input" type="date" wire:model.live="from"></div>
            <div class="hc-field"><label class="hc-label" for="op-to">{{ __('operations.to') }}</label><input id="op-to" class="hc-input" type="date" wire:model.live="to"></div>
        @endif
    </x-filters.deck>
    @if($ready)<x-reports.stamp :at="$at"/>@endif

    @if(! $ready)
        <x-hc.card><x-hc.empty :title="__('operations.pick_distribution')" icon="chart">{{ __('operations.pick_distribution_hint') }}</x-hc.empty></x-hc.card>
    @elseif(in_array($report, ['age_gender', 'distribution_age_gender'], true))
        @php($t = $data['totals'])
        @if($readAs)<div style="margin-block-end:12px"><x-hc.alert type="info">{{ __($readAs->month ? 'months.note_kept' : ($report === 'age_gender' ? 'months.note_day' : 'months.note_distribution'), ['label' => $readAs->label()]) }}</x-hc.alert></div>@endif
        <div class="hc-tiles">
            @foreach([__('operations.total') => $t['total'], __('operations.male') => $t['male'], __('operations.female') => $t['female'], __($readAs && $report === 'age_gender' ? 'months.families_with_people' : 'operations.families_covered') => $data['families']] as $label => $value)
                <div class="hc-tile"><span>{{ $label }}</span><strong class="num ltr">{{ number_format($value) }}</strong></div>
            @endforeach
        </div>
        <div class="hc-report-grid">
            <x-reports.card :title="__('operations.reports.'.$report)" span="6">
                <x-reports.bars :rows="array_map(fn ($r) => [$r['label'], $r['male'], $r['female']], $data['rows'])" :series="[__('operations.male'), __('operations.female')]" :caption="__('operations.reports.'.$report)"/>
            </x-reports.card>
            <x-reports.card :title="__('operations.numbers')" span="6" class="is-whole" :note="__('operations.age_note', ['families' => number_format($data['families'])]).' '.__('months.press')">
                <div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('operations.reports.'.$report) }}</caption>
                    <thead><tr><th scope="col">{{ __('operations.age_range') }}</th><th scope="col" class="num">{{ __('operations.total') }}</th><th scope="col" class="num">{{ __('operations.male') }}</th><th scope="col" class="num">{{ __('operations.female') }}</th><th scope="col" class="num">{{ __('operations.unspecified') }}</th></tr></thead>
                    <tbody>@foreach($data['rows'] as $row)<tr wire:key="ag-{{ $loop->index }}"><td><bdi>{{ $row['label'] }}</bdi></td><td class="num">@include('livewire.reports.operations.number', ['of' => (string) $loop->index, 'label' => $row['label'], 'n' => $row['total']])</td><td class="num">{{ number_format($row['male']) }}</td><td class="num">{{ number_format($row['female']) }}</td><td class="num">{{ number_format($row['unspecified']) }}</td></tr>@endforeach</tbody>
                    <tfoot><tr><th scope="row">{{ __('operations.total') }}</th><th class="num">@include('livewire.reports.operations.number', ['of' => 'all', 'label' => __('operations.total'), 'n' => $t['total']])</th><th class="num">{{ number_format($t['male']) }}</th><th class="num">{{ number_format($t['female']) }}</th><th class="num">{{ number_format($t['unspecified']) }}</th></tr></tfoot></table></div>
            </x-reports.card>
        </div>
        @if($people)@include('livewire.reports.operations.names', ['title' => $names === 'all' ? __('operations.total') : ($data['rows'][(int) $names]['label'] ?? '')])@endif
    @elseif($report === 'why')
        @include('livewire.reports.operations.why')
        @if($people)@include('livewire.reports.operations.names', ['title' => $data['reasons'][$names]['label']])@endif
    @elseif($report === 'months')
        @include('livewire.reports.operations.months')
    @elseif($report === 'compare')
        <p style="margin-block-end:12px"><strong dir="auto">{{ $data['current']->name }}</strong> {{ substr((string) $data['current']->distributed_on, 0, 7) }} — {{ __('operations.previous') }}: <strong dir="auto">{{ $data['previous']?->name ?? __('operations.none') }}</strong> {{ substr((string) $data['previous']?->distributed_on, 0, 7) }}</p>
        <div class="hc-tiles">
            @foreach([__('operations.new_families') => $data['new']->count(), __('operations.dropped_families') => $data['dropped']->count(), __('operations.kept_families') => $data['kept']] as $label => $value)
                <div class="hc-tile"><span>{{ $label }}</span><strong class="num ltr">{{ number_format($value) }}</strong></div>
            @endforeach
        </div>
        <div class="hc-report-grid">
            @foreach(['new' => 'new_families', 'dropped' => 'dropped_families'] as $key => $title)
                <x-reports.card :title="__('operations.'.$title).' ('.$data[$key]->count().')'" span="6" wire:key="cmp-{{ $key }}">
                    <div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('operations.'.$title) }}</caption><thead><tr><th scope="col">{{ __('operations.family') }}</th><th scope="col">{{ __('operations.receiver') }}</th></tr></thead>
                        <tbody>@forelse($data[$key] as $f)<tr wire:key="cmp-{{ $key }}-{{ $f['code'] }}"><td class="ltr"><strong>{{ $f['code'] }}</strong></td><td dir="auto">{{ $f['receiver'] ?: '—' }}</td></tr>@empty<tr><td colspan="2" class="muted">{{ __('operations.none') }}</td></tr>@endforelse</tbody></table></div>
                </x-reports.card>
            @endforeach
        </div>
    @elseif($report === 'schedule')
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('operations.reports.schedule') }}</caption>
            <thead><tr><th scope="col">{{ __('operations.partner') }}</th><th scope="col">{{ __('operations.program') }}</th>@foreach($data['distributions'] as $id => $dn)<th scope="col" wire:key="sh-{{ $id }}">{{ $dn }}</th>@endforeach</tr></thead>
            <tbody>@forelse($data['rows'] as $row)<tr wire:key="sc-{{ $loop->index }}"><td><strong dir="auto">{{ $row['partner'] }}</strong></td><td>{{ $row['program'] }}</td>@foreach($row['cells'] as $cell)<td>{{ $cell ?? __('operations.no_date') }}</td>@endforeach</tr>@empty<tr><td colspan="{{ 2 + count($data['distributions']) }}"><x-hc.empty :title="__('operations.empty')" icon="calendar"/></td></tr>@endforelse</tbody></table></div></x-hc.card>
    @elseif($report === 'indicators')
        <div class="hc-report-grid">
            @foreach($data as $group => $items)
                {{-- counts of one population are shown against its total; the other groups have no common whole --}}
                @php($whole = in_array($group, ['families', 'people', 'visits', 'complaints'], true) ? (float) reset($items) : 0)
                <x-reports.card :title="__('operations.groups.'.$group)" :note="$group === 'distributions' ? __('operations.chart_cash_note') : null" span="4" wire:key="ig-{{ $group }}">
                    <dl class="hc-facts">
                        @foreach($items as $key => $value)
                            <div><dt>{{ __('operations.indicators.'.$key) }}</dt><dd class="num ltr">{{ is_int($value) ? number_format($value) : number_format((float) $value, 2) }}</dd>
                                @if($whole > 0 && ! $loop->first)<span class="hc-bar-track" aria-hidden="true"><span class="hc-bar s1" style="inline-size:{{ round(min(100, (float) $value * 100 / $whole), 2) }}%"></span></span>@endif</div>
                        @endforeach
                    </dl>
                </x-reports.card>
            @endforeach
        </div>
        <p class="muted">{{ __('operations.indicators_note') }}</p>
    @elseif($report === 'productivity')
        @if($data->isNotEmpty())
            <div class="hc-report-grid"><x-reports.card :title="__('operations.records')" span="12">
                <x-reports.bars :rows="$data->take(10)->map(fn ($r) => [$r->name, $r->records])->all()" :caption="__('operations.records')"/>
            </x-reports.card></div>
        @endif
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('operations.reports.productivity') }}</caption>
            <thead><tr><th scope="col">{{ __('operations.account') }}</th>@foreach(['families', 'people', 'visits', 'complaints', 'closed', 'receipts', 'events'] as $k)<th scope="col" class="num">{{ __('operations.cols.'.$k) }}</th>@endforeach</tr></thead>
            <tbody>@forelse($data as $row)<tr wire:key="pr-{{ $row->account_id }}"><td data-label="{{ __('operations.account') }}"><strong>{{ $row->name }}</strong></td>@foreach(['families', 'people', 'visits', 'complaints', 'closed', 'receipts', 'events'] as $k)<td class="num" data-label="{{ __('operations.cols.'.$k) }}">{{ number_format($row->{$k}) }}</td>@endforeach</tr>@empty<tr><td colspan="8"><x-hc.empty :title="__('operations.empty')" icon="user"/></td></tr>@endforelse</tbody></table></div></x-hc.card>
    @elseif($report === 'received_families')
        <div class="hc-tiles"><div class="hc-tile"><span>{{ __('operations.families_covered') }}</span><strong class="num ltr">{{ number_format($data->count()) }}</strong></div></div>
        <p class="muted" style="margin-block:8px">{{ __('operations.received_note') }}@if($data->count() > 500) {{ __('operations.first_500') }}@endif</p>
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table"><caption class="sr-only">{{ __('operations.reports.received_families') }}</caption>
            <thead><tr><th scope="col">{{ __('operations.family') }}</th><th scope="col">{{ __('operations.receiver') }}</th><th scope="col" class="num">{{ __('operations.times_received') }}</th><th scope="col">{{ __('operations.received_dates') }}</th></tr></thead>
            <tbody>@forelse($data->take(500) as $row)<tr wire:key="rf-{{ $row->id }}"><td class="ltr"><strong>{{ $row->code }}</strong></td><td dir="auto">{{ $row->receiver ?: '—' }}</td><td class="num">{{ number_format($row->times) }}</td><td class="num ltr">{{ $row->dates }}</td></tr>@empty<tr><td colspan="4"><x-hc.empty :title="__('operations.empty')" icon="user"/></td></tr>@endforelse</tbody></table></div></x-hc.card>
    @endif
</div>
