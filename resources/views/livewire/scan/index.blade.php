{{-- Scan a family card. Camera through the browser's BarcodeDetector where it exists; the typed code always works. --}}
<div class="pay-screen">
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('card.title') }}</h1><p>{{ __('card.intro') }}</p></div></header>

    <x-hc.card class="pay-block">
        <div class="pay-stack pay-scanner">
            <div class="hc-field"><label class="hc-label" for="scan-list">{{ __('card.list_label') }}</label>
                <select id="scan-list" class="hc-select" wire:model.live="list"><option value="0">{{ __('card.auto_list') }}</option>@foreach($lists as $l)<option value="{{ $l->id }}">{{ $l->name }} — {{ $l->partner }}@if($l->distributed_on) · {{ substr($l->distributed_on, 0, 7) }}@endif</option>@endforeach</select></div>
            <form wire:submit="submit" class="dist-line">
                <div class="hc-field"><label class="hc-label" for="scan-code">{{ __('card.code_label') }}</label><input id="scan-code" class="hc-input ltr" wire:model="code" maxlength="300" autocomplete="off" autofocus></div>
                <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('card.scan_button') }}</x-hc.button>
            </form>
            <div class="pay-stack" x-data="qrCamera()" x-cloak data-denied="{{ __('card.camera_denied') }}" data-none="{{ __('card.camera_none') }}" data-failed="{{ __('card.camera_failed') }}">
                <x-hc.button type="button" variant="secondary" icon="camera" x-show="!on" @click="start()">{{ __('card.camera') }}</x-hc.button>
                <x-hc.button type="button" variant="secondary" icon="x" x-show="on" @click="stop()">{{ __('card.camera_off') }}</x-hc.button>
                <p class="hc-hint" role="alert" x-show="error" x-text="error"></p>
                <div class="pay-camera" x-show="on"><video x-ref="video" playsinline muted aria-label="{{ __('card.camera') }}"></video></div>
            </div>
        </div>
    </x-hc.card>

    @if($result)
    @php($r = $result)
    <x-hc.card class="pay-block pay-stack" aria-label="{{ __('card.last_scan') }}">
        @if($r['status'] === 'ready')
            <p><strong class="ltr">{{ $r['code'] }}</strong> — <span dir="auto">{{ $r['receiver'] ?: '—' }}</span> · <span dir="auto">{{ $r['list'] }}</span></p>
            <div class="dist-actions"><x-hc.button icon="check" wire:click="submit" wire:loading.attr="disabled">{{ __('card.confirm') }}</x-hc.button></div>
        @elseif($r['status'] === 'choose')
            <p>{{ __('card.choose', ['family' => $r['code']]) }}</p>
            <div class="dist-actions">@foreach($r['choices'] as $c)<x-hc.button variant="secondary" wire:click="pick({{ $c['id'] }})" wire:key="ch-{{ $c['id'] }}">{{ $c['name'] }}</x-hc.button>@endforeach</div>
        @else
            <x-payouts.scan-result :r="$r"/>
            @if(in_array($r['status'], ['received', 'already'], true) && isset($r['target']))<div class="dist-actions"><x-hc.button variant="secondary" size="sm" icon="clipboard" :href="route('payouts.show', ['locale' => app()->getLocale(), 'center' => $r['center'], 'partner' => $r['target'], 'q' => $r['code']])">{{ __('card.open_list') }}</x-hc.button></div>@endif
        @endif
    </x-hc.card>
    @endif
</div>
