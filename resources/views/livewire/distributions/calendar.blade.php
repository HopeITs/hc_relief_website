{{--
    R23: one calendar for every date. Month (drag to move), week or list; a kind is switched on and off; a day, a new appointment and
    each date open in a window in the middle. Kinds are told apart by icon and name, never by colour alone.
--}}
@php($ar = app()->getLocale() === 'ar')
@php($loc = $ar ? 'ar_SY' : 'en')
@php($name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar))
@php($time = fn ($s) => $s->start_time ? \App\Services\Distributions\Calendar::label($s->start_time) : ($s->slot_time ?: '—'))
@php($icons = \App\Services\Calendar\UnifiedCalendar::KINDS)
@php($long = fn (string $iso) => \Carbon\CarbonImmutable::parse($iso)->locale($loc)->isoFormat('dddd D MMMM YYYY'))
@php($listUrl = fn ($s) => route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $s->distribution_partner_id]))
@php($weekly = $view === 'week')
@php($partner = $fields === [])
<div class="cal-screen">
    <header class="hc-page-head">
        <div><h1>{{ __('calendar.title') }}</h1><p>{{ __($partner ? 'calendar.intro_partner' : ($canManage ? 'calendar.intro' : 'calendar.intro_view')) }}</p></div>
        <div><x-hc.button icon="plus" wire:click="startAdding">{{ __('calendar.new') }}</x-hc.button></div>
    </header>

    @if(session('calendar_status') && ! $day)<div class="cal-said" role="status"><x-hc.alert type="success">{{ session('calendar_status') }}</x-hc.alert></div>@endif
    @foreach(['date', 'start'] as $key)@if(! $itemId && ! $slotId && $errors->has($key))<div class="cal-said"><x-hc.alert type="error">{{ $errors->first($key) }}</x-hc.alert></div>@endif @endforeach

    @if(collect($alerts)->contains(fn ($items) => $items->isNotEmpty()))
    <div class="cal-reminders">
        @foreach($alerts as $key => $items)
            @if($items->isNotEmpty())
            <details class="hc-card cal-reminder">
                <summary><x-hc.icon name="warning" :size="18"/><strong>{{ __('calendar.reminders.'.$key) }}</strong> <x-hc.badge tone="warn">{{ $items->count() }}</x-hc.badge></summary>
                <ul>
                    @foreach($items as $s)
                    @if($key === 'undated')
                    <li wire:key="rem-undated-{{ $s->id }}"><a class="row-link" href="{{ route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $s->id]) }}">{{ $name($s) }} · {{ $s->distribution }}</a>
                        <x-hc.button variant="secondary" size="sm" icon="plus" wire:click="addForList({{ $s->id }})" :aria-label="__('calendar.add_for', ['name' => $name($s)])">{{ __('calendar.add') }}</x-hc.button></li>
                    @else
                    <li wire:key="rem-{{ $key }}-{{ $s->id }}"><a class="row-link" href="{{ $listUrl($s) }}">{{ $name($s) }} · {{ $s->distribution }}</a> <span class="muted ltr">{{ $s->slot_date }}</span></li>
                    @endif
                    @endforeach
                </ul>
            </details>
            @endif
        @endforeach
    </div>
    @endif

    @if(! $partner)<x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown"/>@endif
    <x-hc.card flush>
        <div class="hc-toolbar cal-toolbar">
            @if($view !== 'agenda')
            <div class="cal-nav">
                <x-hc.button variant="secondary" size="sm" wire:click="shift(-1)">{{ __('calendar.previous') }}</x-hc.button>
                <h2 aria-live="polite">{{ $weekly ? $from->locale($loc)->isoFormat('D MMMM').' – '.$to->locale($loc)->isoFormat('D MMMM YYYY') : $first->locale($loc)->isoFormat('MMMM YYYY') }}</h2>
                <x-hc.button variant="secondary" size="sm" wire:click="shift(1)">{{ __('calendar.next') }}</x-hc.button>
                <x-hc.button variant="secondary" size="sm" wire:click="today">{{ __($weekly ? 'calendar.this_week' : 'calendar.today') }}</x-hc.button>
            </div>
            @else
            <div class="hc-field"><label class="hc-label" for="cal-days">{{ __('calendar.period') }}</label>
                <select id="cal-days" class="hc-select" wire:model.live="days">@foreach(['7', '30', '90'] as $d)<option value="{{ $d }}">{{ __('calendar.next_days', ['count' => $d]) }}</option>@endforeach</select></div>
            @endif
            @if($centers->count() > 1)
            <div class="hc-field"><label class="hc-label" for="cal-center">{{ __('distributions.center') }}</label>
                <select id="cal-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $name($c) }}</option>@endforeach</select></div>
            @endif
            <div class="cal-switch" role="group" aria-label="{{ __('calendar.shape') }}">
                @foreach(['month', 'week', 'agenda'] as $v)<button type="button" wire:click="showView('{{ $v }}')" aria-pressed="{{ $view === $v ? 'true' : 'false' }}">{{ __('calendar.'.$v) }}</button>@endforeach
            </div>
        </div>
        @if(count($kinds) > 1)
        <div class="cal-kinds" role="group" aria-label="{{ __('calendar.kinds') }}">
            @foreach($kinds as $k)
            @php($on = ! in_array($k, $hide, true))
            <button type="button" class="cal-kind" wire:key="kind-{{ $k }}" wire:click="toggleKind('{{ $k }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"><x-hc.icon :name="$on ? 'check' : $icons[$k]" :size="16"/> {{ __('calendar.kinds_of.'.$k) }} <b>{{ $counts[$k] ?? 0 }}</b></button>
            @endforeach
        </div>
        @endif

        @if($view === 'month')
        <div class="cal-grid">
            @for($i = 0; $i < 7; $i++)<div class="cal-weekday"><span class="cal-long">{{ $from->addDays($i)->locale($loc)->isoFormat('dddd') }}</span><span class="cal-short">{{ $from->addDays($i)->locale($loc)->isoFormat('ddd') }}</span></div>@endfor
            @for($date = $from; $date <= $to; $date = $date->addDay())
                @php($iso = $date->toDateString())
                @php($events = $byDay->get($iso, collect()))
                @php($fit = $events->count() > 4 ? 3 : 4)
                <div wire:key="day-{{ $iso }}" @class(['cal-day', 'is-outside' => ! $date->isSameMonth($first), 'is-today' => $date->isToday()]) data-add="+" x-on:click.self="$wire.startAdding('', '{{ $iso }}')"
                    x-on:dragover.prevent x-on:drop.prevent="const [kind, id] = $event.dataTransfer.getData('text/plain').split(':'); if (Number(id) && confirm(@js(__('calendar.confirm_move', ['date' => $long($iso)])))) $wire.move(Number(id), '{{ $iso }}', kind)">
                    <button type="button" class="cal-date" wire:click="openDay('{{ $iso }}')" aria-label="{{ __('calendar.open_day', ['date' => $long($iso)]) }}: {{ trans_choice('calendar.dates_n', $events->count(), ['count' => $events->count()]) }}">
                        <span>{{ $date->day }}</span>@if($events->isNotEmpty())<span class="cal-count">{{ $events->count() }}</span>@endif
                    </button>
                    @foreach($events->take($fit) as $e)<x-calendar.chip :event="$e" :icon="$icons[$e->kind]"/>@endforeach
                    @if($events->count() > $fit)<button type="button" class="cal-more" wire:click="openDay('{{ $iso }}')">{{ __('calendar.more', ['count' => $events->count() - $fit]) }}</button>@endif
                </div>
            @endfor
        </div>
        @elseif($weekly)
        <div class="cal-week">
            @for($date = $from; $date <= $to; $date = $date->addDay())
                @php($iso = $date->toDateString())
                <section wire:key="week-{{ $iso }}" @class(['cal-week-day', 'is-today' => $date->isToday()])
                    x-on:dragover.prevent x-on:drop.prevent="const [kind, id] = $event.dataTransfer.getData('text/plain').split(':'); if (Number(id) && confirm(@js(__('calendar.confirm_move', ['date' => $long($iso)])))) $wire.move(Number(id), '{{ $iso }}', kind)">
                    <h3><span>{{ $date->locale($loc)->isoFormat('dddd') }}</span> <span>{{ $date->locale($loc)->isoFormat('D MMM') }}</span></h3>
                    @forelse($byDay->get($iso, []) as $e)<x-calendar.chip :event="$e" :icon="$icons[$e->kind]" full/>@empty<p class="cal-none">{{ __('calendar.none') }}</p>@endforelse
                    <x-hc.button variant="secondary" size="sm" icon="plus" wire:click="startAdding('', '{{ $iso }}')" :aria-label="__('calendar.add_on', ['date' => $long($iso)])">{{ __('calendar.add_short') }}</x-hc.button>
                </section>
            @endfor
        </div>
        @else
        <div class="cal-agenda">
            @forelse($byDay as $iso => $events)
                <section wire:key="agenda-{{ $iso }}">
                    <h2>{{ $long($iso) }}@if($iso === now()->toDateString()) <x-hc.badge>{{ __('calendar.today_word') }}</x-hc.badge>@endif</h2>
                    <ul class="cal-list">@foreach($events as $e)<x-calendar.row :event="$e" :icon="$icons[$e->kind]"/>@endforeach</ul>
                </section>
            @empty
                <x-hc.empty :title="__('calendar.empty')" icon="calendar">{{ __('calendar.empty_hint') }}</x-hc.empty>
            @endforelse
        </div>
        @endif
    </x-hc.card>

    @if($day)
    <x-hc.drawer id="cal-day" :title="$adding === '' ? $long($day) : __('calendar.new')">
        @if(session('calendar_status'))<div role="status"><x-hc.alert type="success">{{ session('calendar_status') }}</x-hc.alert></div>@endif
        @if($adding !== '')<h3 class="cal-day-name">{{ $long($day) }}</h3>@endif
        @if($dayEvents->isNotEmpty())
        @if($adding !== '')<details class="cal-that-day"><summary>{{ __('calendar.that_day') }} <b>{{ $dayEvents->count() }}</b></summary>@endif
        <ul class="cal-list">@foreach($dayEvents as $e)<x-calendar.row :event="$e" :icon="$icons[$e->kind]" :again="$canManage"/>@endforeach</ul>
        @if($adding !== '')</details>@endif
        @elseif($adding === '')
        <p class="hc-hint">{{ __('calendar.day_empty') }}</p>
        @endif

        @if($adding === '')
        <div class="cal-submit"><x-hc.button icon="plus" wire:click="startAdding">{{ __('calendar.new') }}</x-hc.button></div>
        @else
        @if(count($addable) > 1)
        <div class="cal-switch is-kinds" role="group" aria-label="{{ __('calendar.which_kind') }}">
            @foreach($addable as $k)<button type="button" wire:click="startAdding('{{ $k }}')" aria-pressed="{{ $adding === $k ? 'true' : 'false' }}"><x-hc.icon :name="$icons[$k]" :size="18"/> {{ __('calendar.kind.'.$k) }}</button>@endforeach
        </div>
        @endif
        @if($adding === 'slot' && $canManage)
        <form wire:submit="add" class="cal-form" novalidate>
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
                    <button type="button" wire:key="fl-{{ $l->id }}" wire:click="pick({{ $l->id }})" aria-pressed="{{ $on ? 'true' : 'false' }}" @class(['cal-partner', 'is-on' => $on])>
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
        @elseif($adding === 'visit')
        <form wire:submit="addVisit" class="cal-form" novalidate>
            @if($familyId)
            <p class="cal-has"><strong class="ltr">{{ $familyCode }}</strong> <x-hc.button variant="secondary" size="sm" wire:click="changeFamily">{{ __('calendar.other_family') }}</x-hc.button></p>
            @else
            <x-hc.field :label="__('calendar.family')" for="visit-family" :hint="__('calendar.family_hint')"><input id="visit-family" class="hc-input ltr" autocomplete="off" maxlength="10" wire:model.live.debounce.300ms="familySearch"></x-hc.field>
            @if(trim($familySearch) !== '')
            <div class="cal-has" role="group" aria-label="{{ __('calendar.family') }}">@forelse($families as $f)<button type="button" class="ltr" wire:key="vf-{{ $f->id }}" wire:click="pickFamily({{ $f->id }})">{{ $f->code }}</button>@empty<span>{{ __('calendar.no_family') }}</span>@endforelse</div>
            @endif
            @endif
            @error('family')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
            <x-hc.field :label="__('visits.fields.visit_type_id')" for="visit-type" :error="$errors->first('type')"><select id="visit-type" class="hc-select" wire:model="visit.type">@foreach($visitTypes as $t)<option value="{{ $t['id'] }}">{{ $ar ? $t['name_ar'] : ($t['name_en'] ?: $t['name_ar']) }}</option>@endforeach</select></x-hc.field>
            <div class="cal-pair">
                <x-hc.field :label="__('distributions.slot_date')" for="visit-date"><input id="visit-date" type="date" class="hc-input ltr" wire:model="visit.date"></x-hc.field>
                <x-hc.field :label="__('calendar.time_optional')" for="visit-time"><input id="visit-time" type="time" class="hc-input ltr" wire:model="visit.time"></x-hc.field>
            </div>
            <div class="cal-submit"><x-hc.button type="submit" icon="plus" wire:loading.attr="disabled" wire:target="addVisit">{{ __('calendar.add_visit') }}</x-hc.button></div>
        </form>
        @elseif($adding === 'reminder')
        <x-calendar.reminder-form :may-tell="$mayTell" :form="$reminder"><x-hc.button type="submit" icon="plus" wire:loading.attr="disabled" wire:target="saveReminder">{{ __('calendar.add_reminder') }}</x-hc.button></x-calendar.reminder-form>
        @endif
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

    @if($item)
    <x-hc.drawer id="cal-item" :title="$item->title">
        <p>@if($item->code !== '')<strong class="ltr">{{ $item->code }}</strong> · @endif{{ $item->date === '' ? '' : $long($item->date) }}@if($item->time !== '') · <span class="ltr">{{ preg_match('/\A\d{2}:\d{2}\z/', $item->time) ? \App\Services\Distributions\Calendar::label($item->time) : $item->time }}</span>@endif</p>
        @if($item->late || $item->by !== '')<p class="cal-badges">@if($item->late)<x-hc.badge tone="warn">{{ __('calendar.late') }}</x-hc.badge>@endif @if($item->by !== '')<span class="muted">{{ $item->by }}</span>@endif</p>@endif
        @if($item->text !== '' && ! ($itemKind === 'reminder' && $item->can))<p dir="auto">{{ $item->text }}</p>@endif
        @if($item->url || $item->family)
        <p class="cal-badges">
            @if($item->url)<x-hc.button variant="secondary" size="sm" :icon="$icons[$itemKind]" :href="$item->url">{{ __('calendar.open.'.$itemKind) }}</x-hc.button>@endif
            @if($item->family)<x-hc.button variant="secondary" size="sm" icon="folder" :href="$item->family">{{ __('calendar.family_file') }}</x-hc.button>@endif
        </p>
        @endif
        @if($item->can && $itemKind === 'reminder')
        @if($item->row->repeats)<p class="hc-hint">{{ __('calendar.whole_series') }}</p>@endif
        <x-calendar.reminder-form :may-tell="$mayTell || $item->row->audience === 'team'" :form="$reminder">
            <x-hc.button type="submit" wire:loading.attr="disabled" wire:target="saveReminder">{{ __('calendar.save') }}</x-hc.button>
            <x-hc.button variant="danger" icon="trash" wire:click="deleteReminder" wire:confirm="{{ __($item->row->repeats ? 'calendar.confirm_delete_series' : 'calendar.confirm_delete') }}">{{ __('calendar.delete_reminder') }}</x-hc.button>
        </x-calendar.reminder-form>
        @elseif($item->can)
        <form wire:submit="saveItem" class="cal-form" novalidate>
            <div class="cal-pair">
                <x-hc.field :label="__('distributions.slot_date')" for="item-date" :error="$errors->first('date')"><input id="item-date" type="date" class="hc-input ltr" wire:model="edit.date"></x-hc.field>
                @if($itemKind === 'visit')<x-hc.field :label="__('calendar.time_optional')" for="item-time" :error="$errors->first('start')"><input id="item-time" type="time" class="hc-input ltr" wire:model="edit.start"></x-hc.field>@endif
            </div>
            <div class="cal-submit"><x-hc.button type="submit" wire:loading.attr="disabled" wire:target="saveItem">{{ __('calendar.save') }}</x-hc.button></div>
        </form>
        @if($itemKind === 'visit')
        <div class="cal-form">
            <x-hc.field :label="__('calendar.reason')" for="item-reason" :error="$errors->first('reason')"><input id="item-reason" class="hc-input" dir="auto" maxlength="255" wire:model="reason"></x-hc.field>
            <div class="cal-submit"><x-hc.button variant="secondary" icon="x" wire:click="cancelVisit">{{ __('calendar.cancel_visit') }}</x-hc.button></div>
        </div>
        @endif
        @endif
    </x-hc.drawer>
    @endif
</div>
