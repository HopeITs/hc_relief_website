{{-- «الدليل»: everything in sight, a small drawing beside each point (components/guide/pic), and nothing to press but the links. $guide = Guide::for(). --}}
<x-layouts.hc :title="__('hc.nav_help')">
<div class="gd">
    <header class="gd-head"><h1>{{ __('guide.title') }}</h1><p>{{ __('guide.lead') }}</p></header>

    @if($guide['tasks'])
    <section aria-labelledby="gd-tasks">
        <h2 class="gd-h" id="gd-tasks">{{ __('guide.tasks_title') }}</h2>
        <div class="gd-tasks">
        @foreach($guide['tasks'] as $key)
            @php([$title, $old, $now] = __('guide.tasks')[$key])
            {{-- The last step of a report is the file, and only some accounts may take one. --}}
            @php($now = $key === 'report' && ! $guide['exports'] ? array_slice($now, 0, -1) : $now)
            <article class="gd-task" data-guide-task="{{ $key }}">
                <h3>{{ $title }}</h3>
                @foreach(['old' => $old, 'new' => $now] as $side => $steps)
                    <div class="gd-side is-{{ $side }}">
                        <x-guide.pic :name="$key.'-'.$side"/>
                        <div><strong>{{ __($side === 'old' ? 'guide.old' : 'guide.now') }}</strong><ol>@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ol></div>
                    </div>
                @endforeach
            </article>
        @endforeach
        </div>
    </section>
    @endif

    <section aria-labelledby="gd-new">
        <h2 class="gd-h" id="gd-new">{{ __('guide.new_title') }}</h2>
        <p class="gd-sub">{{ __('guide.new_lead') }}</p>
        <ul class="gd-cards">
            @foreach($guide['new'] as $key)
                @php([$title, $text] = __('guide.new')[$key])
                <li><x-guide.pic :name="$key"/><div><h3>{{ $title }}</h3><p>{{ $text }}</p></div></li>
            @endforeach
        </ul>
    </section>

    <section aria-labelledby="gd-wider">
        <h2 class="gd-h" id="gd-wider">{{ __('guide.wider_title') }}</h2>
        <p class="gd-sub">{{ __('guide.wider_lead') }}</p>
        <ul class="gd-cards">
            @foreach($guide['wider'] as $key)
                @php([$title, $was, $now] = __('guide.wider')[$key])
                <li><x-guide.pic :name="$key"/><div><h3>{{ $title }}</h3><p class="gd-was"><span class="sr-only">{{ __('guide.old') }}: </span>{{ $was }}</p><p><span class="sr-only">{{ __('guide.now') }}: </span>{{ $now }}</p></div></li>
            @endforeach
        </ul>
        <p class="gd-both"><strong>{{ __('guide.both') }}</strong>@foreach(__('guide.both_list') as $item)<span>{{ $item }}</span>@endforeach</p>
    </section>

    @if($guide['screens'])
    <section aria-labelledby="gd-where" x-data="{ w: '', screens: @js(array_map(fn ($s) => $s['old'].' '.$s['label'].' '.$s['note'].' '.$s['words'], $guide['screens'])),
            fold(s) { return s.toLowerCase().trim().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي') },
            has(i) { return this.fold(this.screens[i]).includes(this.fold(this.w)) } }">
        <h2 class="gd-h" id="gd-where">{{ __('guide.where_title') }}</h2>
        <p class="gd-sub">{{ __('guide.where_lead') }}</p>
        <input class="hc-input gd-find" type="search" id="guide-where" x-model="w" aria-label="{{ __('guide.where_label') }}" placeholder="{{ __('guide.where_hint') }}" autocomplete="off">
        <ul class="gd-where">
            @foreach($guide['screens'] as $i => $screen)
                <li x-show="has({{ $i }})"><a href="{{ $screen['url'] }}"><x-hc.icon :name="$screen['icon']" :size="22"/><span><bdi>{{ $screen['old'] }}</bdi><strong>{{ $screen['label'] }}</strong><small>{{ $screen['note'] }}</small></span></a></li>
            @endforeach
        </ul>
        <p class="gd-sub" role="status"><span x-show="! screens.some((s, i) => has(i))" x-cloak>{{ __('guide.where_none') }}</span></p>
        @if($guide['backup'])<p class="gd-sub">{{ __('guide.backup') }}</p>@endif
    </section>
    @endif

    <section aria-labelledby="gd-places">
        <h2 class="gd-h" id="gd-places">{{ __('guide.places_title') }}</h2>
        <ul class="gd-cards is-four">
            @foreach(__('guide.places') as $key => [$title, $text])
                <li><x-guide.pic :name="$key"/><div><h3>{{ $title }}</h3><p>{{ $text }}</p></div></li>
            @endforeach
        </ul>
    </section>

    @if($email)
        <x-hc.card :title="__('whatsnew.support_title')">
            <p>{{ __('whatsnew.support_text') }}</p>
            <p class="hc-hint">{{ __('whatsnew.support_privacy') }}</p>
            <x-hc.button icon="mail" :href="'mailto:'.$email.'?subject='.rawurlencode(__('whatsnew.support_subject'))">{{ __('whatsnew.support_button') }}</x-hc.button>
            <p class="ltr">{{ $email }}</p>
        </x-hc.card>
    @endif
</div>
</x-layouts.hc>
