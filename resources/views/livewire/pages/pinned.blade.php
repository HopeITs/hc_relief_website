<div class="hc-nav-pins">
    @if($items !== [])
        <p class="hc-nav-title">{{ __('hc.pinned_pages') }}</p>
        @foreach($items as $item)
            @include('partials.nav-link')
        @endforeach
    @endif
</div>
