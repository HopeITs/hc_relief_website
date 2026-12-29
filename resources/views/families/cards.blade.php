{{-- The printable receipt cards, in Arabic whatever the language of the site (they are for the families). Measures are of the funder's designs: CP is a
     105×148 mm sheet folded in the middle, MCC a 105×74 mm card. On A4 the back page is laid out from the right, so each back falls behind its front. --}}
@php
    $mcc = ($cards[0]->design ?? '') === 'mcc';
    $a4 = $paper === 'a4';
    $sheets = array_chunk($cards, $a4 ? ($mcc ? 8 : 4) : 1);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ count($cards) === 1 ? $cards[0]->code : __('card.bulk') }}</title>
    <style>
        @font-face { font-family: 'Somar Sans'; src: url('/assets/fonts/SomarSans-Regular.woff2') format('woff2'); font-weight: 400; }
        @font-face { font-family: 'Somar Sans'; src: url('/assets/fonts/SomarSans-Bold.woff2') format('woff2'); font-weight: 700; }
        @page { size: {{ $a4 ? '210mm 297mm' : ($mcc ? '105mm 74mm' : '105mm 148mm') }}; margin: 0; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; font: 11pt/1.3 'Somar Sans', 'Segoe UI', Tahoma, Arial, sans-serif; color: #58595b; }
        .bar { padding: 12px; border-block-end: 1px solid #ddd; display: flex; flex-wrap: wrap; gap: 10px; align-items: end; justify-content: center; font-size: 14px; }
        .bar form { display: contents; }
        .bar label { display: grid; gap: 4px; }
        .bar select, .bar input, .bar button, .bar a { font: inherit; padding: 6px 10px; min-height: 36px; max-width: 100%; }
        .bar p { flex-basis: 100%; margin: 0; text-align: center; }
        .sheet { width: 105mm; display: grid; overflow: hidden; break-after: page; break-inside: avoid; }
        .sheet:last-child { break-after: auto; }
        .a4 .sheet { width: 210mm; height: 296.9mm; grid-template-columns: 105mm 105mm; align-content: start; }
        .sheet.front { direction: ltr; }
        .sheet.back { direction: rtl; }
        .a4 .card { outline: .1mm dashed #ccc; outline-offset: -.05mm; }
        .card { direction: rtl; position: relative; width: 105mm; overflow: hidden; }
        .ltr { direction: ltr; unicode-bidi: isolate; display: inline-block; }

        .cp { height: 147.9mm; padding: 2.8mm 3.2mm; }
        .a4 .cp { height: 148.4mm; }
        .cp .frame { height: 100%; border: .15mm solid #58595b; display: grid; grid-template-rows: 1fr 1fr; }
        .cp .half { position: relative; min-height: 0; }
        .cp .half + .half { border-block-start: .15mm solid #58595b; }
        .cp .turned { transform: rotate(180deg); text-align: center; padding: 6mm 1mm 0; color: #6d6e71; }
        .cp .band { position: absolute; inset-inline: 0; inset-block-end: 0; height: 3.6mm; background: #be1f24; color: #fff; font-size: 7pt; line-height: 3.6mm; text-align: center; }
        .cp .rules { color: #be1f24; font-weight: 700; font-size: 10.5pt; line-height: 1.5; margin: 4mm 0; }
        .cp .rules .extra { font-size: 8.2pt; }
        .cp .line b.long { font-size: 8pt; }
        .mcc .names b.long { font-size: 9.5pt; }
        .cp .rules div::before { content: '• '; }
        .cp .verse { font-size: 10.5pt; }
        .cp .contact { font-size: 9.5pt; }
        .cp .phones { display: flex; justify-content: center; gap: 6mm; margin-block-start: 1.5mm; color: #58595b; font-size: 11.5pt; }
        .cp .phones > span { display: inline-flex; gap: 1.5mm; align-items: center; direction: ltr; white-space: pre; }
        .cp .phones svg { height: 4.6mm; color: #a7a9ac; }
        .cp .logos { height: 27mm; padding: 5mm 7mm 0; display: grid; grid-template-columns: 19mm 1fr 19mm; align-items: center; justify-items: center; }
        .cp .logos img { max-width: 100%; max-height: 13.5mm; object-fit: contain; }
        .cp .logos .caritas { height: 11.5mm; }
        .cp .logos .f2f { height: 9mm; }
        .cp .logos strong { font-size: 9pt; text-align: center; line-height: 1.2; }
        .cp .who { padding: 1mm 5.5mm 0; display: grid; grid-template-columns: 1fr 27mm; gap: 4mm; align-items: center; }
        .cp .who > svg { width: 27mm; height: 27mm; }
        .cp .who > div { min-width: 0; }
        .cp .line { display: flex; gap: 1.5mm; align-items: baseline; height: 8.6mm; font-size: 10pt; white-space: nowrap; }
        .cp .line b { flex: 1; min-width: 0; min-height: 5mm; color: #111; border-block-end: .3mm dotted #808285; overflow: hidden; text-overflow: ellipsis; }
        .cp table { width: calc(100% - 12mm); margin: 5.6mm 6mm 0; border-collapse: collapse; table-layout: fixed; text-align: center; font-size: 9.5pt; }
        .cp th, .cp td { border: .35mm solid #6d6e71; height: 8.8mm; padding: 0; }
        .cp thead th { height: 6.2mm; }
        .cp tr.own th, .cp tr.own td { background: #fbe3e4; }
        .cp tr.own th { color: #be1f24; }
        .cp td.tick { font-size: 13pt; font-weight: 700; line-height: 1; }

        .mcc { height: 73.9mm; padding: 3mm; color: #231f20; }
        .a4 .mcc { height: 74.2mm; }
        .mcc .top { background: #2f7fc6; color: #fff; height: 15mm; padding: 0 3.5mm; display: flex; direction: ltr; justify-content: space-between; align-items: center; }
        .mcc .top > b { font: 700 27pt/1 Arial, sans-serif; letter-spacing: .8mm; }
        .mcc .top div { text-align: right; font-weight: 700; font-size: 11.5pt; line-height: 1.2; }
        .mcc .top small { display: block; font-weight: 400; font-size: 7pt; }
        .mcc .names { padding: 2.5mm 8mm 0 3mm; font-size: 10.5pt; }
        .mcc .names div { height: 6.6mm; line-height: 6.6mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; border-inline-start: .6mm solid #2f7fc6; padding-inline-start: 1.5mm; margin-block-end: .5mm; }
        .mcc .names b { font-size: 12pt; color: #000; }
        .mcc .names .ltr { display: inline; }
        .mcc .qr svg { position: absolute; left: 4.5mm; bottom: 12.5mm; width: 23mm; height: 23mm; }
        .mcc .how { position: absolute; right: 8mm; bottom: 12.5mm; font-size: 6.6pt; line-height: 1.85; max-width: 67mm; }
        .mcc .how div { white-space: nowrap; }
        .mcc .foot { position: absolute; inset: auto 3mm 3mm; height: 7mm; background: #2f7fc6; color: #fff; font-size: 7.5pt; line-height: 7mm; text-align: center; direction: ltr; }
        .mcc.rows { display: flex; flex-direction: column; gap: .9mm; }
        .mcc .title { background: #2f7fc6; color: #fff; font-weight: 700; font-size: 13pt; line-height: 9mm; text-align: center; margin-block-end: .6mm; }
        .mcc .row { flex: 1; min-height: 0; display: grid; grid-template-columns: 24mm 1fr 5.4mm; margin-inline: 4mm; font-size: 8pt; line-height: 1; }
        .mcc .row > * { border: .25mm solid #2f7fc6; display: grid; place-items: center; min-height: 0; }
        .mcc .row > :nth-child(2) { border-inline-start: 0; margin-inline-end: 2mm; font-size: 10pt; }
        .mcc .row.own > * { background: #e4f0fa; }
        @media print { .bar { display: none; } }
        @media screen { body { background: #eee; } .bar { background: #fff; } .sheet { margin: 12px auto; background: #fff; } main { overflow-x: auto; } }
    </style>
</head>
<body>
<div class="bar">
    <form method="get">
        @isset($picked)<input type="hidden" name="families" value="{{ $picked }}"><input type="hidden" name="center" value="{{ $center }}">@endisset
        @if($links !== null)
            @if($centers->count() > 1)<label>{{ __('card.center') }}<select name="center" onchange="this.form.link.value='';this.form.submit()">@foreach($centers as $c)<option value="{{ $c->id }}" @selected($c->id === $center)>{{ app()->getLocale() === 'ar' ? $c->name_ar : $c->name_en }}</option>@endforeach</select></label>@else<input type="hidden" name="center" value="{{ $center }}">@endif
            <label>{{ __('card.partner') }}<select name="link" required><option value="">{{ __('card.pick') }}</option>@foreach($links as $l)<option value="{{ $l->id }}" @selected((int) $l->id === $link)>{{ $l->code }} · {{ app()->getLocale() === 'ar' ? $l->name_ar : ($l->name_en ?: $l->name_ar) }} ({{ $l->families }})</option>@endforeach</select></label>
        @endif
        <label>{{ __('card.year') }}<input type="number" name="year" min="2020" max="2100" value="{{ $year }}" style="width:6em"></label>
        <label>{{ __('card.paper') }}<select name="paper"><option value="a4" @selected($a4)>{{ __('card.paper_a4') }}</option><option value="card" @selected(! $a4)>{{ __('card.paper_card') }}</option></select></label>
        <label>{{ __('card.note') }}<input type="text" name="note" maxlength="90" value="{{ $note }}" dir="auto" style="width:20em"></label>
        <button type="submit">{{ __('card.show') }}</button>
    </form>
    @if($cards !== [])
        <button type="button" onclick="window.print()"><strong>{{ __('card.print') }}</strong></button>
        @if($pages?->hasPages())<p>@if($pages->previousPageUrl())<a href="{{ $pages->previousPageUrl() }}">{{ __('card.previous') }}</a>@endif {{ __('card.range', ['from' => $pages->firstItem(), 'to' => $pages->lastItem(), 'total' => $pages->total()]) }} @if($pages->nextPageUrl())<a href="{{ $pages->nextPageUrl() }}">{{ __('card.next') }}</a>@endif</p>@endif
        <p>{{ __('card.duplex') }}</p>
    @elseif($link > 0)<p>{{ __('card.empty') }}</p>@endif
    @if(($left ?? 0) > 0)<p>{{ __('card.left_out', ['count' => $left]) }}</p>@endif
    @if($many ?? false)<p>{{ __('card.too_many', ['max' => \App\Services\FamilyCards\FamilyCards::PICKED]) }}</p>@endif
</div>
<main class="{{ $a4 ? 'a4' : 'one' }}">
@foreach($sheets as $sheet)
    <section class="sheet front">@foreach($sheet as $c)@include($mcc ? 'families.card-mcc-front' : 'families.card-cp-front')@endforeach</section>
    <section class="sheet back">@foreach($sheet as $c)@include($mcc ? 'families.card-mcc-back' : 'families.card-cp-back')@endforeach</section>
@endforeach
</main>
</body>
</html>
