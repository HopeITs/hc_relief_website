<x-layouts.hc :title="__('whatsnew.title')">
    <header class="hc-page-head"><div><h1>{{ __('whatsnew.title') }}</h1><p>{{ __('whatsnew.intro') }}</p></div></header>
    <div class="hc-grid hc-grid-2" style="margin-block-end:20px">
        @foreach(__('whatsnew.items') as $item)
            <x-hc.card :title="$item['title']"><p>{{ $item['text'] }}</p></x-hc.card>
        @endforeach
    </div>
    @if($email)
        <x-hc.card :title="__('whatsnew.support_title')">
            <p>{{ __('whatsnew.support_text') }}</p>
            <p class="hc-hint">{{ __('whatsnew.support_privacy') }}</p>
            <x-hc.button icon="mail" :href="'mailto:'.$email.'?subject='.rawurlencode(__('whatsnew.support_subject'))">{{ __('whatsnew.support_button') }}</x-hc.button>
            <p class="ltr">{{ $email }}</p>
        </x-hc.card>
    @endif
</x-layouts.hc>
