@props(['latitude'=>null,'longitude'=>null,'editable'=>false])
<div wire:ignore>
    <family-location-map latitude="{{ $latitude }}" longitude="{{ $longitude }}" editable="{{ $editable ? 'true':'false' }}" open-label="{{ __('family-ui.map_open') }}" loading-label="{{ __('family-ui.map_loading') }}" error-label="{{ __('family-ui.map_failed') }}" hint="{{ __($editable ? 'family-ui.map_pick':'family-ui.map_read') }}">
    </family-location-map>
    <p class="hc-hint">{{ __('family-ui.map_external') }}</p>
</div>
