<div>
    <header class="hc-page-head is-list"><h1>{{ __('national.title') }}</h1></header>
    <x-hc.card>
        <form wire:submit="check" class="hc-toolbar" style="padding:0;border:0;align-items:end">
            <x-hc.field :label="__('national.number')" for="national-number" :error="$errors->first('number')" class="grow">
                <input class="hc-input ltr" id="national-number" wire:model="number" inputmode="numeric" dir="ltr" maxlength="20" autocomplete="off" autofocus placeholder="00000000000">
            </x-hc.field>
            <div class="hc-field" style="flex-direction:row;gap:8px">
                <x-hc.button type="submit" icon="search" wire:loading.attr="disabled">{{ __('national.check') }}</x-hc.button>
                @if($result !== null || $number !== '')<x-hc.button variant="ghost" icon="x" wire:click="clear">{{ __('national.clear') }}</x-hc.button>@endif
            </div>
        </form>
        <p class="hc-hint" style="margin-block-start:8px">{{ __('national.hint') }}</p>
    </x-hc.card>

    @if($result !== null)
        <div style="margin-block:16px">
            @switch($result['status'])
                @case('found')<x-hc.alert type="warning" :title="__('national.found_title', ['count' => count($result['matches'])])">{{ __('national.found') }}</x-hc.alert>@break
                @case('none')<x-hc.alert type="success" :title="__('national.none_title')">{{ __('national.none') }}</x-hc.alert>@break
                @case('unavailable')<x-hc.alert type="danger" :title="__('national.unavailable')">{{ __('national.unavailable_hint') }}</x-hc.alert>@break
                @default<x-hc.alert type="info" :title="__('national.off')">{{ __('national.off_hint') }}</x-hc.alert>
            @endswitch
        </div>
        @if($result['matches'] !== [])
            <x-hc.card :title="__('national.micro')" :flush="true">
                @foreach($result['matches'] as $match)
                    <x-hc.person-match :match="$match" />
                @endforeach
            </x-hc.card>
        @endif
    @endif
</div>
