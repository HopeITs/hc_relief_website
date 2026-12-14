{{-- A report card: the title, one line saying what stands out, and the chart. --}}
@props(['title', 'insight' => null, 'note' => null, 'span' => 6])
<section {{ $attributes->class(['hc-card', 'hc-report-card', 'span-'.$span]) }}>
    <header><h2>{{ $title }}</h2>@if($insight)<p dir="auto">{{ $insight }}</p>@endif</header>
    <div class="hc-report-body">{{ $slot }}</div>
    @if($note)<footer class="muted">{{ $note }}</footer>@endif
</section>
