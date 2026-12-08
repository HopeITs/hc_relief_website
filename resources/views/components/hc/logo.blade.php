@props(['width' => 110])
{{-- F2F wordmark, inline so it follows the theme (light and dark) instead of being filtered like an image. --}}
<svg {{ $attributes->merge(['class' => 'hc-logo-f2f']) }} viewBox="0 0 132 40" width="{{ $width }}" height="{{ round($width * 40 / 132) }}" role="img" aria-label="{{ __('hc.brand') }}" direction="ltr" style="direction:ltr;unicode-bidi:isolate">
    <rect x="0" y="2" width="36" height="36" rx="9" fill="var(--brand)"/>
    <text x="18" y="26" text-anchor="middle" font-size="14" font-weight="700" fill="#fff" style="font-family: var(--font-sans)">F2F</text>
    <text x="44" y="18" font-size="12.5" font-weight="700" fill="var(--ink)" style="font-family: var(--font-sans)">Family To</text>
    <text x="44" y="33" font-size="12.5" font-weight="700" fill="var(--brand)" style="font-family: var(--font-sans)">Family</text>
</svg>
