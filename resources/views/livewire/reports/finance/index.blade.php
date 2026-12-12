{{-- T20: finance report over approved payout lists. Cash is money, in-kind is quantities (never summed together); the workbook has a sheet per partner list. --}}
@php($ar = app()->getLocale() === 'ar')
@php($fmt = fn ($v) => number_format((float) $v, 2))
@php($t = $report['totals'])
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('finance.title') }}</h1><p>{{ __('finance.intro') }}</p></div>
    </header>

    <x-hc.card flush>
        <div class="hc-toolbar" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($centers->count() > 1)
            <div class="hc-field"><label class="hc-label" for="fin-center">{{ __('finance.center') }}</label>
                <select id="fin-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select></div>
            @endif
            <div class="hc-field"><label class="hc-label" for="fin-by">{{ __('finance.by') }}</label>
                <select id="fin-by" class="hc-select" wire:model.live="by"><option value="partner">{{ __('finance.by_partner') }}</option><option value="program">{{ __('finance.by_program') }}</option><option value="year">{{ __('finance.by_year') }}</option><option value="budget">{{ __('finance.by_budget') }}</option></select></div>
            <div class="hc-field"><label class="hc-label" for="fin-year">{{ __('finance.year') }}</label>
                <select id="fin-year" class="hc-select" wire:model.live="year"><option value="">{{ __('finance.all_years') }}</option>@foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></div>
            <div class="hc-field"><label class="hc-label" for="fin-program">{{ __('finance.program') }}</label>
                <select id="fin-program" class="hc-select" wire:model.live="program"><option value="">{{ __('finance.all_programs') }}</option>@foreach($programs as $p)<option value="{{ $p->id }}">{{ $p->code }} — {{ $ar ? $p->name_ar : ($p->name_en ?: $p->name_ar) }}</option>@endforeach</select></div>
            @if($budgets->isNotEmpty())
            <div class="hc-field"><label class="hc-label" for="fin-budget">{{ __('finance.budget') }}</label>
                <select id="fin-budget" class="hc-select" wire:model.live="budget"><option value="">{{ __('finance.all_budgets') }}</option>@foreach($budgets as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
            @endif
        </div>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('finance.title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('finance.group') }}</th><th scope="col">{{ __('finance.distributions') }}</th><th scope="col">{{ __('finance.lists') }}</th><th scope="col">{{ __('finance.families') }}</th><th scope="col">{{ __('finance.received_families') }}</th>
                    <th scope="col">{{ __('finance.cash_planned') }}</th><th scope="col">{{ __('finance.cash_delivered') }}</th><th scope="col">{{ __('finance.cash_pending') }}</th><th scope="col">{{ __('finance.incoming') }}</th><th scope="col">{{ __('finance.admin') }}</th>
                </tr></thead>
                <tbody>
                @forelse($report['rows'] as $row)
                    <tr wire:key="fin-{{ $row->key }}">
                        <td data-label="{{ __('finance.group') }}"><strong dir="auto">{{ $row->label }}</strong></td>
                        <td data-label="{{ __('finance.distributions') }}">{{ $row->distributions }}</td><td data-label="{{ __('finance.lists') }}">{{ $row->lists }}</td>
                        <td data-label="{{ __('finance.families') }}">{{ number_format($row->families) }}</td><td data-label="{{ __('finance.received_families') }}">{{ number_format($row->received_families) }}</td>
                        <td data-label="{{ __('finance.cash_planned') }}" class="ltr">{{ $fmt($row->cash_planned) }}</td><td data-label="{{ __('finance.cash_delivered') }}" class="ltr">{{ $fmt($row->cash_delivered) }}</td>
                        <td data-label="{{ __('finance.cash_pending') }}" class="ltr">{{ $fmt($row->cash_pending) }}</td><td data-label="{{ __('finance.incoming') }}" class="ltr">{{ $fmt($row->incoming) }}</td><td data-label="{{ __('finance.admin') }}" class="ltr">{{ $fmt($row->admin) }}</td>
                    </tr>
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
            @if($year !== '' && $year !== null)
            <x-hc.button variant="secondary" icon="download" :href="route('reports.finance.export', ['locale' => app()->getLocale(), 'center' => $centerId, 'year' => $year])">{{ __('finance.export_year') }} ({{ $year }})</x-hc.button>
            <x-hc.button variant="ghost" icon="printer" :href="route('reports.finance.export', ['locale' => app()->getLocale(), 'center' => $centerId, 'year' => $year, 'format' => 'pdf'])">PDF</x-hc.button>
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
