<div class="visit-screen">
    @include('livewire.visits.styles')
    @php($label = fn ($o) => app()->getLocale() === 'ar' ? $o['name_ar'] : ($o['name_en'] ?: $o['name_ar']))
    @php($back = $visitId ? route('visits.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'visit' => $visitId]) : route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $familyId]))
    <header class="hc-page-head"><div><h1>{{ __($visitId ? 'visits.edit' : 'visits.create') }}</h1><p class="ltr">{{ $familyCode }}</p></div><x-hc.button variant="secondary" :href="$back">{{ __('visits.cancel') }}</x-hc.button></header>
    <form wire:submit="save" class="visit-sections" novalidate>
        <x-hc.card :title="__('visits.details')"><div class="visit-grid">
            <x-hc.field :label="__('visits.fields.visit_type_id')" for="visit-type" :error="$errors->first('visit_type_id')" required>
                <select id="visit-type" class="hc-select" wire:model.live="form.visit_type_id" required>@foreach($lookups['types'] as $o)<option value="{{ $o['id'] }}">{{ $label($o) }}{{ !$o['is_active'] ? ' · '.__('visits.inactive') : '' }}</option>@endforeach</select></x-hc.field>
            @if($isMe)
            <x-hc.field :label="__('visits.fields.me_round')" for="visit-round" :error="$errors->first('me_round')" required>
                <select id="visit-round" class="hc-select ltr" wire:model="form.me_round" required>@foreach($rounds as $r)<option value="{{ $r }}">M&amp;E - {{ $r }}</option>@endforeach</select></x-hc.field>
            @else
            <x-hc.field :label="__('visits.fields.name')" for="visit-name" :error="$errors->first('name')" :hint="__('visits.name_hint')">
                <input id="visit-name" class="hc-input" wire:model="form.name" maxlength="60"></x-hc.field>
            @endif
            <x-hc.field :label="__('visits.fields.scheduled_on')" for="visit-scheduled" :error="$errors->first('scheduled_on')" required>
                <input id="visit-scheduled" type="date" class="hc-input" wire:model="form.scheduled_on" required aria-invalid="{{ $errors->has('scheduled_on') ? 'true' : 'false' }}"></x-hc.field>
            <x-hc.field :label="__('visits.fields.scheduled_time')" for="visit-time" :error="$errors->first('scheduled_time')">
                <input id="visit-time" class="hc-input ltr" wire:model="form.scheduled_time" maxlength="20" placeholder="14:30" inputmode="numeric"></x-hc.field>
            <fieldset class="visit-wide" style="border:0;margin:0;padding:0"><legend class="hc-label" style="margin-block-end:8px">{{ __('visits.fields.state') }}</legend>
                <div class="visit-states">@foreach(\App\Services\Visits\VisitService::STATES as $s)<label class="visit-state"><input type="radio" name="visit-state" value="{{ $s }}" wire:model.live="form.state"> {{ __('visits.states.'.$s) }}</label>@endforeach</div>
                @error('state')<p class="hc-error" role="alert">{{ $message }}</p>@enderror</fieldset>
            @if($form['state'] === 'done')
            <x-hc.field :label="__('visits.fields.visited_on')" for="visit-visited" :error="$errors->first('visited_on')" required>
                <input id="visit-visited" type="date" class="hc-input" wire:model="form.visited_on" max="{{ now()->format('Y-m-d') }}" required aria-invalid="{{ $errors->has('visited_on') ? 'true' : 'false' }}"></x-hc.field>
            @elseif(in_array($form['state'], ['cancelled', 'cancelled_final'], true))
            <x-hc.field class="visit-wide" :label="__('visits.fields.cancel_reason')" for="visit-reason" :error="$errors->first('cancel_reason')" required>
                <input id="visit-reason" class="hc-input" wire:model="form.cancel_reason" maxlength="255" required aria-invalid="{{ $errors->has('cancel_reason') ? 'true' : 'false' }}"></x-hc.field>
            @endif
            @error('visited_on')@if($form['state'] !== 'done')<p class="hc-error visit-wide" role="alert">{{ $message }}</p>@endif @enderror
        </div></x-hc.card>
        <x-hc.card :title="__('visits.results')" :subtitle="__('visits.results_hint')"><div class="visit-grid">
            @foreach([1, 2] as $p)
            <x-hc.field :label="__('visits.fields.visitor_'.$p)" :for="'visit-visitor-'.$p" :error="$errors->first('visitor_'.$p)">
                <select id="visit-visitor-{{ $p }}" class="hc-select" wire:model="form.visitor_{{ $p }}"><option value="">{{ __('visits.none') }}</option>@foreach($lookups['visitors'] as $o)<option value="{{ $o['id'] }}">{{ $label($o) }}{{ !$o['is_active'] ? ' · '.__('visits.inactive') : '' }}</option>@endforeach</select></x-hc.field>
            @endforeach
            <x-hc.field class="visit-wide" :label="__('visits.fields.other_visitors')" for="visit-others" :error="$errors->first('other_visitors')">
                <input id="visit-others" class="hc-input" wire:model="form.other_visitors" maxlength="150"></x-hc.field>
            @foreach(range(1, \App\Services\Visits\VisitService::LINKS) as $p)
            <x-hc.field class="visit-wide" :label="__('visits.fields.link', ['n' => $p])" :for="'visit-link-'.$p" :error="$errors->first('link_'.$p)">
                <input id="visit-link-{{ $p }}" type="url" class="hc-input ltr" wire:model="form.link_{{ $p }}" maxlength="500" placeholder="https://"></x-hc.field>
            @endforeach
            <x-hc.field class="visit-wide" :label="__('visits.fields.story')" for="visit-story" :error="$errors->first('story')">
                <textarea id="visit-story" class="hc-textarea" rows="6" wire:model="form.story"></textarea></x-hc.field>
        </div></x-hc.card>
        <div class="visit-footer"><x-hc.button variant="secondary" :href="$back">{{ __('visits.cancel') }}</x-hc.button><x-hc.button type="submit" wire:loading.attr="disabled">{{ __('visits.save') }}</x-hc.button></div>
    </form>
</div>
