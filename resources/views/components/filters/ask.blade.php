{{--
    The sentence box: what is typed becomes filter choices (FilterAsk, on this server).
    With `search` (the screen's search property) it is also the screen's only search box: typing searches as you go, Enter reads a sentence.
--}}
@props(['done' => false, 'unknown' => [], 'example' => null, 'search' => null, 'placeholder' => null, 'max' => 100])
<form class="hc-ask" wire:submit.prevent="{{ $search ? 'runSearchBox' : 'runAsk' }}" role="search" aria-label="{{ $search ? __('tables.search') : __('tables.ask') }}">
    <x-hc.icon name="spark" :size="18"/>
    <label class="sr-only" for="ask-box">{{ $search ? __('tables.search') : __('tables.ask') }}</label>
    @if($search)
        <input id="ask-box" type="search" wire:model.live.debounce.300ms="{{ $search }}" maxlength="{{ $max }}" autocomplete="off" dir="auto" placeholder="{{ ($placeholder ?? __('tables.search_placeholder')).' — '.__('tables.search_or_say') }}">
    @else
        <input id="ask-box" type="text" wire:model="ask" maxlength="200" autocomplete="off" dir="auto" placeholder="{{ $example ?? __('tables.ask_placeholder') }}">
        <x-hc.button type="submit" size="sm" wire:loading.attr="disabled" wire:target="runAsk">{{ __('tables.ask_go') }}</x-hc.button>
    @endif
</form>
@if($done && $unknown !== [])<p class="hc-ask-note" role="status">{{ __('tables.ask_unknown') }} <bdi>{{ implode('، ', $unknown) }}</bdi></p>@endif
