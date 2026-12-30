<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><p>{{ __('desk.type_'.$meta['type']) }}</p><h2><bdi>{{ $meta['label'] }}</bdi></h2></div><a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ $meta['url'] }}" wire:navigate aria-label="{{ __('desk.open') }}: {{ $meta['label'] }}">{{ __('desk.open') }}</a></header>
    <div class="hc-w-body">
        <dl class="hc-w-facts">
            @foreach($data['facts'] as [$fact, $value])<div><dt>{{ __('desk.fact_'.$fact) }}</dt><dd><bdi>{{ $value }}</bdi></dd></div>@endforeach
        </dl>
        @if($data['of'])
        <div class="hc-recv-track" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $data['of'] }}" aria-valuenow="{{ $data['done'] }}" aria-label="{{ __('desk.received_progress') }}"><span style="inline-size:{{ (int) floor($data['done'] / $data['of'] * 100) }}%"></span></div>
        <small class="hc-hint">{{ __('payouts.progress', ['received' => number_format($data['done']), 'rows' => number_format($data['of'])]) }}</small>
        @endif
    </div>
</div>
