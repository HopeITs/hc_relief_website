<div class="family-screen">
    @include('livewire.families.styles')
    @vite('resources/js/family-map.js')
    <header class="hc-page-head is-list">
        <h1>{{ __('family-ui.map_title') }}</h1>
        <x-hc.button icon="back" variant="secondary" :href="route('families.index', ['locale' => app()->getLocale()])">{{ __('family-ui.back') }}</x-hc.button>
    </header>
    <x-hc.card>
        <div class="hc-map-bar" role="search">
            <label class="sr-only" for="family-map-search">{{ __('tables.search') }}</label>
            <div class="hc-ts-box"><x-hc.icon name="search" :size="18"/><input id="family-map-search" type="search" class="hc-input hc-ts-search" dir="auto" wire:model.live.debounce.400ms="search" maxlength="{{ \App\Support\TableTools\TableSearch::MAX_LENGTH }}" placeholder="{{ __('family-ui.search') }}" autocomplete="off"></div>
            <button type="button" class="hc-btn hc-btn-secondary" x-data x-on:click="$dispatch('family-map-filters')" aria-controls="family-map-filters"><x-hc.icon name="filter" :size="16"/>{{ __('tables.filters') }}@if($table->state->filters !== [])<span class="hc-filter-count num">{{ count($table->state->filters) }}</span>@endif</button>
            @if($search !== '' || $filters !== [])<x-hc.button icon="x" variant="secondary" wire:click="clearFilters">{{ __('tables.clear') }}</x-hc.button>@endif
        </div>
        <x-table.filters :table="$table" id="family-map"/>
        <p role="status" class="hc-hint" style="margin-block-start:16px">{{ __('family-ui.map_count', ['mapped' => number_format(count($points)), 'total' => number_format($total)]) }}</p>
        @if($points !== [])
            <div wire:key="family-locations-{{ hash('xxh128', json_encode($points)) }}" wire:ignore>
                <family-locations-map data-points="{{ json_encode($points) }}" open-label="{{ __('family-ui.map_open') }}" loading-label="{{ __('family-ui.map_loading') }}" error-label="{{ __('family-ui.map_retry') }}" hint="{{ __('family-ui.map_family_hint') }}"></family-locations-map>
            </div>
            <p class="hc-hint">{{ __('family-ui.map_external') }}</p>
            <section aria-labelledby="mapped-families-title" style="margin-block-start:20px">
                <h2 id="mapped-families-title">{{ __('family-ui.title') }}</h2>
                <ul style="display:flex;flex-wrap:wrap;gap:12px 24px;padding-inline-start:20px;margin-block:12px">
                    @foreach($mappedFamilies as $family)
                        <li wire:key="map-family-link-{{ $family['url'] }}"><a class="row-link ltr" href="{{ $family['url'] }}">{{ $family['code'] }}</a></li>
                    @endforeach
                </ul>
                <x-hc.live-pager :rows="$mappedFamilies"/>
            </section>
        @else
            <x-hc.empty :title="__('family-ui.map_empty')" icon="map"/>
        @endif
    </x-hc.card>
</div>
