{{-- The questionnaire's sections beside its cards (same rail as the guided editors): all names visible,
     filled ones ticked, the one on screen highlighted. $prefix = card id prefix, $steps = [key => [title, filled]]. --}}
@php($done = count(array_filter(array_column($steps, 1))))
<aside class="hc-guided-rail survey-rail" aria-label="{{ __('survey.progress') }}"
    x-data="{ here: '', spy() {
        const links = [...this.$root.querySelectorAll('.hc-guided-step')];
        let id = links[0]?.hash.slice(1);
        for (const a of links) { const card = document.getElementById(a.hash.slice(1)); if (card && card.getBoundingClientRect().top <= window.innerHeight / 3) id = a.hash.slice(1); }
        if (id === this.here) return;
        this.here = id;
        const a = links.find(l => l.hash === '#' + id), list = this.$root.querySelector('ol');
        if (a && list.scrollWidth > list.clientWidth) list.scrollBy({ left: a.getBoundingClientRect().left + a.offsetWidth / 2 - list.getBoundingClientRect().left - list.clientWidth / 2 });
    } }" x-init="$nextTick(() => spy())" x-on:scroll.window.throttle.100ms="spy()">
    <div class="survey-summary">
        <p class="hc-guided-head">{{ __('survey.progress') }}</p>
        <p class="survey-count num">{{ __('survey.filled_count', ['filled' => $done, 'total' => count($steps)]) }}</p>
        <div class="survey-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ count($steps) }}" aria-valuenow="{{ $done }}" aria-label="{{ __('survey.progress') }}"><span style="inline-size:{{ count($steps) ? round($done / count($steps) * 100) : 0 }}%"></span></div>
    </div>
    <ol class="hc-guided-steps">
        @foreach($steps as $key => [$title, $isDone])
        <li wire:key="rail-{{ $prefix }}-{{ $key }}"><a href="#{{ $prefix }}-{{ $key }}" @class(['hc-guided-step', 'is-done' => $isDone])
            x-bind:aria-current="here === '{{ $prefix }}-{{ $key }}' ? 'step' : false"
            x-on:click.prevent="document.getElementById('{{ $prefix }}-{{ $key }}')?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' })">
            <span class="n num">@if($isDone)<x-hc.icon name="check" :size="14"/><span class="sr-only">{{ __('survey.filled_mark') }}</span>@else{{ $loop->iteration }}@endif</span><span class="t">{{ $title }}</span>
        </a></li>
        @endforeach
    </ol>
    @if($editable)<div class="survey-save"><span class="visit-small" wire:dirty.remove>@if($dirty){{ __('survey.draft_saved') }}@endif</span><span class="visit-small" wire:dirty>{{ __('survey.unsaved') }}</span>
        <x-hc.button icon="check" type="button" wire:click="save" wire:loading.attr="disabled">{{ __('survey.save') }}</x-hc.button></div>@endif
</aside>
