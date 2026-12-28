{{-- Payout rows from the desktop that have no family: the team enters the family code. --}}
<div class="distribution-screen">
    @include('livewire.distributions.setup.styles')
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('orphans.title') }}</h1><p>{{ __('orphans.intro') }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <x-hc.button variant="secondary" icon="table" :href="route('distributions.orphans.csv', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('orphans.download') }}</x-hc.button>
            <x-hc.button variant="secondary" icon="layers" :href="route('distribution-lists.index', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('distributions.lists_title') }}</x-hc.button>
        </div>
    </header>
    @if($message)<div style="margin-block-end:16px"><x-hc.alert type="success">{{ $message }}</x-hc.alert></div>@endif
    @if($problems)<div style="margin-block-end:16px"><x-hc.alert type="danger"><ul style="margin:0;padding-inline-start:18px">@foreach($problems as $p)<li>{{ $p }}</li>@endforeach</ul></x-hc.alert></div>@endif
    @if($totals['count'] > 0)
        <div style="margin-block-end:16px"><x-hc.alert type="warning">{{ __('orphans.warning', ['n' => number_format($totals['count']), 'received' => number_format($totals['received']), 'amount' => number_format((float) $totals['amount'])]) }}</x-hc.alert></div>
    @endif
    <x-hc.card>
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:end">
            <div class="hc-field"><label class="hc-label" for="orph-year">{{ __('distributions.year') }}</label>
                <select id="orph-year" class="hc-select" wire:model.live="year"><option value="">{{ __('catalogue.all') }}</option>@foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></div>
            <div class="hc-field"><label class="hc-label" for="orph-q">{{ __('catalogue.search') }}</label><input id="orph-q" class="hc-input" dir="auto" wire:model.live.debounce.300ms="search"></div>
            @if($canManage)
            <form wire:submit="import" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">
                <div class="hc-field"><label class="hc-label" for="orph-file">{{ __('orphans.upload') }}</label><input id="orph-file" type="file" class="hc-input" accept=".csv,text/csv" wire:model="upload"></div>
                <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled">{{ __('orphans.apply_file') }}</x-hc.button>
            </form>
            @endif
        </div>
        <p class="hc-hint" style="margin-block-start:8px">{{ __('orphans.file_hint') }}</p>
    </x-hc.card>
    <x-hc.card flush>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('orphans.title') }}</caption>
                <thead><tr><th scope="col">{{ __('orphans.row') }}</th><th scope="col">{{ __('orphans.distribution') }}</th><th scope="col">{{ __('orphans.date') }}</th><th scope="col">{{ __('orphans.partner') }}</th><th scope="col">{{ __('orphans.members') }}</th><th scope="col">{{ __('orphans.amount') }}</th><th scope="col">{{ __('orphans.received') }}</th><th scope="col">{{ __('orphans.family_code') }}</th></tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr wire:key="orph-{{ $row->id }}">
                        <td data-label="{{ __('orphans.row') }}">{{ $row->id }}</td>
                        <td data-label="{{ __('orphans.distribution') }}" dir="auto">{{ $row->distribution_name }}</td>
                        <td data-label="{{ __('orphans.date') }}">{{ substr((string) $row->distributed_on, 0, 7) }}</td>
                        <td data-label="{{ __('orphans.partner') }}" dir="auto">{{ $row->partner_name }}@if($row->manual_reason)<div class="hc-hint">{{ $row->manual_reason }}</div>@endif</td>
                        <td data-label="{{ __('orphans.members') }}">{{ $row->members_count }}</td>
                        <td data-label="{{ __('orphans.amount') }}">{{ number_format((float) $row->amount) }}</td>
                        <td data-label="{{ __('orphans.received') }}"><x-hc.badge :tone="$row->is_received ? 'ok' : 'warn'">{{ __($row->is_received ? 'orphans.yes' : 'orphans.no') }}</x-hc.badge></td>
                        <td class="full">@if($canManage)
                            <form wire:submit="save({{ $row->id }})" style="display:flex;gap:6px">
                                <input class="hc-input" dir="ltr" style="max-width:140px" maxlength="40" aria-label="{{ __('orphans.family_code') }}" placeholder="{{ $row->pending_code ?? 'E0001' }}" wire:model="codes.{{ $row->id }}">
                                <x-hc.button type="submit" size="sm" wire:loading.attr="disabled">{{ __('catalogue.save') }}</x-hc.button>
                            </form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-hc.empty :title="__('orphans.empty')" icon="check">{{ __('orphans.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding:12px">{{ $rows->links() }}</div>
    </x-hc.card>
</div>
