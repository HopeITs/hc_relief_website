{{-- Pages that belong together, as links: ['key' => ['label' => …, 'url' => …]]. The one that is open is marked. --}}
@props(['tabs', 'on', 'label'])
@if(count($tabs) > 1)
<nav {{ $attributes->merge(['class' => 'page-tabs']) }} aria-label="{{ $label }}">
    @foreach($tabs as $key => $tab)<a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ $tab['url'] }}" wire:navigate @if($key === $on) aria-current="page" @endif>{{ $tab['label'] }}</a>@endforeach
</nav>
@endif
