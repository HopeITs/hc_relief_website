{{-- A reminder or a meeting: new, or the one that is open. The buttons are the slot. --}}
@props(['mayTell', 'form'])
<form wire:submit="saveReminder" class="cal-form" novalidate>
    <x-hc.field :label="__('calendar.reminder_title')" for="rem-title" :error="$errors->first('title')"><input id="rem-title" class="hc-input" dir="auto" maxlength="150" wire:model="reminder.title"></x-hc.field>
    <div class="cal-pair">
        <x-hc.field :label="__('distributions.slot_date')" for="rem-date" :error="$errors->first('date')"><input id="rem-date" type="date" class="hc-input ltr" wire:model="reminder.date" min="2000-01-01" max="2100-12-31"></x-hc.field>
        <x-hc.field :label="__('calendar.time_optional')" for="rem-start" :error="$errors->first('start')"><input id="rem-start" type="time" class="hc-input ltr" wire:model="reminder.start"></x-hc.field>
        <x-hc.field :label="__('calendar.repeats')" for="rem-repeats" :error="$errors->first('repeats')"><select id="rem-repeats" class="hc-select" wire:model.live="reminder.repeats"><option value="">{{ __('calendar.repeat.once') }}</option>@foreach(\App\Services\Calendar\Reminders::REPEATS as $r)<option value="{{ $r }}">{{ __('calendar.repeat.'.$r) }}</option>@endforeach</select></x-hc.field>
        @if(($form['repeats'] ?? '') !== '')<x-hc.field :label="__('calendar.until')" for="rem-until" :error="$errors->first('until')"><input id="rem-until" type="date" class="hc-input ltr" wire:model="reminder.until" max="2100-12-31"></x-hc.field>@endif
        @if($mayTell)<x-hc.field :label="__('calendar.who_sees')" for="rem-audience" :error="$errors->first('audience')"><select id="rem-audience" class="hc-select" wire:model="reminder.audience"><option value="me">{{ __('calendar.for_me') }}</option><option value="team">{{ __('calendar.for_team') }}</option></select></x-hc.field>@endif
    </div>
    <x-hc.field :label="__('calendar.note')" for="rem-note" :error="$errors->first('note')"><input id="rem-note" class="hc-input" dir="auto" maxlength="255" wire:model="reminder.note"></x-hc.field>
    <div class="cal-submit">{{ $slot }}</div>
</form>
