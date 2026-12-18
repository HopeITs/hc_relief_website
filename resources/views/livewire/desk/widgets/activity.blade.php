<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.activity') }}</h2><p>{{ __('desk.wd.activity') }}</p></div><a class="hc-btn hc-btn-ghost hc-btn-sm" href="{{ route('admin.audit', ['locale' => app()->getLocale()]) }}" wire:navigate>{{ __('desk.open') }}</a></header>
    <ul class="hc-activity">
        @forelse($data as $e)
        <li class="{{ $e->outcome === 'denied' ? 'is-denied' : '' }}"><span class="ltr">{{ $e->event_type }}</span><small>{{ $e->who ?? '—' }} · <span class="ltr">{{ substr((string) $e->occurred_at, 5, 11) }}</span></small></li>
        @empty
        <li class="hc-hint">{{ __('desk.activity_none') }}</li>
        @endforelse
    </ul>
</div>
