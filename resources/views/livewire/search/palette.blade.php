{{-- Ctrl+K (or "/") from any page: families, people and pages. Arrows move, Enter opens, Escape closes. --}}
<div class="hc-cmdk-root" x-data="commandPalette" x-on:keydown.window="globalKey($event)">
    <button type="button" class="hc-icon-btn hc-top-search" x-on:click="show()" aria-haspopup="dialog" aria-keyshortcuts="Control+K"
            aria-label="{{ __('search.quick') }}" title="{{ __('search.quick') }} (Ctrl+K)"><x-hc.icon name="search"/><span aria-hidden="true">{{ __('search.quick_placeholder') }}</span><kbd class="ltr" aria-hidden="true">Ctrl K</kbd></button>
    <div class="hc-cmdk-backdrop" x-show="open" x-cloak x-on:click="hide()"></div>
    <div class="hc-cmdk" role="dialog" aria-modal="true" aria-label="{{ __('search.quick') }}" x-show="open" x-cloak x-on:keydown.escape.prevent.stop="hide()">
        <div class="hc-cmdk-field">
            <x-hc.icon name="search" :size="20"/>
            <input x-ref="input" type="search" class="hc-cmdk-input" wire:model.live.debounce.300ms="term" autocomplete="off" spellcheck="false" maxlength="100"
                   placeholder="{{ __('search.quick_placeholder') }}" aria-label="{{ __('search.quick_placeholder') }}"
                   x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="choose()">
            <kbd class="ltr">Esc</kbd>
        </div>
        <div class="hc-cmdk-list" role="listbox" x-ref="list">
            @foreach(['families', 'people', 'pages'] as $group)
                @if($items[$group])
                    <div class="hc-cmdk-group" role="group" aria-label="{{ __('search.quick_'.$group) }}">
                        <p class="hc-cmdk-label">{{ __('search.quick_'.$group) }}</p>
                        @foreach($items[$group] as $item)
                            <a class="hc-cmdk-item" role="option" href="{{ $item['url'] }}" data-cmdk-item wire:key="{{ $group }}-{{ md5($item['url']) }}">
                                <span class="hc-cmdk-icon"><x-hc.icon :name="$item['icon']" :size="18"/></span>
                                <span class="hc-cmdk-text"><strong>{{ $item['title'] }}</strong>@if($item['meta'])<small>{{ $item['meta'] }}</small>@endif</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @endforeach
            @if(! array_filter($items))<p class="hc-cmdk-label">{{ __('tables.empty') }}</p>@endif
        </div>
    </div>
</div>
