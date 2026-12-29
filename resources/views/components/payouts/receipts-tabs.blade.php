{{-- The receipts log, and the payout rows that have no family yet. --}}
@props(['on', 'center' => null])
@php
    $center = (int) ($center ?: app(\App\Services\AccountAccess::class)->centers(auth()->user(), 'distributions.view')->first()?->id);
    $n = app(\App\Services\Payouts\OrphanRows::class)->count($center);
    $at = ['locale' => app()->getLocale()];
@endphp
<x-page-tabs :$on :label="__('desk.aid.title')" :tabs="['log' => ['label' => __('desk.aid.all'), 'url' => route('families.aid', $at)], 'orphans' => ['label' => __('orphans.title').' ('.number_format($n).')', 'url' => route('distributions.orphans', $at + ['center' => $center])]]"/>
