<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.week') }}</h2><p>{{ __('desk.wd.week') }}</p></div><a class="hc-btn hc-btn-ghost hc-btn-sm" href="{{ route('distributions.calendar', ['locale' => app()->getLocale()]) }}" wire:navigate>{{ __('desk.open') }}</a></header>
    <ol class="hc-week">
        @foreach($data as $day)
        @php($d = \Illuminate\Support\Carbon::parse($day['date'])->locale(app()->getLocale()))
        <li class="{{ $loop->first ? 'is-today' : '' }} {{ $day['slots'] === [] ? 'is-empty' : '' }}">
            <span class="hc-week-day"><b>{{ $d->translatedFormat('D') }}</b><span class="ltr">{{ $d->format('d') }}</span></span>
            <span class="hc-week-slots">
                @forelse($day['slots'] as $s)
                    <a href="{{ route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $s->distribution_partner_id]) }}" wire:navigate dir="auto">
                        <span class="ltr">{{ $s->start_time ? \App\Services\Distributions\Calendar::label($s->start_time) : $s->slot_time }}</span> {{ app()->getLocale() === 'ar' ? $s->name_ar : ($s->name_en ?: $s->name_ar) }}
                    </a>
                @empty
                    <span class="hc-hint">—</span>
                @endforelse
            </span>
        </li>
        @endforeach
    </ol>
</div>
