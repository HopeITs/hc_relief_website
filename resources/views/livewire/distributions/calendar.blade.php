{{-- Distribution calendar: reminders, month (drag to move) or agenda, and the day / appointment drawers. --}}
@php($ar = app()->getLocale() === 'ar')
@php($loc = $ar ? 'ar_SY' : 'en')
@php($name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar))
@php($time = fn ($s) => $s->start_time ? \App\Services\Distributions\Calendar::label($s->start_time) : ($s->slot_time ?: '—'))
@php($tone = fn ($s) => ['F2F' => 'cal-f2f', 'MPC' => 'cal-mpc'][$s->program_code ?? ''] ?? 'cal-other')
@php($listUrl = fn ($s) => route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $s->distribution_partner_id]))
<div class="cal-screen">
    @once
    <style>
    .cal-screen{min-width:0}
    .cal-reminders{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));margin-block-end:16px}
    .cal-reminder{padding:12px 16px}.cal-reminder summary{cursor:pointer}.cal-reminder ul{list-style:none;margin:8px 0 0;padding:0;display:grid;gap:6px;max-height:220px;overflow:auto}
    .cal-nav{display:flex;flex-wrap:wrap;align-items:center;gap:8px}.cal-nav h2{font-size:1.1rem;font-weight:700;min-width:11ch;text-align:center}
    .cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));border-block-start:1px solid var(--line)}
    .cal-weekday{padding:6px 8px;font-size:.75rem;font-weight:700;color:var(--muted);border-block-end:1px solid var(--line);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .cal-day{min-width:0;min-height:112px;padding:4px;display:flex;flex-direction:column;gap:3px;border-block-end:1px solid var(--line);border-inline-end:1px solid var(--line)}
    .cal-day.is-outside{background:var(--surface-2)}
    .cal-date{display:flex;justify-content:space-between;align-items:center;gap:4px;border:0;background:none;color:inherit;cursor:pointer;padding:2px 4px;border-radius:6px;font-weight:700;font-variant-numeric:tabular-nums}
    .cal-date:hover{background:var(--brand-soft)}.cal-day.is-today .cal-date{background:var(--brand);color:var(--brand-ink)}
    .cal-count{display:none;font-size:.7rem;border-radius:999px;padding:0 6px;background:var(--brand-soft);color:var(--brand)}
    .cal-chip,.cal-more{border:0;border-inline-start:3px solid var(--line-strong);background:var(--surface-2);color:inherit;border-radius:4px;padding:2px 6px;font-size:.74rem;text-align:start;cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .cal-more{border:0;background:none;color:var(--muted)}
    .cal-screen .cal-f2f,.cal-f2f{border-inline-start-color:var(--brand)}.cal-screen .cal-mpc,.cal-mpc{border-inline-start-color:#2563a8}
    .cal-screen .is-cancelled{opacity:.55;text-decoration:line-through}
    .cal-flag{display:inline-block;font-weight:700;color:var(--warn,#b7791f);margin-inline-end:4px}
    .cal-agenda section{padding:12px 16px;border-block-start:1px solid var(--line)}.cal-agenda h2{font-weight:700;margin-block-end:8px}
    .cal-agenda ul,.cal-list{list-style:none;margin:0;padding:0;display:grid;gap:8px}
    .cal-agenda li,.cal-list li{display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;border-inline-start:3px solid var(--line-strong);padding-inline-start:10px}
    .cal-row{display:flex;flex-wrap:wrap;gap:4px 14px;align-items:center;border:0;background:none;color:inherit;cursor:pointer;text-align:start;padding:4px 0}
    .cal-badges{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
    .cal-form{display:grid;gap:12px;margin-block-start:20px;padding-block-start:16px;border-block-start:1px solid var(--line)}.cal-form h3{font-weight:700}
    .cal-pair{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .cal-lists{display:grid;gap:6px;max-height:200px;overflow:auto;border:1px solid var(--line);border-radius:var(--radius-sm);padding:8px 12px}
    @media (max-width:760px){.cal-day{min-height:56px}.cal-chip,.cal-more{display:none}.cal-count{display:inline}.cal-weekday{font-size:.62rem;padding:4px 2px}}
    </style>
    @endonce
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('calendar.title') }}</h1><p>{{ __($canManage ? 'calendar.intro' : 'calendar.intro_view') }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <x-hc.button :variant="$view === 'month' ? 'primary' : 'secondary'" wire:click="$set('view', 'month')" aria-pressed="{{ $view === 'month' ? 'true' : 'false' }}">{{ __('calendar.month') }}</x-hc.button>
            <x-hc.button :variant="$view === 'agenda' ? 'primary' : 'secondary'" wire:click="$set('view', 'agenda')" aria-pressed="{{ $view === 'agenda' ? 'true' : 'false' }}">{{ __('calendar.agenda') }}</x-hc.button>
        </div>
    </header>

    @if(session('calendar_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('calendar_status') }}</x-hc.alert></div>@endif

    @if($reminders['unapproved']->isNotEmpty() || $reminders['overdue']->isNotEmpty())
    <div class="cal-reminders">
        @foreach(['unapproved' => $reminders['unapproved'], 'overdue' => $reminders['overdue']] as $key => $items)
            @if($items->isNotEmpty())
            <details class="hc-card cal-reminder">
                <summary><strong>{{ __('calendar.reminders.'.$key) }}</strong> <x-hc.badge tone="warn">{{ $items->count() }}</x-hc.badge></summary>
                <ul>
                    @foreach($items as $s)
                    <li wire:key="rem-{{ $key }}-{{ $s->id }}"><a class="row-link" href="{{ $listUrl($s) }}">{{ $name($s) }} · {{ $s->distribution }}</a> <span class="muted ltr">{{ $s->slot_date }}</span></li>
                    @endforeach
                </ul>
            </details>
            @endif
        @endforeach
    </div>
    @endif

    <x-hc.card flush>
        <div class="hc-toolbar">
            @if($view === 'month')
            <div class="cal-nav">
                <x-hc.button variant="secondary" size="sm" wire:click="shift(-1)">{{ __('calendar.previous') }}</x-hc.button>
                <h2>{{ $first->locale($loc)->isoFormat('MMMM YYYY') }}</h2>
                <x-hc.button variant="secondary" size="sm" wire:click="shift(1)">{{ __('calendar.next') }}</x-hc.button>
                <x-hc.button variant="ghost" size="sm" wire:click="today">{{ __('calendar.today') }}</x-hc.button>
            </div>
            @else
            <div class="hc-field"><label class="hc-label" for="cal-days">{{ __('calendar.period') }}</label>
                <select id="cal-days" class="hc-select" wire:model.live="days">@foreach(['7', '30', '90'] as $d)<option value="{{ $d }}">{{ __('calendar.next_days', ['count' => $d]) }}</option>@endforeach</select></div>
            @endif
            @if($centers->count() > 1)
            <div class="hc-field"><label class="hc-label" for="cal-center">{{ __('distributions.center') }}</label>
                <select id="cal-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $name($c) }}</option>@endforeach</select></div>
            @endif
            <div class="hc-field"><label class="hc-label" for="cal-program">{{ __('distributions.fields.program_id') }}</label>
                <select id="cal-program" class="hc-select" wire:model.live="program"><option value="">{{ __('distributions.all') }}</option>@foreach($programs as $p)<option value="{{ $p->id }}">{{ $name($p) }}</option>@endforeach</select></div>
            <div class="hc-field"><label class="hc-label" for="cal-partner">{{ __('calendar.partner') }}</label>
                <select id="cal-partner" class="hc-select" wire:model.live="partner"><option value="">{{ __('distributions.all') }}</option>@foreach($partners as $p)<option value="{{ $p->id }}">{{ $name($p) }}</option>@endforeach</select></div>
            <div class="hc-field"><label class="hc-label" for="cal-distribution">{{ __('calendar.distribution') }}</label>
                <select id="cal-distribution" class="hc-select" wire:model.live="distribution"><option value="">{{ __('distributions.all') }}</option>@foreach($distributions as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
        </div>

        @if($view === 'month')
        <div class="cal-grid">
            @for($i = 0; $i < 7; $i++)<div class="cal-weekday">{{ $from->addDays($i)->locale($loc)->isoFormat('dddd') }}</div>@endfor
            @for($date = $from; $date <= $to; $date = $date->addDay())
                @php($iso = $date->toDateString())
                @php($slots = $byDay->get($iso, collect()))
                <div wire:key="day-{{ $iso }}" @class(['cal-day', 'is-outside' => ! $date->isSameMonth($first), 'is-today' => $date->isToday()])
                    @if($canManage) x-on:dragover.prevent x-on:drop.prevent="const id = Number($event.dataTransfer.getData('text/plain')); if (id && confirm(@js(__('calendar.confirm_move', ['date' => $iso])))) $wire.move(id, '{{ $iso }}')" @endif>
                    <button type="button" class="cal-date" wire:click="openDay('{{ $iso }}')" aria-label="{{ __('calendar.open_day', ['date' => $iso]) }}">
                        <span>{{ $date->day }}</span>@if($slots->isNotEmpty())<span class="cal-count">{{ $slots->count() }}</span>@endif
                    </button>
                    @foreach($slots->take(3) as $s)
                        <button type="button" wire:key="chip-{{ $s->id }}" wire:click="openSlot({{ $s->id }})" @class(['cal-chip', $tone($s), 'is-cancelled' => $s->cancelled_at])
                            title="{{ $time($s) }} · {{ $name($s) }} · {{ $s->distribution }}"
                            @if($canManage && ! $s->cancelled_at) draggable="true" x-on:dragstart="$event.dataTransfer.setData('text/plain', '{{ $s->id }}')" @endif>
                            @if($clashes->has($s->id) || $s->odd_hour)<span class="cal-flag" aria-label="{{ __($clashes->has($s->id) ? 'calendar.clash' : 'calendar.odd_hour') }}">!</span>@endif
                            <span class="ltr">{{ $s->start_time ?? '—' }}</span> {{ $name($s) }}
                        </button>
                    @endforeach
                    @if($slots->count() > 3)<button type="button" class="cal-more" wire:click="openDay('{{ $iso }}')">+{{ $slots->count() - 3 }}</button>@endif
                </div>
            @endfor
        </div>
        @else
        <div class="cal-agenda">
            @forelse($byDay as $iso => $slots)
                <section wire:key="agenda-{{ $iso }}">
                    <h2>{{ \Carbon\CarbonImmutable::parse($iso)->locale($loc)->isoFormat('dddd D MMMM YYYY') }}</h2>
                    <ul>
                    @foreach($slots as $s)
                        <li wire:key="row-{{ $s->id }}" @class([$tone($s), 'is-cancelled' => $s->cancelled_at])>
                            <button type="button" class="cal-row" wire:click="openSlot({{ $s->id }})">
                                <strong class="ltr">{{ $time($s) }}</strong>
                                <span>{{ $name($s) }} · {{ $s->distribution }}</span>
                                <span class="muted">{{ trans_choice('calendar.families', $s->families, ['count' => number_format($s->families)]) }}@if($s->location) · {{ $s->location }}@endif</span>
                            </button>
                            <span class="cal-badges">
                                @if($s->cancelled_at)<x-hc.badge tone="warn">{{ __('calendar.cancelled') }}</x-hc.badge>@else<x-hc.badge :tone="$s->list_approved ? 'ok' : null">{{ __('payouts.state_'.$s->state) }}</x-hc.badge>@endif
                                @if($clashes->has($s->id))<x-hc.badge tone="warn">{{ __('calendar.clash') }}</x-hc.badge>@endif
                                @if($s->odd_hour)<x-hc.badge tone="warn">{{ __('calendar.odd_hour') }}</x-hc.badge>@endif
                                <x-hc.button variant="secondary" size="sm" icon="clipboard" :href="$listUrl($s)">{{ __('distributions.open_list') }}</x-hc.button>
                            </span>
                        </li>
                    @endforeach
                    </ul>
                </section>
            @empty
                <x-hc.empty :title="__('calendar.empty')" icon="calendar">{{ __($canManage ? 'calendar.empty_hint' : 'calendar.empty_view') }}</x-hc.empty>
                @if($canManage)<div style="text-align:center;padding-block-end:20px"><x-hc.button icon="plus" wire:click="openDay('{{ now()->toDateString() }}')">{{ __('calendar.add') }}</x-hc.button></div>@endif
            @endforelse
        </div>
        @endif
    </x-hc.card>

    @if($day)
    <x-hc.drawer id="cal-day" :title="\Carbon\CarbonImmutable::parse($day)->locale($loc)->isoFormat('dddd D MMMM YYYY')">
        @if($daySlots->isNotEmpty())
        <ul class="cal-list">
            @foreach($daySlots as $s)
            <li wire:key="ds-{{ $s->id }}" @class([$tone($s), 'is-cancelled' => $s->cancelled_at])><button type="button" class="cal-row" wire:click="openSlot({{ $s->id }})"><strong class="ltr">{{ $time($s) }}</strong><span>{{ $name($s) }} · {{ $s->distribution }}</span></button></li>
            @endforeach
        </ul>
        @else
        <p class="hc-hint">{{ __('calendar.day_empty') }}</p>
        @endif

        @if($canManage)
        <form wire:submit="add" class="cal-form">
            <h3>{{ __('calendar.add') }}</h3>
            <x-hc.field :label="__('calendar.distribution')" for="add-distribution" :error="$errors->first('distribution')">
                <select id="add-distribution" class="hc-select" wire:model.live="form.distribution"><option value="">{{ __('calendar.choose') }}</option>@foreach($distributions as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
            </x-hc.field>
            <p class="hc-hint">{{ __('calendar.no_distribution') }} <a href="{{ route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'new' => 1]) }}">{{ __('distributions.new_title') }}</a></p>
            @if($formLists->isNotEmpty())
            <fieldset class="cal-lists"><legend class="hc-label">{{ __('calendar.lists') }}</legend>
                @foreach($formLists as $l)<label wire:key="fl-{{ $l->id }}"><input type="checkbox" value="{{ $l->id }}" wire:model="form.lists"> {{ $name($l) }} <span class="muted ltr">{{ $l->program_code }}</span></label>@endforeach
            </fieldset>
            @endif
            @error('lists')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
            <div class="cal-pair">
                <x-hc.field :label="__('calendar.start')" for="add-start" :error="$errors->first('start')"><input id="add-start" type="time" class="hc-input ltr" wire:model="form.start"></x-hc.field>
                <x-hc.field :label="__('calendar.end')" for="add-end" :error="$errors->first('end')"><input id="add-end" type="time" class="hc-input ltr" wire:model="form.end"></x-hc.field>
            </div>
            <x-hc.field :label="__('calendar.gap')" for="add-gap" :error="$errors->first('gap')">
                <select id="add-gap" class="hc-select" wire:model="form.gap">@foreach([0, 15, 30, 45, 60, 90, 120] as $g)<option value="{{ $g }}">{{ $g === 0 ? __('calendar.gap_none') : __('calendar.minutes', ['count' => $g]) }}</option>@endforeach</select>
            </x-hc.field>
            <x-hc.field :label="__('calendar.location')" for="add-location" :error="$errors->first('location')"><input id="add-location" class="hc-input" dir="auto" maxlength="150" wire:model="form.location"></x-hc.field>
            <x-hc.field :label="__('calendar.note')" for="add-note" :error="$errors->first('note')"><input id="add-note" class="hc-input" dir="auto" maxlength="255" wire:model="form.note"></x-hc.field>
            @error('date')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
            <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled">{{ __('calendar.add') }}</x-hc.button>
        </form>
        @endif
    </x-hc.drawer>
    @endif

    @if($editing)
    <x-hc.drawer id="cal-slot" :title="$name($editing).' · '.$editing->distribution">
        <p><strong class="ltr">{{ $editing->slot_date }}</strong> · <span class="ltr">{{ $time($editing) }}</span> · {{ trans_choice('calendar.families', $editing->families, ['count' => number_format($editing->families)]) }}</p>
        <p class="cal-badges">
            <x-hc.badge :tone="$editing->list_approved ? 'ok' : null">{{ __('payouts.state_'.$editing->state) }}</x-hc.badge>
            @if($editing->postponed_from)<x-hc.badge tone="warn">{{ __('calendar.postponed_from', ['date' => substr($editing->postponed_from, 0, 10)]) }}</x-hc.badge>@endif
            @if($editing->odd_hour)<x-hc.badge tone="warn">{{ __('calendar.odd_hour') }}</x-hc.badge>@endif
        </p>
        @if($editing->cancelled_at)<x-hc.alert type="warning">{{ __('calendar.cancelled_because', ['reason' => $editing->cancel_reason]) }}</x-hc.alert>@endif
        <p><x-hc.button variant="secondary" size="sm" icon="clipboard" :href="$listUrl($editing)">{{ __('distributions.open_list') }}</x-hc.button></p>

        @if($canManage)
        <form wire:submit="save" class="cal-form">
            <x-hc.field :label="__('distributions.slot_date')" for="edit-date" :error="$errors->first('date')"><input id="edit-date" type="date" class="hc-input ltr" wire:model="edit.date" min="2000-01-01" max="2100-12-31"></x-hc.field>
            <div class="cal-pair">
                <x-hc.field :label="__('calendar.start')" for="edit-start" :error="$errors->first('start')"><input id="edit-start" type="time" class="hc-input ltr" wire:model="edit.start"></x-hc.field>
                <x-hc.field :label="__('calendar.end')" for="edit-end" :error="$errors->first('end')"><input id="edit-end" type="time" class="hc-input ltr" wire:model="edit.end"></x-hc.field>
            </div>
            <x-hc.field :label="__('calendar.location')" for="edit-location" :error="$errors->first('location')"><input id="edit-location" class="hc-input" dir="auto" maxlength="150" wire:model="edit.location"></x-hc.field>
            <x-hc.field :label="__('calendar.note')" for="edit-note" :error="$errors->first('note')"><input id="edit-note" class="hc-input" dir="auto" maxlength="255" wire:model="edit.note"></x-hc.field>
            <x-hc.button type="submit" wire:loading.attr="disabled">{{ __('calendar.save') }}</x-hc.button>
        </form>
        <div class="cal-form">
            @if($editing->cancelled_at)
                <x-hc.button variant="secondary" wire:click="restoreSlot">{{ __('calendar.restore') }}</x-hc.button>
            @else
                <x-hc.field :label="__('calendar.reason')" for="edit-reason" :error="$errors->first('reason')"><input id="edit-reason" class="hc-input" dir="auto" maxlength="255" wire:model="reason"></x-hc.field>
                <x-hc.button variant="secondary" wire:click="cancelSlot">{{ __('calendar.cancel') }}</x-hc.button>
            @endif
            <x-hc.button variant="danger" icon="trash" wire:click="remove" wire:confirm="{{ __('distributions.confirm_remove_slot') }}">{{ __('calendar.remove') }}</x-hc.button>
        </div>
        @elseif($editing->location || $editing->note)
        <p>{{ $editing->location }}</p><p class="muted">{{ $editing->note }}</p>
        @endif
    </x-hc.drawer>
    @endif
</div>
