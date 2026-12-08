@props(['width' => 160])
{{-- Separate vector artwork keeps the brand red and pure white independent of UI colors. --}}
<span {{ $attributes->merge(['class' => 'hc-logo-relief', 'style' => 'width: '.$width.'px;direction:ltr;unicode-bidi:isolate']) }}>
    <img class="hc-logo-light" src="{{ asset('assets/brand/hope-relief-light.svg') }}" alt="Hope Relief — Hope Center" width="1008" height="235" decoding="async">
    <img class="hc-logo-dark" src="{{ asset('assets/brand/hope-relief-dark.svg') }}" alt="Hope Relief — Hope Center" width="1008" height="235" decoding="async">
</span>
