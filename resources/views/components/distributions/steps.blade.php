@props(['steps'])
<nav {{ $attributes->class('hc-steps') }} aria-label="{{ __('distributions.steps_label') }}">
    <ol x-data x-init="const c = $el.querySelector('[aria-current]'); if (c) $el.scrollBy(c.getBoundingClientRect().left - $el.getBoundingClientRect().left - (($el.clientWidth - c.clientWidth) / 2), 0)">
        @foreach($steps['items'] as $i => $step)
        <li class="hc-step is-{{ $step['state'] }}" @if($step['state'] === 'current') aria-current="step" @endif>
            <a href="{{ $step['url'] }}" wire:navigate>
                <span class="hc-step-dot" aria-hidden="true">{{ $step['state'] === 'done' ? '✓' : $i + 1 }}</span>
                <span class="hc-step-text"><b>{{ __('distributions.step_'.$step['key']) }}</b>@if($step['detail'])<small class="ltr">{{ $step['detail'] }}</small>@endif</span>
                <span class="sr-only">— {{ __('distributions.step_state_'.$step['state']) }}</span>
            </a>
        </li>
        @endforeach
    </ol>
</nav>
