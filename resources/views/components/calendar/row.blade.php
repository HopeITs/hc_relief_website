{{-- One date in a list of a day. again: the button that adds another date for the same partner. --}}
@props(['event', 'icon', 'again' => false])
@php($s = $event->slot)
<li wire:key="row-{{ $event->key }}" @class(['is-cancelled' => $event->off])>
    @if($event->kind === 'deadline')<a class="cal-row" href="{{ $event->url }}">@else<button type="button" class="cal-row" wire:click="openItem('{{ $event->kind }}', {{ $event->id }})">@endif
        <span class="cal-row-kind"><x-hc.icon :name="$icon" :size="18"/><span class="sr-only">{{ __('calendar.kind.'.$event->kind) }}</span></span>
        <span class="cal-row-text"><strong dir="auto">{{ $event->title }}</strong>
            <span class="muted">{{ __('calendar.kind.'.$event->kind) }}@if($event->sub !== '') · <bdi>{{ $event->sub }}</bdi>@endif @if($s) · {{ trans_choice('calendar.families', $s->families, ['count' => number_format($s->families)]) }}@if($s->location) · <bdi>{{ $s->location }}</bdi>@endif @endif</span></span>
        <span class="cal-row-time ltr">{{ $event->clock }}</span>
    @if($event->kind === 'deadline')</a>@else</button>@endif
    @if($s || $event->late || $event->off)
    <span class="cal-badges">
        @if($event->off)<x-hc.badge tone="warn">{{ __('calendar.cancelled') }}</x-hc.badge>@elseif($s)<x-hc.badge :tone="$s->list_approved ? 'ok' : null">{{ __('payouts.state_'.$s->state) }}</x-hc.badge>@endif
        @if($event->late)<x-hc.badge tone="warn">{{ __('calendar.late') }}</x-hc.badge>@endif
        @if($event->clash)<x-hc.badge tone="warn">{{ __('calendar.clash') }}</x-hc.badge>@endif
        @if($event->odd)<x-hc.badge tone="warn">{{ __('calendar.odd_hour') }}</x-hc.badge>@endif
        @if($s)<x-hc.button variant="secondary" size="sm" icon="clipboard" :href="$event->url">{{ __('distributions.open_list') }}</x-hc.button>@endif
        @if($s && $again)<x-hc.button variant="secondary" size="sm" icon="plus" wire:click="addFor({{ $event->id }})" :aria-label="__('calendar.another', ['name' => $event->title])">{{ __('calendar.another_short') }}</x-hc.button>@endif
    </span>
    @endif
</li>
