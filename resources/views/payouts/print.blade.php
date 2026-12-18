{{-- T17: A4 sign-off sheet. Program identity (name + logo) in the header, one row per family, a signature column; repeats the header on each page. --}}
@php
    $ar = app()->getLocale() === 'ar';
    $isCash = $h->kind === 'cash';
    $partnerName = $ar ? $h->partner_ar : ($h->partner_en ?: $h->partner_ar);
    $programName = $ar ? $h->program_ar : ($h->program_en ?: $h->program_ar);
    $logo = $h->program_id ? \App\Services\Attachments\AttachmentStore::logoUrl('program', $h->program_id, $h->program_logo) : null;
    $titled = $h->partner_program_id === null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $ar ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $h->name }} — {{ $partnerName }}</title>
    <style>
        @font-face { font-family: 'Somar Sans'; src: url('/assets/fonts/SomarSans-Regular.otf') format('opentype'); font-weight: 400; }
        @font-face { font-family: 'Somar Sans'; src: url('/assets/fonts/SOMARSANS-BOLD.OTF') format('opentype'); font-weight: 700; }
        @page { size: A4 portrait; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 12px/1.5 'Somar Sans', 'Segoe UI', Tahoma, Arial, sans-serif; color: #111; }
        header.sheet { display: flex; align-items: center; justify-content: space-between; gap: 16px; border-block-end: 2px solid #be1f24; padding-block-end: 8px; margin-block-end: 8px; }
        header.sheet img { max-height: 56px; max-width: 160px; object-fit: contain; }
        h1 { font-size: 18px; margin: 0; } .meta { color: #444; margin: 2px 0 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #888; padding: 4px 6px; text-align: start; vertical-align: top; }
        th { background: #eee; } thead { display: table-header-group; } tr { break-inside: avoid; }
        td.sig { width: 28%; height: 26px; } .ltr { direction: ltr; unicode-bidi: isolate; }
        footer { margin-block-start: 10px; color: #444; display: flex; justify-content: space-between; }
        .bar { position: sticky; top: 0; background: #fff; padding: 8px; text-align: center; border-block-end: 1px solid #ddd; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">{{ __('payouts.print') }}</button></div>
<header class="sheet">
    <div>
        <h1 dir="auto">{{ $h->name }}</h1>
        <p class="meta" dir="auto">{{ __($titled ? 'payouts.list_title' : 'payouts.partner') }}: {{ $partnerName }} · @if($programName){{ __('payouts.program') }}: {{ $programName }} · @endif {{ __($isCash ? 'payouts.kind_cash' : 'payouts.kind_in_kind') }}@if($h->distributed_on) · <span class="ltr">{{ substr($h->distributed_on, 0, 10) }}</span>@endif</p>
        @if($h->location)<p class="meta" dir="auto">{{ __('distributions.fields.location') }}: {{ $h->location }}</p>@endif
        @if($h->budget_name)<p class="meta" dir="auto">{{ __('distributions.fields.budget_id') }}: {{ $h->budget_name }} · {{ __('budgets.fields.funder') }}: {{ $h->budget_funder }}</p>@endif
        @if($h->slots->isNotEmpty())<p class="meta">{{ __('payouts.slots') }}: @foreach($h->slots as $slot)<span class="ltr">{{ $slot->slot_date ? substr($slot->slot_date, 0, 10) : '' }}</span> {{ $slot->slot_time }}@if(!$loop->last) · @endif @endforeach</p>@endif
        <p class="meta">{{ __('payouts.state_'.$h->state) }}@if($h->list_approved_at) · {{ __('payouts.approved_at') }} <span class="ltr">{{ substr($h->list_approved_at, 0, 10) }}</span>@endif</p>
    </div>
    @if($logo)<img src="{{ $logo }}" alt="{{ $programName }}">@elseif($programName)<strong dir="auto">{{ $programName }}</strong>@endif
</header>
<table>
    <thead><tr>
        <th>#</th><th>{{ __('payouts.family') }}</th><th>{{ __('payouts.receiver') }}</th><th>{{ __('payouts.members') }}</th>
        <th>{{ __($isCash ? 'payouts.amount' : 'payouts.items') }}</th><th>{{ __('payouts.signature_col') }}</th>
    </tr></thead>
    <tbody>
    @foreach($rows as $i => $row)
        <tr>
            <td>{{ $i + 1 }}</td><td class="ltr">{{ $row->code }}</td><td dir="auto">{{ $row->receiver ?: '—' }}</td><td>{{ $row->members_count }}</td>
            <td @if($isCash) class="ltr" @endif>
                @if($isCash){{ $row->amount === null ? '—' : number_format((float) $row->amount, 2) }}
                @else @include('payouts.lines', ['lines' => $row->lines]) @endif
            </td>
            <td class="sig">@if($row->is_received)@if($row->receipt_method === 'signature')<img src="{{ route('payouts.signature', ['locale' => app()->getLocale(), 'center' => $row->center_id ?? request()->route('center'), 'partner' => $h->id, 'family' => $row->family_id]) }}" alt="" style="max-height:30px;max-width:100%;display:block">@endif<span class="ltr">{{ substr($row->received_at, 0, 10) }}</span> {{ __('payouts.method_'.$row->receipt_method) }}@if($row->proxy_name)<div dir="auto">{{ \App\Services\Payouts\PayoutReceipts::proxyText($row) }}</div>@endif@endif</td>
        </tr>
    @endforeach
    </tbody>
    @if($isCash)<tfoot><tr><th colspan="4">{{ __('payouts.total') }}</th><th class="ltr">{{ number_format((float) $h->total, 2) }}</th><th></th></tr></tfoot>@endif
</table>
<footer><span>{{ __('payouts.rows') }}: {{ $rows->count() }}</span><span>{{ __('payouts.signed_by') }}: {{ $by }} · <span class="ltr">{{ now()->format('Y-m-d') }}</span></span></footer>
</body>
</html>
