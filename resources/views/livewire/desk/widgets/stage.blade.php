@if($data === null)
<div class="hc-card hc-w-card"><header class="hc-w-head"><div><h2>{{ __('desk.w.stage') }}</h2></div></header><p class="hc-hint" style="padding:0 20px 20px">{{ __('desk.stage_none') }}</p></div>
@else
<div class="hc-card hc-w-card">
    <header class="hc-w-head">
        <div><h2>{{ __('desk.w.stage') }}</h2><p dir="auto">{{ $data['name'] }}@if($data['date']) · <span class="ltr">{{ $data['date'] }}</span>@endif</p></div>
        @if($data['url'])<a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ $data['url'] }}" wire:navigate>{{ __('desk.open') }}</a>@endif
    </header>
    <div class="hc-w-body">
        <x-distributions.steps :steps="['items' => $data['steps'], 'done' => $data['done']]"/>
        @if($data['rows'] > 0)
        @php($pct = (int) floor($data['received'] / max(1, $data['rows']) * 100))
        <p class="hc-w-big"><strong>{{ number_format($data['received']) }}</strong> <span>{{ __('desk.of') }} {{ number_format($data['rows']) }}</span><em>{{ $pct }}%</em></p>
        <div class="hc-recv-track" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $data['rows'] }}" aria-valuenow="{{ $data['received'] }}" aria-label="{{ __('desk.received_progress') }}"><span style="inline-size:{{ $pct }}%"></span></div>
        @endif
    </div>
</div>
@endif
