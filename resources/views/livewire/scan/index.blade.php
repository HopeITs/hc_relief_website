{{-- Scan a family card. Camera through the browser's BarcodeDetector where it exists; the typed code always works. --}}
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('card.title') }}</h1><p>{{ __('card.intro') }}</p></div></header>

    <x-hc.card style="margin-block-end:16px">
        <div style="display:grid;gap:12px;max-width:560px">
            <div class="hc-field"><label class="hc-label" for="scan-list">{{ __('card.list_label') }}</label>
                <select id="scan-list" class="hc-select" wire:model.live="list"><option value="0">{{ __('card.auto_list') }}</option>@foreach($lists as $l)<option value="{{ $l->id }}">{{ $l->name }} — {{ $l->partner }}@if($l->distributed_on) · {{ substr($l->distributed_on, 0, 10) }}@endif</option>@endforeach</select></div>
            <form wire:submit="submit" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap">
                <div class="hc-field" style="flex:1;min-width:200px"><label class="hc-label" for="scan-code">{{ __('card.code_label') }}</label><input id="scan-code" class="hc-input ltr" wire:model="code" maxlength="300" autocomplete="off" autofocus></div>
                <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('card.scan_button') }}</x-hc.button>
            </form>
            <div x-data="qrCamera()" x-cloak data-denied="{{ __('card.camera_denied') }}" data-none="{{ __('card.camera_none') }}" data-failed="{{ __('card.camera_failed') }}">
                <x-hc.button type="button" variant="secondary" icon="eye" x-show="!on" @click="start()">{{ __('card.camera') }}</x-hc.button>
                <x-hc.button type="button" variant="secondary" icon="x" x-show="on" @click="stop()">{{ __('card.camera_off') }}</x-hc.button>
                <p class="hc-hint" role="alert" x-show="error" x-text="error"></p>
                <video x-ref="video" x-show="on" playsinline muted style="width:100%;max-width:420px;border-radius:8px;margin-block-start:8px"></video>
            </div>
        </div>
    </x-hc.card>

    @if($result)
    @php($r = $result)
    <x-hc.card>
        @switch($r['status'])
            @case('received')<x-hc.alert type="success">{{ __('card.received', ['family' => $r['code'], 'receiver' => $r['receiver'] ?: '—', 'list' => $r['list']]) }}</x-hc.alert>@break
            @case('ready')
                <p style="margin-block-end:12px"><strong class="ltr">{{ $r['code'] }}</strong> — {{ $r['receiver'] ?: '—' }} · {{ $r['list'] }}</p>
                <x-hc.button icon="check" wire:click="submit" wire:loading.attr="disabled">{{ __('card.confirm') }}</x-hc.button>@break
            @case('already')<x-hc.alert type="warning">{{ __('card.already', ['family' => $r['code'], 'list' => $r['list']]) }}</x-hc.alert>@break
            @case('choose')
                <p>{{ __('card.choose', ['family' => $r['code']]) }}</p>
                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-block-start:8px">@foreach($r['choices'] as $c)<x-hc.button variant="secondary" wire:click="pick({{ $c['id'] }})" wire:key="ch-{{ $c['id'] }}">{{ $c['name'] }}</x-hc.button>@endforeach</div>@break
            @case('none')<x-hc.alert type="warning">{{ __('card.none') }}</x-hc.alert>@break
            @case('forbidden')<x-hc.alert type="danger">{{ __('card.forbidden') }}</x-hc.alert>@break
            @case('error')<x-hc.alert type="danger">{{ $r['message'] }}</x-hc.alert>@break
            @default<x-hc.alert type="danger">{{ __('card.unknown') }}</x-hc.alert>
        @endswitch
    </x-hc.card>
    @endif

</div>
