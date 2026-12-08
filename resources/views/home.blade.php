<x-layouts.hc :title="__('hc.nav_home')">
    <div class="hc-home">
        <header class="hc-page-head">
            <div>
                <p class="hc-eyebrow">{{ __('hc.brand') }}</p>
                <h1>{{ __('hc.home_title', ['name' => auth()->user()->name]) }}</h1>
                @if($center)<p>{{ __('hc.home_intro', ['center' => $center]) }}</p>@endif
            </div>
        </header>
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
