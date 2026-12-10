{{-- The PDF of an export: the Hope Center page the browser prints or saves as PDF. The print dialog opens by itself. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rightToLeft ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }}</title>
    <style>
        @font-face { font-family: 'Somar Sans'; src: url('/assets/fonts/SomarSans-Regular.otf') format('opentype'); font-weight: 400; }
        @font-face { font-family: 'Somar Sans'; src: url('/assets/fonts/SOMARSANS-BOLD.OTF') format('opentype'); font-weight: 700; }
        @page { size: A4 {{ collect($sections)->max(fn ($s) => count($s['headings'])) > 6 ? 'landscape' : 'portrait' }}; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 0 12px; font: 11px/1.5 'Somar Sans', 'Segoe UI', Tahoma, Arial, sans-serif; color: #231f20; }
        header.sheet { display: flex; align-items: center; justify-content: space-between; gap: 16px; border-block-end: 2px solid #be1f24; padding-block-end: 8px; margin-block-end: 12px; }
        header.sheet img { height: 52px; }
        h1 { font-size: 17px; margin: 0; color: #be1f24; }
        h2 { font-size: 13px; margin: 16px 0 6px; }
        .meta { margin: 2px 0 0; color: #6d6e71; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d9d9d9; padding: 3px 6px; text-align: start; vertical-align: top; }
        th { background: #be1f24; color: #fff; font-weight: 700; }
        tbody tr:nth-child(even) { background: #f7f4f4; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .bar { position: sticky; top: 0; display: flex; gap: 8px; justify-content: center; background: #fff; padding: 10px; border-block-end: 1px solid #d9d9d9; }
        .bar button { font: inherit; font-size: 13px; padding: 8px 18px; border-radius: 8px; border: 1px solid #be1f24; background: #be1f24; color: #fff; cursor: pointer; }
        .bar button.ghost { background: #fff; color: #231f20; border-color: #d9d9d9; }
        @media print { .bar { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">{{ __('tables.print_save_pdf') }}</button>
    <button type="button" class="ghost" onclick="history.back()">{{ __('tables.back') }}</button>
</div>
<header class="sheet">
    <div>
        <h1 dir="auto">{{ $title }}</h1>
        <p class="meta">{{ __('hc.organization') }} · {{ __('hc.brand') }} · {{ __('tables.exported_at', ['date' => now()->format('Y-m-d H:i')]) }}</p>
    </div>
    <img src="/assets/brand/hope-relief-light.svg" alt="{{ __('hc.organization') }}">
</header>
@if($truncated)<p><strong>{{ __('tables.pdf_truncated', ['max' => number_format(\App\Services\Exports\SpreadsheetWriter::PDF_MAX_ROWS)]) }}</strong></p>@endif
@foreach($sections as $section)
    @if(count($sections) > 1)<h2 dir="auto">{{ $section['title'] }}</h2>@endif
    <table>
        <thead><tr>@foreach($section['headings'] as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($section['rows'] as $row)
            <tr>@foreach($row as $value)<td dir="auto">{{ $value }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($section['headings']) }}">{{ __('tables.empty') }}</td></tr>
        @endforelse
        </tbody>
    </table>
@endforeach
<script>window.addEventListener('load', () => document.fonts.ready.then(() => window.print()));</script>
</body>
</html>
