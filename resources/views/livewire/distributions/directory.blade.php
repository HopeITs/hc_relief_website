@php($ar = app()->getLocale() === 'ar')
@php($name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar))
<div class="distribution-screen">
    @include('livewire.distributions.setup.styles')
    <header class="hc-page-head">
        <div><h1>{{ __('distributions.lists_title') }}</h1><p>{{ __('distributions.lists_intro') }}</p></div>
        <div class="distribution-shortcuts">
            @if($canCreate)<x-hc.button icon="plus" :href="route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'new' => 1])">{{ __('distributions.new_title') }}</x-hc.button>@endif
            <x-hc.button variant="secondary" icon="wallet" :href="route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('distributions.title') }}</x-hc.button>
            @if($canPartners)<x-hc.button variant="secondary" icon="layers" :href="route('partners.index', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('hc.nav_partners') }}</x-hc.button>@endif
        </div>
    </header>
    @if($selectedPartner || $selectedDistribution)
        <nav class="distribution-context" aria-label="{{ __('distributions.navigation') }}">
            <a class="row-link" href="{{ route('distribution-lists.index', ['locale' => app()->getLocale(), 'center' => $centerId]) }}">{{ __('distributions.all_lists') }}</a>
            @if($selectedPartner)<strong dir="auto">{{ $name($selectedPartner) }}</strong>@endif
            @if($selectedDistribution)<strong dir="auto">{{ $selectedDistribution->name }}</strong>@endif
            @if($selectedPartner && $canPartners)<x-hc.button variant="secondary" size="sm" :href="route('partners.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $selectedPartner->id])">{{ __('distributions.partner_profile') }}</x-hc.button>@endif
            @if($selectedPartner && $canBalances)<x-hc.button variant="secondary" size="sm" :href="route('balances.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $selectedPartner->id])">{{ __('hc.nav_balances') }}</x-hc.button>@endif
            @if($selectedDistribution)<x-hc.button variant="secondary" size="sm" :href="route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $selectedDistribution->id])">{{ __('distributions.partners_lists') }}</x-hc.button>@endif
        </nav>
    @endif
    <x-hc.card flush>
        <div class="distribution-filters">
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="lists-center">{{ __('distributions.center') }}</label><select id="lists-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $name($c) }}</option>@endforeach</select></div>@endif
            <div class="hc-field"><label class="hc-label" for="lists-partner">{{ __('hc.nav_partners') }}</label><select id="lists-partner" class="hc-select" wire:model.live="partner"><option value="">{{ __('distributions.all') }}</option>@foreach($partners as $p)<option value="{{ $p->id }}">{{ $name($p) }}{{ $p->is_active ? '' : ' — '.__('partners.statuses.inactive') }}</option>@endforeach</select></div>
            <div class="hc-field"><label class="hc-label" for="lists-distribution">{{ __('distributions.distribution_filter') }}</label><select id="lists-distribution" class="hc-select" wire:model.live="distribution"><option value="">{{ __('distributions.all') }}</option>@foreach($distributions as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
            <div class="hc-field"><label class="hc-label" for="lists-year">{{ __('distributions.year') }}</label><select id="lists-year" class="hc-select" wire:model.live="year"><option value="">{{ __('distributions.all') }}</option>@foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></div>
            <div class="hc-field"><label class="hc-label" for="lists-month">{{ __('distributions.month') }}</label><select id="lists-month" class="hc-select" wire:model.live="month"><option value="">{{ __('distributions.all') }}</option>@foreach(range(1, 12) as $m)<option value="{{ $m }}">{{ \Illuminate\Support\Carbon::create(2000, $m, 1)->locale(app()->getLocale())->translatedFormat('F') }} ({{ $m }})</option>@endforeach</select></div>
            <div class="hc-field"><label class="hc-label" for="lists-state">{{ __('distributions.list_state') }}</label><select id="lists-state" class="hc-select" wire:model.live="state"><option value="">{{ __('distributions.all') }}</option>@foreach(\App\Services\Distributions\ListDirectory::STATES as $s)<option value="{{ $s }}">{{ __('payouts.state_'.$s) }}</option>@endforeach</select></div>
            @if($partner !== '' || $distribution !== '' || $year !== '' || $state !== '' || $month !== '')<x-hc.button variant="secondary" wire:click="clearFilters">{{ __('distributions.clear_filters') }}</x-hc.button>@endif
        </div>
        @if($canExport && $rows->total() > 0)
        @php($pageIds = collect($rows->items())->where('list_approved', true)->pluck('id')->values())
        <div class="distribution-export">
            <div class="hc-field"><label class="hc-label" for="lists-rows">{{ __('distributions.rows_filter') }}</label><select id="lists-rows" class="hc-select" wire:model="rowsOnly"><option value="">{{ __('distributions.rows_all') }}</option><option value="received">{{ __('distributions.rows_received') }}</option><option value="pending">{{ __('distributions.rows_pending') }}</option></select></div>
            <div class="distribution-export-group"><span class="hc-label">{{ __('distributions.export_filtered') }}</span><div>
                <x-hc.button variant="secondary" size="sm" icon="table" wire:click="export('xlsx')">Excel</x-hc.button>
                <x-hc.button variant="secondary" size="sm" icon="printer" wire:click="export('pdf')">PDF</x-hc.button></div></div>
            <div class="distribution-export-group"><span class="hc-label">{{ __('distributions.export_selected', ['count' => count($selected)]) }}</span><div>
                <x-hc.button size="sm" icon="table" wire:click="export('xlsx', true)" :disabled="$selected === []">Excel</x-hc.button>
                <x-hc.button variant="secondary" size="sm" icon="printer" wire:click="export('pdf', true)" :disabled="$selected === []">PDF</x-hc.button>
                @if($pageIds->isNotEmpty())<x-hc.button variant="ghost" size="sm" icon="check" wire:click="selectPage({{ $pageIds->toJson() }})">{{ __('distributions.select_page') }}</x-hc.button>@endif</div></div>
            <p class="hc-hint">{{ __('distributions.export_hint') }}</p>
        </div>
        @endif
        <div class="hc-table-wrap"><table class="hc-table stack">
            <caption class="sr-only">{{ __('distributions.lists_title') }}</caption>
            <thead><tr>@if($canExport)<th scope="col"><span class="sr-only">{{ __('distributions.select') }}</span></th>@endif @foreach(['distribution_filter', 'partner_profile', 'fields.program_id', 'fields.distributed_on', 'list_state', 'list_rows'] as $label)<th scope="col">{{ __('distributions.'.$label) }}</th>@endforeach<th scope="col"><span class="sr-only">{{ __('distributions.actions') }}</span></th></tr></thead>
            <tbody>
                @forelse($rows as $row)
                    @php($listState = $row->receipt_approved ? 'receipt_approved' : ($row->list_approved ? 'approved' : 'draft'))
                    <tr wire:key="directory-list-{{ $row->id }}">
                        @if($canExport)<td data-label="{{ __('distributions.select') }}">@if($row->list_approved)<input type="checkbox" value="{{ $row->id }}" wire:model.live="selected" aria-label="{{ __('distributions.select') }}: {{ $row->distribution_name }} — {{ $name($row) }}">@endif</td>@endif
                        <td data-label="{{ __('distributions.distribution_filter') }}"><a class="row-link" dir="auto" href="{{ route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $row->distribution_id]) }}">{{ $row->distribution_name }}</a></td>
                        <td data-label="{{ __('distributions.partner_profile') }}">@if($row->partner_id)<a class="row-link" dir="auto" href="{{ route('distribution-lists.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $row->partner_id]) }}">{{ $name($row) }}</a>@else<span dir="auto">{{ $name($row) }}</span>@endif</td>
                        <td data-label="{{ __('distributions.fields.program_id') }}"><bdi dir="ltr">{{ $row->program_code ?: '—' }}</bdi></td>
                        <td data-label="{{ __('distributions.fields.distributed_on') }}"><bdi dir="ltr">{{ $row->distributed_on ? substr($row->distributed_on, 0, 10) : '—' }}</bdi></td>
                        <td data-label="{{ __('distributions.list_state') }}"><x-hc.badge :tone="$listState === 'draft' ? 'warn' : 'ok'">{{ __('payouts.state_'.$listState) }}</x-hc.badge></td>
                        <td data-label="{{ __('distributions.list_rows') }}">{{ number_format($row->rows_count) }}</td>
                        <td class="full"><x-hc.button size="sm" icon="clipboard" :href="route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $row->id])">{{ __('distributions.open_list') }}</x-hc.button></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-hc.empty :title="__('distributions.lists_empty')" icon="clipboard">{{ __('distributions.lists_empty_hint') }}</x-hc.empty><div class="distribution-empty-actions"><x-hc.button variant="secondary" :href="route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId] + ($selectedDistribution ? ['distribution' => $selectedDistribution->id] : []))">{{ __('distributions.partners_lists') }}</x-hc.button></div></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($rows->hasPages())<div class="distribution-pages">{{ $rows->links() }}</div>@endif
    </x-hc.card>
</div>
