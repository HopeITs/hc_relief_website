<a class="hc-stat-w is-{{ $data['tone'] }}" href="{{ route($meta['route'], ['locale' => app()->getLocale()]) }}" wire:navigate>
    <span class="hc-stat-w-top"><span class="hc-stat-w-icon" aria-hidden="true"><x-hc.icon :name="$meta['icon']" :size="18"/></span><span class="hc-stat-w-label">{{ __('desk.w.'.$key) }}</span></span>
    <strong>{{ number_format($data['value']) }}</strong>
    <small>{{ $data['note'] ?? __('desk.wd.'.$key) }}</small>
</a>
