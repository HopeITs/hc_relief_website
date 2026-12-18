<a class="hc-link-w" href="{{ $meta['url'] }}" wire:navigate>
    <span class="hc-stat-w-icon" aria-hidden="true"><x-hc.icon :name="$meta['icon']" :size="20"/></span>
    <strong>{{ __('hc.nav_'.$meta['nav']) }}</strong>
    <x-hc.icon name="arrow" :size="16"/>
</a>
