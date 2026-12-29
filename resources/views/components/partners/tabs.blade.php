{{-- The partners and their balances, or the file of one partner and its balance. --}}
@props(['center', 'on', 'partner' => null])
@php
    $access = app(\App\Services\AccountAccess::class);
    $at = ['locale' => app()->getLocale(), 'center' => $center] + ($partner ? ['partner' => $partner] : []);
    $tabs = [];
    if ($access->check(auth()->user(), (int) $center, 'partners.view')) { $tabs['file'] = ['label' => __($partner ? 'partners.file' : 'partners.title'), 'url' => route('partners.index', $at)]; }
    if ($access->check(auth()->user(), (int) $center, 'balances.view')) { $tabs['balance'] = ['label' => __($partner ? 'partners.balance' : 'hc.nav_balances'), 'url' => route('balances.index', $at)]; }
@endphp
<x-page-tabs :$tabs :$on :label="__('partners.title')"/>
