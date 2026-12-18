<x-layouts.hc :title="__('hc.nav_home')">
    <div class="hc-home">
        @if(\App\Support\Help::isNewFor((int) auth()->id()))
        <x-hc.alert type="info" style="margin-block-end:16px">
            <div>{{ __('whatsnew.notice') }} <a href="{{ route('help', ['locale' => app()->getLocale()]) }}">{{ __('whatsnew.open') }}</a>
            <form method="POST" action="{{ route('help.dismiss', ['locale' => app()->getLocale()]) }}" style="display:inline">@csrf<button type="submit" class="hc-btn hc-btn-ghost hc-btn-sm">{{ __('whatsnew.close') }}</button></form></div>
        </x-hc.alert>
        @endif
        @if($centerId)
            <livewire:desk.board :center="$centerId" />
        @else
            <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.brand') }}</p><h1>{{ __('hc.home_title', ['name' => auth()->user()->name]) }}</h1></div></header>
        @endif
    </div>
</x-layouts.hc>
