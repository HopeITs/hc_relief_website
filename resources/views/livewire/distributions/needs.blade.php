{{-- Schema v9: what has to be prepared for an in-kind distribution. --}}
@php($ar = app()->getLocale() === 'ar')
@php($export = ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $distributionId] + ($chosen ? ['list' => $chosen] : []))
<div class="dist-screen">
    <header class="hc-page-head">
        <div>
            <nav class="dist-back" aria-label="{{ __('distributions.navigation') }}"><x-hc.button variant="secondary" size="sm" :href="route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $distributionId, 'stage' => 'lists'])">{{ __('catalogue.back') }}</x-hc.button></nav>
            <h1 dir="auto">{{ __('catalogue.needs_title') }} — {{ $distribution->name }}</h1>
            <p>{{ __('catalogue.needs_intro') }}</p>
        </div>
        @if($canExport)
        <div class="dist-actions">
            <x-hc.button variant="secondary" icon="download" :href="route('distributions.needs.export', $export + ['format' => 'xlsx'])">{{ __('catalogue.excel') }}</x-hc.button>
            <x-hc.button variant="secondary" icon="printer" :href="route('distributions.needs.export', $export + ['format' => 'pdf'])" target="_blank" rel="noopener">{{ __('catalogue.print') }}</x-hc.button>
        </div>
        @endif
    </header>

    <x-hc.card flush>
        <div class="hc-toolbar pay-bar">
            <div class="hc-field"><label class="hc-label" for="needs-list">{{ __('catalogue.list') }}</label>
                <select id="needs-list" class="hc-select" wire:model.live="list">
                    <option value="">{{ __('catalogue.all_lists') }}</option>
                    @foreach($lists as $l)<option value="{{ $l->id }}">{{ $ar ? $l->name_ar : ($l->name_en ?: $l->name_ar) }}</option>@endforeach
                </select></div>
            <p class="hc-hint">{{ __('catalogue.families') }}: {{ __('catalogue.approved') }} {{ number_format($families['approved']) }} · {{ __('catalogue.draft') }} {{ number_format($families['draft']) }}</p>
        </div>
        @if($items === [])
            <x-hc.empty :title="__('catalogue.needs_empty')" icon="clipboard">{{ __('catalogue.needs_empty_hint') }}</x-hc.empty>
        @else
        <h2 class="pay-title pay-table-title">{{ __('catalogue.items_section') }}</h2>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('catalogue.items_section') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('catalogue.category') }}</th><th scope="col">{{ __('catalogue.item') }}</th><th scope="col">{{ __('catalogue.unit') }}</th>
                    <th scope="col">{{ __('catalogue.approved') }}</th><th scope="col">{{ __('catalogue.draft') }}</th><th scope="col">{{ __('catalogue.total') }}</th>
                </tr></thead>
                <tbody>
                @foreach($items as $item)
                    <tr wire:key="need-{{ md5($item['item_name'].'|'.$item['unit']) }}">
                        <td data-label="{{ __('catalogue.category') }}" dir="auto">{{ $item['category'] ?? '—' }}</td>
                        <td data-label="{{ __('catalogue.item') }}" dir="auto"><strong>{{ $item['item_name'] }}</strong></td>
                        <td data-label="{{ __('catalogue.unit') }}" dir="auto">{{ $item['unit'] }}</td>
                        <td data-label="{{ __('catalogue.approved') }}" class="ltr">{{ $item['approved'] }}</td>
                        <td data-label="{{ __('catalogue.draft') }}" class="ltr">{{ $item['draft'] }}</td>
                        <td data-label="{{ __('catalogue.total') }}" class="ltr"><strong>{{ $item['total'] }}</strong></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </x-hc.card>

    @if($kits !== [])
    <div class="dist-after">
    <x-hc.card flush>
        <h2 class="pay-title pay-table-title">{{ __('catalogue.kits_section') }}</h2>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('catalogue.kits_section') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('catalogue.kit') }}</th><th scope="col">{{ __('catalogue.approved') }}</th><th scope="col">{{ __('catalogue.draft') }}</th>
                    <th scope="col">{{ __('catalogue.total') }}</th><th scope="col">{{ __('catalogue.per_family') }}</th>
                </tr></thead>
                <tbody>
                @foreach($kits as $kit)
                    <tr wire:key="kit-{{ md5($kit['kit']) }}">
                        <td data-label="{{ __('catalogue.kit') }}" dir="auto"><strong>{{ $kit['kit'] }}</strong></td>
                        <td data-label="{{ __('catalogue.approved') }}" class="ltr">{{ $kit['approved'] }}</td>
                        <td data-label="{{ __('catalogue.draft') }}" class="ltr">{{ $kit['draft'] }}</td>
                        <td data-label="{{ __('catalogue.total') }}" class="ltr"><strong>{{ $kit['total'] }}</strong></td>
                        <td data-label="{{ __('catalogue.per_family') }}">@foreach($kit['spread'] as $count => $n)<div>{{ __('catalogue.spread', ['families' => $n, 'count' => $count]) }}</div>@endforeach</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-hc.card>
    </div>
    @endif
</div>
