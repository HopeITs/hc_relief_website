@props(['value'])
{{-- A big number on a card: always on one line, sized to its length and the card's width. Whole amounts drop ".00"; tables keep it. --}}
@php($text = preg_replace('/^(-?[\d,]+)\.00$/', '$1', trim((string) $value)))
@php($number = preg_match('/^-?[\d,.]+$/', $text) === 1)
<strong {{ $attributes->class(['hc-fit' => $number]) }} @if($number) style="--n:{{ max(4, mb_strlen($text)) }}" @endif>@if($number)<bdi dir="ltr">{{ $text }}</bdi>@else{{ $text }}@endif</strong>
