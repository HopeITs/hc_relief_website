@php($types = collect($data)->pluck('type')->unique()->values()->all())
<div class="hc-card hc-w-card" x-data="{ type: 'all', bucket: 'all', all: false }">
    <header class="hc-w-head">
        <div><h2>{{ __('desk.w.tasks') }}</h2><p>{{ __('desk.wd.tasks') }}</p></div>
    </header>
    @if($data === [])
        <div class="hc-w-clear"><x-hc.icon name="check" :size="28"/><strong>{{ __('desk.tasks_clear') }}</strong><span>{{ __('desk.tasks_clear_note') }}</span></div>
    @else
    <div class="hc-w-filters" role="group" aria-label="{{ __('desk.filter') }}">
        @foreach(['all' => null, 'overdue' => $buckets['overdue'], 'today' => $buckets['today'], 'week' => $buckets['week']] as $b => $n)
            <button type="button" class="hc-chip is-{{ $b }}" :aria-pressed="bucket === '{{ $b }}'" x-on:click="bucket = '{{ $b }}'">{{ __('desk.bucket_'.$b) }}@if($n !== null) <b>{{ number_format($n) }}</b>@endif</button>
        @endforeach
        <span class="hc-w-sep" aria-hidden="true"></span>
        @if(count($types) > 1)
            <button type="button" class="hc-chip" :aria-pressed="type === 'all'" x-on:click="type = 'all'">{{ __('desk.type_all') }}</button>
            @foreach($types as $t)<button type="button" class="hc-chip" :aria-pressed="type === '{{ $t }}'" x-on:click="type = '{{ $t }}'">{{ __('desk.type_'.$t) }}</button>@endforeach
        @endif
    </div>
    <ul class="hc-queue">
        @foreach($data as $n => $t)
        <li x-show="(bucket === 'all' || bucket === '{{ $t['bucket'] }}') && (type === 'all' || type === '{{ $t['type'] }}') && (all || {{ $n }} < 8)">
            <a class="hc-task is-{{ $t['bucket'] }}" href="{{ $t['url'] }}" wire:navigate>
                <span class="hc-task-icon" aria-hidden="true"><x-hc.icon :name="$t['icon']" :size="18"/></span>
                <span class="hc-task-text">
                    <strong>{{ __('desk.kind_'.$t['kind']) }} <bdi dir="auto" class="hc-task-code">{{ $t['title'] }}</bdi></strong>
                    <small>@if($t['sub']){{ $t['sub'] }}@endif @if($t['time'])<span class="ltr">{{ $t['time'] }}</span>@endif</small>
                </span>
                <span class="hc-task-when">
                    @if($t['days'] !== null){{ $t['days'] === 0 ? __('desk.today') : __('desk.days', ['count' => $t['days']]) }}@elseif($t['date'])<span class="ltr">{{ $t['date'] }}</span>@endif
                </span>
                <span class="hc-task-go">{{ __('desk.action_'.$t['action']) }}</span>
            </a>
        </li>
        @endforeach
    </ul>
    @if(count($data) > 8)
        <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm hc-w-more" x-on:click="all = !all" x-text="all ? @js(__('desk.show_less')) : @js(__('desk.show_all', ['n' => count($data)]))"></button>
    @endif
    @endif
</div>
