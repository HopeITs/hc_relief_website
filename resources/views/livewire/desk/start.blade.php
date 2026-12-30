{{-- R24: up to three things to do now, each with its reason and a button that says what it does; beside them today and tomorrow. --}}
<section class="hc-card hc-start" aria-labelledby="start-title">
    <div class="hc-start-tasks">
        <h2 id="start-title">{{ __('desk.start') }}</h2>
        @if($start === [])
        <p class="hc-start-none"><x-hc.icon name="check" :size="20"/> {{ __('desk.start_none') }}</p>
        @else
        <ol>
            @foreach($start as $t)
            <li class="is-{{ $t['bucket'] }}" wire:key="start-{{ $loop->index }}">
                <span class="hc-task-icon" aria-hidden="true"><x-hc.icon :name="$t['icon']" :size="20"/></span>
                <span class="hc-start-text">
                    <strong>{{ __('desk.kind_'.$t['kind']) }} <bdi dir="auto" class="hc-task-code">{{ $t['title'] }}</bdi></strong>
                    <small>{{ $t['why'] }}@if($t['sub']) · <bdi dir="auto">{{ $t['sub'] }}</bdi>@endif @if($t['more'] > 0) · {{ __('desk.start_more', ['n' => number_format($t['more'])]) }}@endif</small>
                </span>
                <a class="hc-btn {{ $loop->first ? 'hc-btn-primary' : 'hc-btn-secondary' }}" href="{{ $t['url'] }}" wire:navigate aria-label="{{ __('desk.action_'.$t['action']) }}: {{ $t['title'] }}">{{ __('desk.action_'.$t['action']) }}</a>
            </li>
            @endforeach
        </ol>
        @endif
    </div>
    <div class="hc-start-dates">
        <header><h2>{{ __('desk.dates') }}</h2><a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ route('distributions.calendar', ['locale' => app()->getLocale(), 'center' => $centerId]) }}" wire:navigate>{{ __('desk.calendar') }}</a></header>
        @foreach($dates as $day => $events)
        <h3>{{ __($loop->first ? 'desk.today' : 'desk.tomorrow') }}</h3>
        @if($events->isEmpty())
        <p class="hc-hint">{{ __('desk.dates_none') }}</p>
        @else
        <ul>
            @foreach($events->take(3) as $e)
            <li wire:key="date-{{ $e->key }}">
                <x-hc.icon :name="\App\Services\Calendar\UnifiedCalendar::KINDS[$e->kind]" :size="16"/>
                <span>@if($e->clock !== '')<b class="ltr">{{ $e->clock }}</b> @endif<a href="{{ $e->url ?? route('distributions.calendar', ['locale' => app()->getLocale(), 'center' => $centerId, 'view' => 'agenda']) }}" wire:navigate><bdi dir="auto">{{ $e->title }}</bdi></a> <small>{{ __('calendar.kind.'.$e->kind) }}</small></span>
            </li>
            @endforeach
        </ul>
        @if($events->count() > 3)<p class="hc-hint">{{ __('desk.dates_more', ['n' => $events->count() - 3]) }}</p>@endif
        @endif
        @endforeach
    </div>
</section>
