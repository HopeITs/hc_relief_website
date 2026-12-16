@props(['center'])
@php($n = auth()->user() && $center && app(\App\Services\AccountAccess::class)->check(auth()->user(), (int) $center, 'distributions.view') ? app(\App\Services\Payouts\OrphanRows::class)->count((int) $center) : 0)
@if($n > 0)
    <div style="margin-block-end:16px"><x-hc.alert type="warning">{{ __('orphans.notice', ['n' => number_format($n)]) }} <a class="row-link" href="{{ route('distributions.orphans', ['locale' => app()->getLocale(), 'center' => $center]) }}">{{ __('orphans.open') }}</a></x-hc.alert></div>
@endif
