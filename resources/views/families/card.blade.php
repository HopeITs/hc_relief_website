{{-- Receipt card: front = QR + code + receiver, back = the family's distributions (a box for each, filled once received). Credit-card sized, two pages. --}}
@php($ar = app()->getLocale() === 'ar')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $ar ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $c['code'] }}</title>
    <style>
        @font-face { font-family: 'Somar Sans'; src: url('/assets/fonts/SomarSans-Regular.otf') format('opentype'); font-weight: 400; }
        @font-face { font-family: 'Somar Sans'; src: url('/assets/fonts/SOMARSANS-BOLD.OTF') format('opentype'); font-weight: 700; }
        @page { size: 105mm 74mm landscape; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 11px/1.4 'Somar Sans', 'Segoe UI', Tahoma, Arial, sans-serif; color: #111; }
        .card { width: 105mm; height: 74mm; padding: 6mm; border: 1px solid #bbb; display: flex; flex-direction: column; page-break-after: always; break-after: page; }
        .front { flex-direction: row; gap: 6mm; align-items: center; border-block-start: 3mm solid #be1f24; }
        .front svg { width: 36mm; height: 36mm; flex: none; }
        .code { font-size: 22px; font-weight: 700; direction: ltr; unicode-bidi: isolate; text-align: start; }
        .muted { color: #555; }
        .back h2 { font-size: 12px; margin: 0 0 2mm; }
        .boxes { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5mm; }
        .box { border: 1px solid #888; height: 11mm; padding: 1mm; font-size: 8px; overflow: hidden; }
        .box.done { background: #eee; }
        .ltr { direction: ltr; unicode-bidi: isolate; }
        .bar { padding: 8px; text-align: center; border-block-end: 1px solid #ddd; }
        @media print { .bar { display: none; } .card { border: 0; } }
        @media screen { .card { margin: 8px auto; } }
    </style>
</head>
<body>
<div class="bar">
    @if($c['needs_count'])
        <form method="get" style="display:inline-flex;gap:8px;align-items:center"><label>{{ __('card.how_many') }} <input type="number" name="n" min="1" max="60" value="12" required style="width:5em"></label><button type="submit">{{ __('card.make_back') }}</button></form>
    @else
        <button type="button" onclick="window.print()">{{ __('payouts.print') }}</button>
    @endif
</div>
<section class="card front">
    {!! $c['svg'] !!}
    <div>
        <div class="code">{{ $c['code'] }}</div>
        <div dir="auto"><strong>{{ $c['receiver'] ?: '—' }}</strong></div>
        <div class="muted">{{ __('card.members') }}: {{ $c['members'] }}</div>
        <div class="muted" dir="auto">{{ implode(' · ', $c['programs']) }}</div>
    </div>
</section>
@unless($c['needs_count'])
<section class="card back">
    <h2><span class="ltr">{{ $c['code'] }}</span> — {{ __('card.distributions') }}</h2>
    <div class="boxes">
        @foreach($c['rows'] as $r)<div class="box {{ $r->is_received ? 'done' : '' }}"><span dir="auto">{{ $r->name }}</span><br><span class="ltr">{{ $r->distributed_on ? substr($r->distributed_on, 0, 10) : '' }}</span>@if($r->is_received) ✓@endif</div>@endforeach
        @for($i = 0; $i < $c['blank']; $i++)<div class="box">&nbsp;</div>@endfor
    </div>
</section>
@endunless
</body>
</html>
