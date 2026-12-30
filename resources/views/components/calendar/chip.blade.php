{{-- One date in the month or week grid. A deadline is a link to the page that sets it; the rest open their window. full: the week's taller card. --}}
@props(['event', 'icon', 'full' => false])
@php
    $flags = array_keys(array_filter(['clash' => $event->clash, 'odd_hour' => $event->odd, 'late' => $event->late]));
    $kind = __('calendar.kind.'.$event->kind);
    $attrs = $attributes->class(['cal-chip', 'k-'.$event->kind, 'is-cancelled' => $event->off, 'is-full' => $full])
        ->merge(['title' => implode(' · ', array_filter([$kind, $event->clock, $event->title, $event->sub, ...array_map(fn ($f) => __('calendar.'.$f), $flags), $event->off ? __('calendar.cancelled') : null]))]);
@endphp
@if($event->kind === 'deadline')<a wire:key="{{ $event->key }}" href="{{ $event->url }}" {{ $attrs }}>@else<button type="button" wire:key="{{ $event->key }}" wire:click="openItem('{{ $event->kind }}', {{ $event->id }})" {{ $attrs }}@if($event->movable) draggable="true" x-on:dragstart="$event.dataTransfer.setData('text/plain', '{{ $event->kind }}:{{ $event->id }}')"@endif>@endif
@if($flags !== [])<span class="cal-flag"><x-hc.icon name="warning" :size="14"/><span class="sr-only">{{ __('calendar.'.$flags[0]) }}</span></span>@else<x-hc.icon :name="$icon" :size="14"/>@endif<span class="sr-only">{{ $kind }}</span>
@if($event->clock !== '')<span class="ltr">{{ $full ? $event->clock : ($event->time ?? $event->clock) }}</span>@endif <span class="cal-chip-title" dir="auto">{{ $event->title }}</span>
@if($full)<small dir="auto">{{ $event->sub }}</small>@foreach($flags as $f)<small class="cal-flag">{{ __('calendar.'.$f) }}</small>@endforeach @if($event->off)<small>{{ __('calendar.cancelled') }}</small>@endif @endif
@if($event->kind === 'deadline')</a>@else</button>@endif
