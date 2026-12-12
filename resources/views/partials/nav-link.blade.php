@if($item['url'])
    <a class="hc-nav-link" href="{{ $item['url'] }}" @if($item['current']) aria-current="page" @endif :title="rail ? @js(__('hc.nav_'.$item['key'])) : null"><x-hc.icon :name="$item['icon']"/><span>{{ __('hc.nav_'.$item['key']) }}</span>@if($item['badge'] ?? 0)<span class="soon" data-nav-badge>{{ $item['badge'] }}</span>@endif</a>
@else
    <span class="hc-nav-link" aria-disabled="true" title="{{ __('hc.soon_title', ['task' => $item['task']]) }}"><x-hc.icon :name="$item['icon']"/><span>{{ __('hc.nav_'.$item['key']) }}</span><span class="soon">{{ __('hc.soon') }}</span></span>
@endif
