<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.partner_lists') }}</h2><p>{{ __('desk.wd.partner_lists') }}</p></div></header>
    @if($data === [])
        <p class="hc-hint" style="padding:0 20px 20px">{{ __('desk.partner_none') }}</p>
    @else
    <ul class="hc-plists">
        @foreach($data as $l)
        @php($pct = $l['rows'] > 0 ? (int) floor($l['received'] / $l['rows'] * 100) : 0)
        <li>
            <div class="hc-plist-main">
                <strong dir="auto">{{ $l['name'] }}</strong>
                <small dir="auto">{{ $l['distribution'] }} · {{ __('payouts.state_'.$l['state']) }}@if($l['next']) · {{ __('desk.next_slot') }} <span class="ltr">{{ $l['next'] }}</span>@endif</small>
                @if($l['rows'] > 0)
                <div class="hc-recv-track" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $l['rows'] }}" aria-valuenow="{{ $l['received'] }}" aria-label="{{ __('desk.received_progress') }}"><span style="inline-size:{{ $pct }}%"></span></div>
                <small>{{ __('payouts.progress', ['received' => number_format($l['received']), 'rows' => number_format($l['rows'])]) }}</small>
                @endif
            </div>
            <a class="hc-btn {{ $l['state'] === 'approved' ? 'hc-btn-primary' : 'hc-btn-secondary' }}" href="{{ $l['url'] }}" wire:navigate>{{ $l['state'] === 'approved' ? __('desk.receive_now') : __('desk.open') }}</a>
        </li>
        @endforeach
    </ul>
    @endif
</div>
