{{-- The sentence box: what is typed becomes filter choices (FilterAsk, on this server). --}}
@props(['done' => false, 'unknown' => [], 'example' => null])
<form class="hc-ask" wire:submit="runAsk" role="search" aria-label="{{ __('tables.ask') }}">
    <x-hc.icon name="spark" :size="18"/>
    <label class="sr-only" for="ask-box">{{ __('tables.ask') }}</label>
    <input id="ask-box" type="text" wire:model="ask" maxlength="200" autocomplete="off" dir="auto" placeholder="{{ $example ?? __('tables.ask_placeholder') }}">
    <x-hc.button type="submit" size="sm" wire:loading.attr="disabled" wire:target="runAsk">{{ __('tables.ask_go') }}</x-hc.button>
</form>
@if($done && $unknown !== [])<p class="hc-ask-note" role="status">{{ __('tables.ask_unknown') }} <bdi>{{ implode('، ', $unknown) }}</bdi></p>@endif
