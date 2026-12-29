{{-- R17: the four stages of one distribution in a list; only a picture of where it is, the links are beside it. --}}
@props(['steps'])
<ol {{ $attributes->class('dist-stages') }} aria-label="{{ __('distributions.steps_label') }}">
    @foreach($steps['items'] as $i => $step)
    <li class="is-{{ $step['state'] }}" @if($step['state'] === 'current') aria-current="step" @endif>
        <span class="hc-step-dot" aria-hidden="true">{{ $step['state'] === 'done' ? '✓' : $i + 1 }}</span>
        <b>{{ __('distributions.step_'.$step['key']) }}</b>@if($step['detail'])<small class="ltr">{{ $step['detail'] }}</small>@endif
        <span class="sr-only">— {{ __('distributions.step_state_'.$step['state']) }}</span>
    </li>
    @endforeach
</ol>
