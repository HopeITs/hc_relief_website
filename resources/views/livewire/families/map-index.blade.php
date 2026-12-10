<div class="family-screen">
    @include('livewire.families.styles')
    @vite('resources/js/family-map.js')
    <header class="hc-page-head">
        <div><h1>{{ __('family-ui.map_title') }}</h1><p>{{ __('family-ui.map_intro') }}</p></div>
        <x-hc.button variant="secondary" :href="route('families.index', ['locale' => app()->getLocale()])">{{ __('family-ui.back') }}</x-hc.button>
    </header>
    <x-hc.card>
        <div role="search" class="family-form-grid">
            <x-hc.field :label="__('tables.search')" for="family-map-search">
                <input id="family-map-search" type="search" class="hc-input" wire:model.live.debounce.400ms="search" maxlength="{{ \App\Support\TableTools\TableSearch::MAX_LENGTH }}" placeholder="{{ __('family-ui.search') }}">
            </x-hc.field>
            @foreach($table->filters as $key => $item)
                <x-hc.field :label="__($item['filter']->label)" :for="'family-map-filter-'.$key" wire:key="map-filter-{{ $key }}">
                    <select id="family-map-filter-{{ $key }}" class="hc-select" wire:model.live="filters.{{ $key }}">
                        <option value="">{{ __('tables.any') }}</option>
                        @foreach($item['options'] as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                    </select>
                </x-hc.field>
            @endforeach
        </div>
        @if($search !== '' || $filters !== [])<div class="family-footer"><x-hc.button variant="secondary" size="sm" wire:click="clearFilters">{{ __('tables.clear') }}</x-hc.button></div>@endif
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
