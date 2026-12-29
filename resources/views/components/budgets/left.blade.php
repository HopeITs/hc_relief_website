{{-- What is left of an amount: the number and a bar. Amounts in cents. --}}
@props(['amount', 'remaining', 'currency' => null])
@php($percent = $amount > 0 ? (int) floor($remaining * 100 / $amount) : 0)
<div {{ $attributes->class(['budget-left', 'is-over' => $remaining < 0]) }}>
    <span><strong class="ltr">{{ number_format($remaining / 100, $remaining % 100 === 0 ? 0 : 2) }}</strong>@if($currency) <span class="hc-hint">{{ __('budgets.currencies.'.$currency) }}</span>@endif</span>
    <span class="budget-bar" aria-hidden="true"><i style="inline-size:{{ max(0, min(100, $percent)) }}%"></i></span>
    <small>{{ __('funders.left_of', ['percent' => $percent]) }}</small>
</div>
