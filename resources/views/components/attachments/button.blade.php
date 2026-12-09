{{--
    Schema v5: the attachments button of one record. Opens the page's <livewire:attachments.panel /> (place it once per page).
    <x-attachments.button owner="partner" :id="$row->id" :center="$row->center_id" :count="$counts[$row->id] ?? 0" :name="$row->name_ar" />
    For a distribution, :partner="$distributionPartnerId" narrows to one partner's files. Same look as x-hc.button (secondary).
--}}
@props(['owner', 'id', 'center', 'count' => null, 'name' => null, 'partner' => null, 'size' => 'sm'])
@php($payload = ['owner' => $owner, 'id' => (int) $id, 'center' => (int) $center, 'partner' => $partner === null ? null : (int) $partner])
<button type="button" x-data x-on:click="Livewire.dispatch('attachments-open', @js($payload))" aria-haspopup="dialog"
    @if($name) aria-label="{{ __('attachments.button_label', ['name' => $name]) }}{{ $count ? ' ('.$count.')' : '' }}" @endif
    {{ $attributes->merge(['class' => 'hc-btn hc-btn-secondary'.($size ? ' hc-btn-'.$size : '')]) }}><x-hc.icon name="file" :size="18"/>{{ $count ? __('attachments.button_count', ['count' => $count]) : __('attachments.button') }}</button>
