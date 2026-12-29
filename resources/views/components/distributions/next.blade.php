{{-- R17: what the distribution still waits for, in one sentence, and the button of the next step. --}}
@props(['next', 'button' => true, 'does' => true])
<div {{ $attributes->class(['dist-next', 'is-done' => $next['key'] === 'done']) }}>
    <p>{{ \App\Services\Distributions\DistributionSteps::sentence($next) }}</p>
    @if($button)<x-hc.button size="sm" :variant="$next['key'] === 'done' || ! $does ? 'secondary' : 'primary'" :href="$next['url']">{{ __('distributions.'.($does ? 'go_'.$next['key'] : 'go_done')) }}{{ $slot }}</x-hc.button>@endif
</div>
