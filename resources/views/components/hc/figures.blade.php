{{-- A row of number cards: every figure takes the size that fits the longest one, so the row reads evenly. --}}
@php(preg_match_all('/--n:(\d+)/', (string) $slot, $found))
<div {{ $attributes->merge(['style' => '--fit:'.max(4, ...array_map('intval', $found[1] ?: [4]))]) }}>{{ $slot }}</div>
