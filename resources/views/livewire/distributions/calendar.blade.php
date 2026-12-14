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
    .cal-day[data-add]{cursor:pointer;position:relative}.cal-day[data-add]::after{content:attr(data-add);position:absolute;inset-block-end:4px;inset-inline-end:8px;font-size:1.3rem;line-height:1;color:var(--brand);opacity:0;transition:opacity .15s;pointer-events:none}.cal-day[data-add]:hover::after{opacity:1}
    .cal-partners{border:0;margin:0;padding:0;min-width:0;display:grid;gap:8px}.cal-chips{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px}
    .cal-partner{display:grid;gap:2px;justify-items:start;text-align:start;min-height:52px;padding:6px 10px;border:1px solid var(--line-strong);border-inline-start-width:3px;border-radius:var(--radius-sm);background:var(--surface);color:var(--ink);font:inherit;font-weight:700;font-size:.88rem;cursor:pointer;transition:background .15s,border-color .15s}
    .cal-partner:hover{background:var(--surface-2)}.cal-partner small{font-weight:400;font-size:.76rem;color:var(--ok)}.cal-partner small.is-none{color:var(--muted)}
    .cal-partner.is-on{background:var(--brand-soft);border-color:var(--brand);box-shadow:inset 0 0 0 1px var(--brand)}
    .cal-many{display:flex;gap:8px;align-items:center;font-size:.85rem;color:var(--muted);cursor:pointer;min-height:32px}
    .cal-has{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:0;font-size:.82rem;color:var(--muted)}.cal-has button{border:1px solid var(--line);background:var(--surface-2);color:var(--ink);border-radius:999px;padding:2px 10px;font:inherit;cursor:pointer}
    .cal-times{display:grid;gap:10px}.cal-time{position:relative;min-width:0;margin:0;padding:12px;border:1px solid var(--line);border-radius:var(--radius-sm);display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr) minmax(0,1fr);gap:10px;animation:cal-in .18s ease-out}.cal-time:has(.cal-time-x){padding-inline-end:44px}.cal-time .hc-input{padding-inline:8px}#cal-day{width:min(600px,100%)}
    .cal-time-x{position:absolute;inset-block-start:32px;inset-inline-end:2px}@media (max-width:520px){.cal-time{grid-template-columns:1fr 1fr}.cal-time>:nth-of-type(1){grid-column:1/-1}}
    .cal-busy{grid-column:1/-1;display:flex;gap:6px;align-items:center;margin:0;font-size:.82rem;color:var(--warn,#b7791f);font-weight:700}
    .cal-more-times,.cal-submit{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
    @keyframes cal-in{from{opacity:0;transform:translateY(-4px)}}@media (prefers-reduced-motion:reduce){.cal-time{animation:none}}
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
                    @if($canManage) data-add="+" x-on:click.self="$wire.openDay('{{ $iso }}')" x-on:dragover.prevent x-on:drop.prevent="const id = Number($event.dataTransfer.getData('text/plain')); if (id && confirm(@js(__('calendar.confirm_move', ['date' => $iso])))) $wire.move(id, '{{ $iso }}')" @endif>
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
            <li wire:key="ds-{{ $s->id }}" @class([$tone($s), 'is-cancelled' => $s->cancelled_at])><button type="button" class="cal-row" wire:click="openSlot({{ $s->id }})"><strong class="ltr">{{ $time($s) }}</strong><span>{{ $name($s) }} · {{ $s->distribution }}</span></button>@if($canManage)<button type="button" class="hc-icon-btn" wire:click="addFor({{ $s->id }})" aria-label="{{ __('calendar.another', ['name' => $name($s)]) }}" title="{{ __('calendar.another', ['name' => $name($s)]) }}"><x-hc.icon name="plus" :size="16"/></button>@endif</li>
            @endforeach
        </ul>
        @else
        <p class="hc-hint">{{ __('calendar.day_empty') }}</p>
        @endif

        @if($canManage)
        <form wire:submit="add" class="cal-form" novalidate>
            <h3>{{ __('calendar.add') }}</h3>
            @if(session('calendar_status'))<div role="status"><x-hc.alert type="success">{{ session('calendar_status') }}</x-hc.alert></div>@endif
            <x-hc.field :label="__('calendar.distribution')" for="add-distribution" :error="$errors->first('distribution')">
                <select id="add-distribution" class="hc-select" wire:model.live="form.distribution"><option value="">{{ __('calendar.choose') }}</option>@foreach($distributions as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
            </x-hc.field>
            <p class="hc-hint">{{ __('calendar.no_distribution') }} <a href="{{ route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'new' => 1]) }}">{{ __('distributions.new_title') }}</a></p>

            @if($formLists->isNotEmpty())
            <fieldset class="cal-partners">
                <legend class="hc-label">{{ __($form['many'] ? 'calendar.lists' : 'calendar.partner') }}</legend>
                <div class="cal-chips">
                    @foreach($formLists as $l)
                    @php($has = $booked->get($l->id, collect())->count())
                    @php($on = in_array((string) $l->id, $form['lists'], true))
                    <button type="button" wire:key="fl-{{ $l->id }}" wire:click="pick({{ $l->id }})" aria-pressed="{{ $on ? 'true' : 'false' }}" @class(['cal-partner', $tone($l), 'is-on' => $on])>
                        <span>{{ $name($l) }}</span>
                        <small @class(['is-none' => ! $has])>{{ trans_choice('calendar.dates_count', $has, ['count' => $has]) }}</small>
                    </button>
                    @endforeach
                </div>
                @if($formLists->count() > 1)<label class="cal-many"><input type="checkbox" wire:model.live="form.many"> {{ __('calendar.many') }}</label>@endif
            </fieldset>
            @endif
            @error('lists')<p class="hc-error" role="alert">{{ $message }}</p>@enderror

            @if(count($form['lists']) === 1 && ($mine = $booked->get((int) $form['lists'][0])))
            <p class="cal-has"><span>{{ __('calendar.has_dates') }}</span>
                @foreach($mine as $s)<button type="button" wire:key="has-{{ $s->id }}" wire:click="openSlot({{ $s->id }})"><bdi>{{ $s->slot_date ? \Carbon\CarbonImmutable::parse($s->slot_date)->locale($loc)->isoFormat('D MMM') : '—' }} · {{ $time($s) }}</bdi></button>@endforeach
            </p>
            @endif

            <div class="cal-times">
                @foreach($form['times'] as $n => $row)
                <fieldset class="cal-time" wire:key="time-{{ $row['key'] }}">
                    <legend class="sr-only">{{ __('calendar.date_n', ['n' => $n + 1]) }}</legend>
                    <x-hc.field :label="__('distributions.slot_date')" :for="'add-date-'.$n" :error="$errors->first('times.'.$n.'.date')"><input id="add-date-{{ $n }}" type="date" class="hc-input ltr" wire:model.live.debounce.400ms="form.times.{{ $n }}.date" min="2000-01-01" max="2100-12-31"></x-hc.field>
                    <x-hc.field :label="__('calendar.start')" :for="'add-start-'.$n" :error="$errors->first('times.'.$n.'.start')"><input id="add-start-{{ $n }}" type="time" class="hc-input ltr" wire:model.live.debounce.400ms="form.times.{{ $n }}.start"></x-hc.field>
                    <x-hc.field :label="__('calendar.end_short')" :for="'add-end-'.$n" :error="$errors->first('times.'.$n.'.end')"><input id="add-end-{{ $n }}" type="time" class="hc-input ltr" wire:model="form.times.{{ $n }}.end"></x-hc.field>
                    @if(count($form['times']) > 1)<button type="button" class="hc-icon-btn cal-time-x" wire:click="removeTime({{ $n }})" aria-label="{{ __('calendar.remove_row', ['n' => $n + 1]) }}" title="{{ __('calendar.remove_row', ['n' => $n + 1]) }}"><x-hc.icon name="x" :size="16"/></button>@endif
                    @if(($busy[$n] ?? null)?->isNotEmpty())<p class="cal-busy"><x-hc.icon name="warning" :size="14"/> {{ __('calendar.busy', ['names' => $busy[$n]->map($name)->unique()->join('، ')]) }}</p>@endif
                </fieldset>
                @endforeach
                <div class="cal-more-times">
                    <x-hc.button variant="secondary" size="sm" icon="plus" wire:click="addTime">{{ __('calendar.add_time') }}</x-hc.button>
                    <x-hc.button variant="ghost" size="sm" icon="calendar" wire:click="addTime(true)">{{ __('calendar.add_next_day') }}</x-hc.button>
                </div>
                @error('times')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
            </div>

            @if($form['many'])
            <x-hc.field :label="__('calendar.gap')" for="add-gap" :error="$errors->first('gap')">
                <select id="add-gap" class="hc-select" wire:model="form.gap">@foreach([0, 15, 30, 45, 60, 90, 120] as $g)<option value="{{ $g }}">{{ $g === 0 ? __('calendar.gap_none') : __('calendar.minutes', ['count' => $g]) }}</option>@endforeach</select>
            </x-hc.field>
            @endif
            <x-hc.field :label="__('calendar.location')" for="add-location" :error="$errors->first('location')"><input id="add-location" class="hc-input" dir="auto" maxlength="150" wire:model="form.location"></x-hc.field>
            <x-hc.field :label="__('calendar.note')" for="add-note" :error="$errors->first('note')"><input id="add-note" class="hc-input" dir="auto" maxlength="255" wire:model="form.note"></x-hc.field>

            @php($total = count($form['times']) * count($form['lists']))
            <div class="cal-submit">
                <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled" wire:target="add">{{ $total > 1 ? trans_choice('calendar.add_count', $total, ['count' => $total]) : __('calendar.add') }}</x-hc.button>
                <span class="hc-hint">{{ $form['lists'] ? $formLists->filter(fn ($l) => in_array((string) $l->id, $form['lists'], true))->map($name)->join('، ') : ($formLists->isNotEmpty() ? __('calendar.pick_partner') : '') }}</span>
            </div>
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
        <p class="cal-badges"><x-hc.button variant="secondary" size="sm" icon="clipboard" :href="$listUrl($editing)">{{ __('distributions.open_list') }}</x-hc.button>
            @if($canManage)<x-hc.button variant="secondary" size="sm" icon="plus" wire:click="addFor({{ $editing->id }})">{{ __('calendar.another', ['name' => $name($editing)]) }}</x-hc.button>@endif</p>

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
