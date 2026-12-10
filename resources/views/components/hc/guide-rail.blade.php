{{-- The rail beside a long form (Micro Projects "guided work"): its sections, what each still needs, and unsaved changes. --}}
@props(['guide'])
@php
    $steps = $guide['steps'];
    $errors = $guide['issues']['errors'];
    $warnings = $guide['issues']['warnings'];
@endphp
<aside class="hc-guided-rail" aria-label="{{ __('entry.rail_title') }}">
    <p class="hc-guided-head">{{ __('entry.rail_title') }}</p>
    <ol class="hc-guided-steps">
        @foreach($steps as $i => $s)
            <li><a href="#{{ $s['anchor'] }}" class="hc-guided-step {{ $s['missing'] ? 'is-missing' : ($s['total'] && $s['filled'] === $s['total'] ? 'is-done' : '') }}"
                   x-on:click.prevent="document.getElementById('{{ $s['anchor'] }}')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <span class="n num">{{ $i + 1 }}</span><span class="t">{{ $s['title'] }}</span>
                @if($s['total'])<span class="c num" title="{{ __('entry.filled', ['filled' => $s['filled'], 'total' => $s['total']]) }}">{{ $s['filled'] }}/{{ $s['total'] }}</span>@endif
            </a></li>
        @endforeach
    </ol>
    <div class="hc-guided-review" role="status">
        @if($errors === [])
            <p class="is-ready"><x-hc.icon name="check" :size="16"/> {{ __('entry.ready') }}</p>
        @else
            <p class="is-open"><strong>{{ __('entry.before_save', ['count' => count($errors)]) }}</strong></p>
            <ul>@foreach($errors as $message)<li>{{ $message }}</li>@endforeach</ul>
        @endif
        @if($warnings !== [])
            <p class="hc-guided-warnings"><x-hc.icon name="warning" :size="16"/> {{ __('entry.warnings') }}</p>
            <ul>@foreach($warnings as $message)<li>{{ $message }}</li>@endforeach</ul>
        @endif
        <p class="hc-guided-draft" x-show="dirty" x-cloak><span class="dot is-pending"></span>{{ __('entry.unsaved') }}</p>
        {{ $slot }}
    </div>
</aside>
