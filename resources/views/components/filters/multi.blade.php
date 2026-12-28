{{-- A multi-choice filter: a button with the choices in a list that filters as you type. Each tick is checked on the server (toggleChoice). --}}
@props(['label', 'model', 'options', 'chosen' => []])
@php
    $chosen = \App\Support\Filters\Multi::clean($chosen);
    $id = 'ms-'.str_replace('.', '-', $model);
    $summary = match (count($chosen)) {
        0 => __('tables.all'),
        1 => $options[$chosen[0]] ?? $chosen[0],
        default => __('tables.chosen', ['count' => count($chosen)]),
    };
@endphp
<div class="hc-ms" x-data="{ open: false, q: '', picked: @js($chosen), names: @js((object) $options) }" @click.outside="open = false" @keydown.escape.stop="open = false" wire:key="{{ $id }}-{{ md5(implode('|', $chosen)) }}">
    <span class="hc-label" id="{{ $id }}-label">{{ $label }}</span>
    <button type="button" class="hc-ms-button {{ $chosen === [] ? '' : 'is-set' }}" @click="open = ! open" :aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $id }}-panel" aria-describedby="{{ $id }}-label" title="{{ $summary }}">
        <span dir="auto" x-text="picked.length === 0 ? @js(__('tables.all')) : (picked.length === 1 ? (names[picked[0]] ?? picked[0]) : @js(__('tables.chosen', ['count' => '#'])).replace('#', picked.length))">{{ $summary }}</span><x-hc.icon name="chevron" :size="14"/>
    </button>
    <div class="hc-ms-panel" id="{{ $id }}-panel" x-show="open" x-cloak role="group" aria-labelledby="{{ $id }}-label">
        @if(count($options) > 8)<input type="search" class="hc-input" x-model="q" placeholder="{{ __('tables.find_option') }}" aria-label="{{ __('tables.find_option') }}">@endif
        <ul>
            @forelse($options as $value => $text)
                <li wire:key="{{ $id }}-{{ $value }}" x-show="q === '' || $el.textContent.toLowerCase().includes(q.toLowerCase())">
                    <label><input type="checkbox" value="{{ $value }}" @checked(in_array((string) $value, $chosen, true)) x-model="picked" @change="$dispatch('filter-picked', { model: '{{ $model }}', values: [...picked] })"><span dir="auto">{{ $text }}</span></label>
                </li>
            @empty
                <li class="muted">{{ __('tables.no_options') }}</li>
            @endforelse
        </ul>
        <button type="button" class="hc-btn hc-btn-primary hc-btn-sm" x-on:click="open = false; $dispatch('filters-apply')">{{ __('tables.apply') }}</button>
        @if($chosen !== [])<button type="button" class="hc-ms-clear" wire:click="clearChoices('{{ $model }}')">{{ __('tables.clear_field') }}</button>@endif
    </div>
</div>
