@php($money = fn (int $cents) => number_format($cents / 100, $cents % 100 === 0 ? 0 : 2))
<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.budgets') }}</h2><p>{{ __('desk.wd.budgets') }}</p></div><a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ route('budgets.index', ['locale' => app()->getLocale(), 'center' => $centerId]) }}" wire:navigate>{{ __('desk.open') }}</a></header>
    @if($data === [])
        <p class="hc-hint hc-w-none">{{ __('desk.budgets_none') }}</p>
    @else
    <ul class="hc-lines">
        @foreach($data as $b)
        @php($spent = $b->amount_cents > 0 ? min(100, max(0, (int) floor(($b->amount_cents - $b->remaining) / $b->amount_cents * 100))) : 0)
        <li class="is-tall"><span><a href="{{ route('budgets.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'budget' => $b->id]) }}" wire:navigate><bdi>{{ $b->name }}</bdi></a>
            <small>{{ __('desk.budget_left', ['left' => $money($b->remaining), 'all' => $money($b->amount_cents), 'currency' => __('budgets.currencies.'.$b->currency)]) }}</small></span>
            <div class="hc-recv-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $spent }}" aria-label="{{ __('desk.budget_spent') }}"><span style="inline-size:{{ $spent }}%"></span></div></li>
        @endforeach
    </ul>
    @endif
</div>
