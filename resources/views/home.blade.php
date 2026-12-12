<x-layouts.hc :title="__('hc.nav_home')">
    <div class="hc-home">
        <header class="hc-page-head">
            <div>
                <p class="hc-eyebrow">{{ __('hc.brand') }}</p>
                <h1>{{ __('hc.home_title', ['name' => auth()->user()->name]) }}</h1>
                @if($center)<p>{{ __('hc.home_intro', ['center' => $center]) }}</p>@endif
            </div>
        </header>
        @if(\App\Support\Help::isNewFor((int) auth()->id()))
        <x-hc.alert type="info" style="margin-block-end:16px">
            <div>{{ __('whatsnew.notice') }} <a href="{{ route('help', ['locale' => app()->getLocale()]) }}">{{ __('whatsnew.open') }}</a>
            <form method="POST" action="{{ route('help.dismiss', ['locale' => app()->getLocale()]) }}" style="display:inline">@csrf<button type="submit" class="hc-btn hc-btn-ghost hc-btn-sm">{{ __('whatsnew.close') }}</button></form></div>
        </x-hc.alert>
        @endif
        @if($desk !== [])
        {{-- Which cards show, and in what order, is kept in this browser for this account. --}}
        <section aria-labelledby="desk-title" style="margin-block-end:20px" x-data="deskCards('f2f-desk-{{ auth()->id() }}', @js(array_column($desk, 'key')))">
            <div class="hc-desk-head">
                <h2 id="desk-title">{{ __('desk.title') }}</h2>
                <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" x-on:click="editing = !editing" :aria-pressed="editing"><x-hc.icon name="settings" :size="16"/> <span x-text="editing ? @js(__('desk.done')) : @js(__('desk.customize'))"></span></button>
            </div>
            <div class="hc-grid hc-grid-stats">
                @foreach($desk as $card)
                    <div class="hc-desk-card" x-show="editing || !isHidden('{{ $card['key'] }}')" :class="{ 'is-off': isHidden('{{ $card['key'] }}') }" :style="{ order: position('{{ $card['key'] }}') }">
                    <a href="{{ route($card['route'], ['locale' => app()->getLocale()]) }}" class="row-link" style="text-decoration:none;color:inherit" data-desk="{{ $card['key'] }}" x-on:click="if (editing) $event.preventDefault()">
                        <x-hc.stat :label="__('desk.cards.'.$card['key'])" :value="number_format($card['count'])" :note="__('desk.notes.'.$card['key'])" :accent="['warn' => 'var(--warn, #b7791f)', 'danger' => 'var(--danger, #BE1F24)', 'neutral' => 'var(--muted)'][$card['tone']] ?? null"/>
                    </a>
                    <div class="hc-desk-tools" x-show="editing" x-cloak>
                        <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" x-on:click="move('{{ $card['key'] }}', -1)">{{ __('desk.earlier') }}</button>
                        <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" x-on:click="move('{{ $card['key'] }}', 1)">{{ __('desk.later') }}</button>
                        <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" x-on:click="toggle('{{ $card['key'] }}')" x-text="isHidden('{{ $card['key'] }}') ? @js(__('desk.show')) : @js(__('desk.hide'))"></button>
                    </div>
                    </div>
                @endforeach
            </div>
        </section>
        @endif
        @if($appointments->isNotEmpty())
        <x-hc.card :title="__('calendar.desk_title')" :subtitle="__('calendar.desk_note')" style="margin-block-end:20px">
            <ul class="hc-desk-list">
                @foreach($appointments as $s)
                    <li><a href="{{ route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $s->distribution_partner_id]) }}">
                        <strong class="ltr">{{ $s->slot_date }}</strong><span class="ltr">{{ $s->start_time ? \App\Services\Distributions\Calendar::label($s->start_time) : $s->slot_time }}</span>
                        <span>{{ app()->getLocale() === 'ar' ? $s->name_ar : ($s->name_en ?: $s->name_ar) }} · {{ $s->distribution }}</span>
                        <span class="age">{{ __('payouts.state_'.$s->state) }}</span>
                    </a></li>
                @endforeach
            </ul>
        </x-hc.card>
        @endif
        @if($waiting !== [])
        <x-hc.card :title="__('desk.waiting')" :subtitle="__('desk.waiting_note')" style="margin-block-end:20px">
            <ul class="hc-desk-list">
                @foreach($waiting as $row)
                    <li><a href="{{ route($row['type'] === 'visit' ? 'visits.show' : 'complaints.show', ['locale' => app()->getLocale(), 'center' => $centerId, $row['type'] => $row['id']]) }}">
                        <span class="hc-chip">{{ __('desk.types.'.$row['type']) }}</span><strong class="ltr">{{ $row['code'] }}</strong>
                        <span class="muted ltr">{{ $row['since'] ?? '—' }}</span>
                        @if($row['days'] !== null)<span class="age {{ $row['days'] > 30 ? 'is-old' : '' }}">{{ $row['days'] === 0 ? __('desk.today') : __('desk.days', ['count' => $row['days']]) }}</span>@endif
                    </a></li>
                @endforeach
            </ul>
        </x-hc.card>
        @endif
        <div class="hc-grid hc-grid-stats" style="margin-block-end:20px">
            @foreach($counts as $key => $value)
                <x-hc.stat :label="__('hc.stat_'.$key)" :value="number_format($value)" data-stat="{{ $key }}"/>
            @endforeach
        </div>
        <div class="hc-grid hc-grid-2">
            <x-hc.card :title="__('hc.home_programs')">
                @forelse($programs as $program)
                    <span class="hc-chip" style="margin-inline-end:8px"><strong class="ltr">{{ $program->code }}</strong>&nbsp;{{ $program->name }}</span>
                @empty
                    <p class="hc-hint">{{ __('hc.not_set') }}</p>
                @endforelse
            </x-hc.card>
            <x-hc.card :title="__('hc.home_next')">
                <p>{{ __('hc.home_next_note') }}</p>
            </x-hc.card>
        </div>
    </div>
</x-layouts.hc>
