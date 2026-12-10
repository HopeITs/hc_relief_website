<x-layouts.hc :title="__('hc.nav_home')">
    <div class="hc-home">
        <header class="hc-page-head">
            <div>
                <p class="hc-eyebrow">{{ __('hc.brand') }}</p>
                <h1>{{ __('hc.home_title', ['name' => auth()->user()->name]) }}</h1>
                @if($center)<p>{{ __('hc.home_intro', ['center' => $center]) }}</p>@endif
            </div>
        </header>
        @if(\App\Support\Help::isNewFor((int) auth()->id()))
        <x-hc.alert type="info" style="margin-block-end:16px">
            <div>{{ __('whatsnew.notice') }} <a href="{{ route('help', ['locale' => app()->getLocale()]) }}">{{ __('whatsnew.open') }}</a>
            <form method="POST" action="{{ route('help.dismiss', ['locale' => app()->getLocale()]) }}" style="display:inline">@csrf<button type="submit" class="hc-btn hc-btn-ghost hc-btn-sm">{{ __('whatsnew.close') }}</button></form></div>
        </x-hc.alert>
        @endif
        @if($desk !== [])
        <section aria-labelledby="desk-title" style="margin-block-end:20px">
            <h2 id="desk-title" style="margin-block-end:8px">{{ __('desk.title') }}</h2>
            <div class="hc-grid hc-grid-stats">
                @foreach($desk as $card)
                    <a href="{{ route($card['route'], ['locale' => app()->getLocale()]) }}" class="row-link" style="text-decoration:none;color:inherit" data-desk="{{ $card['key'] }}">
                        <x-hc.stat :label="__('desk.cards.'.$card['key'])" :value="number_format($card['count'])" :note="__('desk.notes.'.$card['key'])" :accent="['warn' => 'var(--warn, #b7791f)', 'danger' => 'var(--danger, #BE1F24)', 'neutral' => 'var(--muted)'][$card['tone']] ?? null"/>
                    </a>
                @endforeach
            </div>
        </section>
        @endif
        <div class="hc-grid hc-grid-stats" style="margin-block-end:20px">
            @foreach($counts as $key => $value)
                <x-hc.stat :label="__('hc.stat_'.$key)" :value="number_format($value)" data-stat="{{ $key }}"/>
            @endforeach
        </div>
        <div class="hc-grid hc-grid-2">
            <x-hc.card :title="__('hc.home_programs')">
                @forelse($programs as $program)
                    <span class="hc-chip" style="margin-inline-end:8px"><strong class="ltr">{{ $program->code }}</strong>&nbsp;{{ $program->name }}</span>
                @empty
                    <p class="hc-hint">{{ __('hc.not_set') }}</p>
                @endforelse
            </x-hc.card>
            <x-hc.card :title="__('hc.home_next')">
                <p>{{ __('hc.home_next_note') }}</p>
            </x-hc.card>
        </div>
    </div>
</x-layouts.hc>
