<div>
    <header class="hc-page-head"><div><h1>{{ __('hc.nav_all_pages') }}</h1><p>{{ __('hc.all_pages_intro') }}</p></div></header>
    <div class="hc-pages">
        @foreach($groups as $group => $items)
            <x-hc.card :title="__($group === 'main' ? 'hc.group_main' : 'hc.group_'.$group)" wire:key="pages-{{ $group }}">
                <ul>
                    @foreach($items as $item)
                        @continue($item['key'] === 'all_pages')
                        @php($pinned = in_array($item['key'], $pins, true))
                        <li wire:key="page-{{ $item['key'] }}">
                            <a href="{{ $item['url'] }}"><x-hc.icon :name="$item['icon']"/><span><strong>{{ __('hc.nav_'.$item['key']) }}</strong><small>{{ __('hc.about_'.$item['key']) }}</small></span></a>
                            <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm hc-pin" wire:click="togglePin('{{ $item['key'] }}')" wire:loading.attr="disabled" aria-pressed="{{ $pinned ? 'true' : 'false' }}"
                                    aria-label="{{ __($pinned ? 'hc.unpin' : 'hc.pin') }}: {{ __('hc.nav_'.$item['key']) }}"><x-hc.icon :name="$pinned ? 'check' : 'flag'" :size="16"/>{{ __($pinned ? 'hc.pinned' : 'hc.pin') }}</button>
                        </li>
                    @endforeach
                </ul>
            </x-hc.card>
        @endforeach
    </div>
</div>
