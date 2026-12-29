{{-- What a scanned card gave, in one sentence (QrReceipts::scan). --}}
@props(['r'])
@switch($r['status'])
    @case('received')<x-hc.alert type="success">{{ __('card.received', ['family' => $r['code'], 'receiver' => $r['receiver'] ?: '—', 'list' => $r['list']]) }}</x-hc.alert>@break
    @case('already')<x-hc.alert type="warning">{{ __('card.already', ['family' => $r['code'], 'list' => $r['list']]) }}</x-hc.alert>@break
    @case('not_here')<x-hc.alert type="warning">{{ isset($r['code']) ? __('card.not_here', ['family' => $r['code']]) : __('card.not_here_plain') }}</x-hc.alert>@break
    @case('none')<x-hc.alert type="warning">{{ __('card.none') }}</x-hc.alert>@break
    @case('forbidden')<x-hc.alert type="danger">{{ __('card.forbidden') }}</x-hc.alert>@break
    @case('error')<x-hc.alert type="danger">{{ $r['message'] }}</x-hc.alert>@break
    @default<x-hc.alert type="danger">{{ __('card.unknown') }}</x-hc.alert>
@endswitch
