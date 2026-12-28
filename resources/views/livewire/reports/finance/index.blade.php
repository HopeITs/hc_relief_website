{{-- T20: finance report over approved payout lists. Cash is money, in-kind is quantities (never summed together); the workbook has a sheet per partner list. --}}
@php($ar = app()->getLocale() === 'ar')
@php($fmt = fn ($v) => number_format((float) $v, 2))
@php($t = $report['totals'])
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('finance.title') }}</h1><p>{{ __('finance.intro') }}</p></div>
    </header>

    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown">
        @if($centers->count() > 1)
        <div class="hc-field"><label class="hc-label" for="fin-center">{{ __('finance.center') }}</label>
            <select id="fin-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select></div>
        @endif
        <div class="hc-field"><label class="hc-label" for="fin-by">{{ __('finance.by') }}</label>
            <select id="fin-by" class="hc-select" wire:model.live="by">@foreach(\App\Services\Reports\Finance\FinanceReport::GROUPS as $g)<option value="{{ $g }}">{{ __('finance.by_'.$g) }}</option>@endforeach</select></div>
        <div class="hc-field"><label class="hc-label" for="fin-then">{{ __('finance.then') }}</label>
            <select id="fin-then" class="hc-select" wire:model.live="then"><option value="">{{ __('finance.then_none') }}</option>@foreach(\App\Services\Reports\Finance\FinanceReport::GROUPS as $g)@if($g !== $report['by'])<option value="{{ $g }}">{{ __('finance.by_'.$g) }}</option>@endif @endforeach</select></div>
    </x-filters.deck>
    <div class="hc-fin-head">
        <x-reports.stamp :at="$at"/>
        @if($canExport && $report['rows']->isNotEmpty())
        @php($file = fn ($format) => route('reports.finance.summary', array_filter(['locale' => app()->getLocale(), 'center' => $centerId, 'by' => $report['by'], 'then' => $report['then'], 'kind' => $kind, 'year' => $year, 'program' => $program, 'budget' => $budget, 'partner' => $partner, 'city' => $city, 'place' => $place, 'format' => $format])))
        <div class="hc-fin-files" role="group" aria-label="{{ __('finance.export_report') }}">
            <span class="hc-hint">{{ __('finance.export_report') }}</span>
            <x-hc.button variant="secondary" size="sm" icon="download" :href="$file('xlsx')">Excel</x-hc.button>
            <x-hc.button variant="secondary" size="sm" icon="printer" :href="$file('pdf')" target="_blank" rel="noopener">PDF</x-hc.button>
            <x-hc.button variant="secondary" size="sm" icon="download" :href="$file('csv')">CSV</x-hc.button>
        </div>
        @endif
    </div>

    <x-hc.figures class="hc-tiles">
        @foreach(['cash_planned' => $fmt($t['cash_planned']), 'cash_delivered' => $fmt($t['cash_delivered']), 'cash_pending' => $fmt($t['cash_pending']), 'incoming' => $fmt($t['incoming']), 'admin' => $fmt($t['admin']), 'received_families' => number_format($t['received_families'])] as $key => $value)
            <div class="hc-tile"><span>{{ __('finance.'.$key) }}</span><x-hc.figure class="num" :value="$value"/>@if($key === 'received_families')<small>{{ __('finance.families') }}: {{ number_format($t['families']) }}</small>@endif</div>
        @endforeach
    </x-hc.figures>
    @if($report['rows']->isNotEmpty() && (float) $t['cash_planned'] > 0)
        <div class="hc-report-grid">
            <x-reports.card :title="__('finance.chart')" span="12">
                <x-reports.bars :rows="$report['rows']->map(fn ($r) => [filled($r->label) ? $r->label : $r->key, $r->cash_planned, $r->cash_delivered])->values()->all()" :series="[__('finance.cash_planned'), __('finance.cash_delivered')]" :caption="__('finance.chart')"/>
            </x-reports.card>
        </div>
    @endif

    <x-hc.card flush>
        <div class="hc-table-wrap">
            <table class="hc-table stack hc-fin-table">
                <caption class="sr-only">{{ __('finance.title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('finance.group') }}</th><th scope="col">{{ __('finance.distributions') }}</th><th scope="col">{{ __('finance.lists') }}</th><th scope="col">{{ __('finance.families') }}</th><th scope="col">{{ __('finance.received_families') }}</th>
                    <th scope="col">{{ __('finance.cash_planned') }}</th><th scope="col">{{ __('finance.cash_delivered') }}</th><th scope="col">{{ __('finance.cash_pending') }}</th><th scope="col">{{ __('finance.incoming') }}</th><th scope="col">{{ __('finance.admin') }}</th>
                </tr></thead>
                <tbody>
                @forelse($report['rows'] as $row)
                    @foreach([$row, ...$row->parts] as $line)
                    <tr wire:key="fin-{{ $row->key }}-{{ $line->key }}-{{ $loop->index }}" @class(['hc-fin-part' => ! $loop->first])>
                        <td data-label="{{ __('finance.group') }}">@if($loop->first)<strong dir="auto">{{ $line->label }}</strong>@else<span dir="auto">{{ $line->label }}</span>@endif</td>
                        <td data-label="{{ __('finance.distributions') }}">{{ $line->distributions }}</td><td data-label="{{ __('finance.lists') }}">{{ $line->lists }}</td>
                        <td data-label="{{ __('finance.families') }}">{{ number_format($line->families) }}</td><td data-label="{{ __('finance.received_families') }}">{{ number_format($line->received_families) }}</td>
                        <td data-label="{{ __('finance.cash_planned') }}" class="ltr">{{ $fmt($line->cash_planned) }}</td><td data-label="{{ __('finance.cash_delivered') }}" class="ltr">{{ $fmt($line->cash_delivered) }}</td>
                        <td data-label="{{ __('finance.cash_pending') }}" class="ltr">{{ $fmt($line->cash_pending) }}</td><td data-label="{{ __('finance.incoming') }}" class="ltr">{{ $fmt($line->incoming) }}</td><td data-label="{{ __('finance.admin') }}" class="ltr">{{ $fmt($line->admin) }}</td>
                    </tr>
                    @endforeach
                @empty
                    <tr><td colspan="10"><x-hc.empty :title="__('finance.empty')" icon="chart">{{ __('finance.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
                @if($report['rows']->isNotEmpty())
                <tfoot><tr>
                    <th scope="row">{{ __('finance.totals') }}</th><th>{{ $t['distributions'] }}</th><th>{{ $t['lists'] }}</th><th>{{ number_format($t['families']) }}</th><th>{{ number_format($t['received_families']) }}</th>
                    <th class="ltr">{{ $fmt($t['cash_planned']) }}</th><th class="ltr">{{ $fmt($t['cash_delivered']) }}</th><th class="ltr">{{ $fmt($t['cash_pending']) }}</th><th class="ltr">{{ $fmt($t['incoming']) }}</th><th class="ltr">{{ $fmt($t['admin']) }}</th>
                </tr></tfoot>
                @endif
            </table>
        </div>
    </x-hc.card>

    <x-hc.card style="margin-block-start:16px">
        <h2 style="margin-block-end:8px">{{ __('finance.in_kind') }}</h2>
        @if($report['in_kind']->isEmpty())
            <p class="muted">{{ __('finance.no_in_kind') }}</p>
        @else
        <div class="hc-table-wrap"><table class="hc-table stack">
            <thead><tr><th scope="col">{{ __('finance.group') }}</th><th scope="col">{{ __('finance.item') }}</th><th scope="col">{{ __('finance.unit') }}</th><th scope="col">{{ __('finance.planned_qty') }}</th><th scope="col">{{ __('finance.delivered_qty') }}</th></tr></thead>
            <tbody>@foreach($report['in_kind'] as $i)
                <tr wire:key="ik-{{ $i->key }}-{{ $loop->index }}"><td data-label="{{ __('finance.group') }}" dir="auto">{{ $i->label }}</td><td data-label="{{ __('finance.item') }}" dir="auto">{{ $i->item_name }}</td><td data-label="{{ __('finance.unit') }}" dir="auto">{{ $i->unit }}</td>
                    <td data-label="{{ __('finance.planned_qty') }}" class="ltr">{{ rtrim(rtrim($i->planned, '0'), '.') }}</td><td data-label="{{ __('finance.delivered_qty') }}" class="ltr">{{ rtrim(rtrim($i->delivered, '0'), '.') }}</td></tr>
            @endforeach</tbody>
        </table></div>
        @endif
    </x-hc.card>

    @if($mismatches !== null)
    <x-hc.card style="margin-block-start:16px">
        <h2 style="margin-block-end:8px">{{ __('finance.reconcile') }}</h2>
        @if($mismatches->isEmpty())
            <x-hc.alert type="success">{{ __('finance.reconcile_ok') }}</x-hc.alert>
        @else
            <x-hc.alert type="danger">{{ __('finance.reconcile_diff') }}
                <ul style="margin:8px 0 0">@foreach($mismatches as $m)<li dir="auto">{{ $m->label }}: @foreach($m->differences as $field => $pair){{ __('finance.'.($field === 'delivered' ? 'cash_delivered' : $field)) }} <span class="ltr">{{ $fmt($pair[0]) }} ≠ {{ $fmt($pair[1]) }}</span>@if(!$loop->last)، @endif @endforeach</li>@endforeach</ul>
            </x-hc.alert>
        @endif
    </x-hc.card>
    @endif

    @if($canExport)
    <x-hc.card style="margin-block-start:16px">
        <h2 style="margin-block-end:4px">{{ __('finance.export') }}</h2>
        <p class="hc-hint" style="margin-block-end:12px">{{ __('finance.export_hint') }}</p>
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($oneYear !== null)
            <x-hc.button variant="secondary" icon="download" :href="route('reports.finance.export', ['locale' => app()->getLocale(), 'center' => $centerId, 'year' => $oneYear])">{{ __('finance.export_year') }} ({{ $oneYear }})</x-hc.button>
            <x-hc.button variant="ghost" icon="printer" :href="route('reports.finance.export', ['locale' => app()->getLocale(), 'center' => $centerId, 'year' => $oneYear, 'format' => 'pdf'])">PDF</x-hc.button>
            @endif
            @if($distributions->isNotEmpty())
            <div class="hc-field"><label class="hc-label" for="fin-dist">{{ __('finance.export_distribution') }}</label>
                <select id="fin-dist" class="hc-select" wire:model.live="exportDistribution"><option value="">{{ __('finance.choose_distribution') }}</option>@foreach($distributions as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
            @if($exportDistribution !== '')
            <x-hc.button icon="download" :href="route('reports.finance.export', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $exportDistribution])">{{ __('finance.export_go') }}</x-hc.button>
            <x-hc.button variant="ghost" icon="printer" :href="route('reports.finance.export', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $exportDistribution, 'format' => 'pdf'])">PDF</x-hc.button>
            @endif
            @endif
        </div>
    </x-hc.card>
    @endif
</div>
