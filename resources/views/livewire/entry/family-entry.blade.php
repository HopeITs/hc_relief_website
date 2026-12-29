{{-- R13: one entry page: the family, its members and its M&E visit. --}}
@php
    $locale = app()->getLocale();
    $here = ['locale' => $locale, 'center' => $centerId, 'family' => $familyId];
    $name = fn ($o) => $locale === 'ar' ? $o['name_ar'] : ($o['name_en'] ?: $o['name_ar']);
    $err = fn (string $key) => $errors->first($key) ?: ($guide['shown'][$key] ?? '');
    $note = fn (string $key) => $guide['issues']['warnings'][$key] ?? null;
    $isOpen = fn (string $part) => in_array($part, $open, true);
@endphp
<div class="entry-screen" x-data="{ dirty: false }"
    x-on:coordinates-selected="$wire.$set('household.latitude', $event.detail.latitude, false); $wire.$set('household.longitude', $event.detail.longitude)"
    x-on:entry-member-added.window="setTimeout(() => { const card = document.getElementById($event.detail.id); card?.scrollIntoView({ block: 'start' }); card?.querySelector('input')?.focus({ preventScroll: true }); }, 60)"
    x-on:form-errors.window="setTimeout(() => $el.querySelector('.hc-error')?.closest('.hc-field, fieldset, div')?.scrollIntoView({ block: 'center' }), 150)">
    @if($familyId === null)@vite('resources/js/family-map.js')@endif
    <header class="hc-page-head">
        <div><h1>{{ __($familyId === null ? 'entry.title_new' : 'entry.title_family') }}</h1><p>{{ __('entry.intro') }}</p></div>
        <x-hc.button icon="x" variant="secondary" :href="$familyId === null ? route('families.index', ['locale' => $locale]) : route('families.show', $here)">{{ __('family-ui.cancel') }}</x-hc.button>
    </header>
    @if($fixed)<x-visits.fixed-line :title="$fixed['name'] ?? __('visits.fields.family')" :code="$fixed['code']" :code-href="route('families.show', $here)" :facts="$fixed['facts']" :edit="$fixed['can_edit'] ? route('families.edit', $here) : null"/>@endif

    <div class="hc-guided">
    <x-hc.guide-rail :guide="$guide">
        <p class="entry-kept"><x-hc.icon name="clock" :size="14"/> {{ __('entry.draft_kept') }}</p>
        <x-hc.button icon="check" type="submit" form="entry-form" class="entry-wide" wire:loading.attr="disabled" wire:target="save">{{ __('entry.save') }}</x-hc.button>
    </x-hc.guide-rail>
    <form id="entry-form" wire:submit="save" class="entry-sections hc-guided-form" autocomplete="off" novalidate>
        @if($draftAt)<x-hc.alert type="info">{{ __('entry.draft_restored', ['time' => $draftAt]) }} <x-hc.button size="sm" variant="secondary" icon="x" wire:click="discardDraft" wire:confirm="{{ __('entry.draft_discard_confirm') }}">{{ __('entry.draft_discard') }}</x-hc.button></x-hc.alert>@endif
        @if(session('entry_status'))<x-hc.alert type="success">{{ session('entry_status') }}</x-hc.alert>@endif
        @if($errors->any())<x-hc.alert type="danger">{{ __('people.fix_errors') }}</x-hc.alert>@endif

        @if($familyId === null)
        <x-hc.card id="step-family" :title="__('entry.family')">
            <div class="entry-grid">
                @if($centers->count() > 1)<x-hc.field :label="__('family-ui.center')" for="entry-center"><select id="entry-center" class="hc-select" wire:model.live.number="selectedCenter">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $locale === 'ar' ? $c->name_ar : $c->name_en }}</option>@endforeach</select></x-hc.field>@endif
                <x-hc.field :label="__('families.fields.code')" for="entry-code" :error="$err('household.code')" :hint="$note('household.code')" required><input id="entry-code" class="hc-input ltr" maxlength="10" required wire:model.live.blur="household.code" aria-invalid="{{ $err('household.code') ? 'true' : 'false' }}"></x-hc.field>
                @foreach(['city_id' => 'cities', 'area_id' => 'areas', 'denomination_id' => 'denominations'] as $field => $list)
                <x-hc.field :label="__('families.fields.'.$field)" :for="'entry-'.$field" :error="$err('household.'.$field)" required><select id="entry-{{ $field }}" class="hc-select" wire:model.live="household.{{ $field }}" aria-invalid="{{ $err('household.'.$field) ? 'true' : 'false' }}"><option value="">{{ __('family-ui.none') }}</option>@foreach($homeLists[$list] as $o)<option value="{{ $o['id'] }}">{{ $name($o) }}</option>@endforeach</select></x-hc.field>
                @endforeach
                <x-hc.field class="entry-2" :label="__('families.fields.address')" for="entry-address" :error="$err('household.address')"><input id="entry-address" class="hc-input" maxlength="200" wire:model.live.blur="household.address"></x-hc.field>
                @if($contacts)<x-hc.field :label="__('families.fields.mobile')" for="entry-mobile" :error="$err('household.mobile')"><input id="entry-mobile" type="tel" inputmode="tel" class="hc-input ltr" maxlength="30" wire:model.live.blur="household.mobile"></x-hc.field>@endif
            </div>
            <x-entry.more part="home" :open="$isOpen('home')" :label="__('entry.more')">
                <div class="entry-grid">
                    <x-hc.field :label="__('families.fields.booklet_number')" for="entry-booklet" :error="$err('household.booklet_number')"><input id="entry-booklet" class="hc-input ltr" maxlength="60" wire:model.live.blur="household.booklet_number"></x-hc.field>
                    @foreach(['building_no', 'floor'] as $field)<x-hc.field :label="__('families.fields.'.$field)" :for="'entry-'.$field" :error="$err('household.'.$field)"><input id="entry-{{ $field }}" type="number" step="1" class="hc-input ltr" wire:model.live.blur="household.{{ $field }}"></x-hc.field>@endforeach
                    @if($contacts)@foreach(['mobile_2', 'landline'] as $field)<x-hc.field :label="__('families.fields.'.$field)" :for="'entry-'.$field" :error="$err('household.'.$field)"><input id="entry-{{ $field }}" type="tel" inputmode="tel" class="hc-input ltr" maxlength="30" wire:model.live.blur="household.{{ $field }}"></x-hc.field>@endforeach @endif
                    <x-hc.field :label="__('families.fields.visit_suitable')" for="entry-suitable" :error="$err('household.visit_suitable')"><select id="entry-suitable" class="hc-select" wire:model.live="household.visit_suitable"><option value="">{{ __('family-ui.unknown') }}</option><option value="1">{{ __('tables.yes') }}</option><option value="0">{{ __('tables.no') }}</option></select></x-hc.field>
                    <label class="hc-check entry-all"><input type="checkbox" wire:model.live="household.lives_with_other_family"><span>{{ __('families.fields.lives_with_other_family') }}</span></label>
                    @foreach(['latitude' => 90, 'longitude' => 180] as $field => $max)<x-hc.field :label="__('families.fields.'.$field)" :for="'entry-'.$field" :error="$err('household.'.$field)"><input id="entry-{{ $field }}" name="{{ $field }}" type="number" step="0.000001" min="-{{ $max }}" max="{{ $max }}" class="hc-input ltr" wire:model.live.blur="household.{{ $field }}"></x-hc.field>@endforeach
                    <div class="entry-all family-screen">@include('livewire.families.styles')
                        <x-hc.button size="sm" icon="x" variant="secondary" wire:click="clearCoordinates">{{ __('family-ui.clear_coordinates') }}</x-hc.button>
                        @include('livewire.families.map', ['latitude' => $household['latitude'], 'longitude' => $household['longitude'], 'editable' => true])</div>
                    @foreach(['notes', 'partner_notes'] as $field)<x-hc.field class="entry-all" :label="__('families.fields.'.$field)" :for="'entry-'.$field" :error="$err('household.'.$field)"><textarea id="entry-{{ $field }}" class="hc-textarea" rows="3" dir="auto" wire:model.live.blur="household.{{ $field }}"></textarea></x-hc.field>@endforeach
                </div>
            </x-entry.more>
        </x-hc.card>
        @endif

        @if($registered !== [] || $canPeople)
        <section id="step-members" class="entry-group" aria-labelledby="entry-members-title">
            <h2 id="entry-members-title">{{ __('entry.members') }}</h2>
            @foreach($registered as $p)
            <div class="entry-registered" wire:key="registered-{{ $p['id'] }}">
                <x-visits.fixed-line :title="$p['name']" :edit="$canPeople ? route('people.edit', ['locale' => $locale, 'center' => $centerId, 'person' => $p['id']]) : null"
                    :facts="array_filter([__('family-ui.relation') => $p['relation'] ?: ($p['is_receiver'] ? __('family-ui.receiver') : null), __('people.fields.sex') => $p['sex'] ? __('people.sex.'.$p['sex']) : null, __('record.birth') => $p['birth_date'] ? \App\Services\People\PersonLabels::birth($p['birth_date']) : null, __('record.age') => $p['age']], fn ($x) => $x !== null && $x !== '')"/>
                @if($recording)
                <x-entry.more :part="'a'.$p['id']" :open="$isOpen('a'.$p['id'])" :label="__('entry.health_work')">
                    @if(isset($answers[$p['id']]))<div class="visit-screen">@include('livewire.visits.survey.person', ['form' => $answers[$p['id']], 'root' => 'answers.'.$p['id'], 'idp' => 'a'.$p['id'], 'who' => 'a'.$p['id'], 'sex' => $p['sex'], 'rail' => false, 'editable' => true, 'compare' => $comparePeople[$p['id']] ?? null])</div>@endif
                </x-entry.more>
                @endif
            </div>
            @endforeach
            @foreach($members as $i => $member)@include('livewire.entry.member')@endforeach
            @if($canPeople)<div><x-hc.button icon="plus" variant="secondary" wire:click="addMember" wire:loading.attr="disabled">{{ __('entry.add_member') }}</x-hc.button></div>@endif
        </section>
        @endif

        @if($canVisit)
        <x-hc.card id="step-visit" :title="__('entry.visit')">
            <fieldset class="entry-choice"><legend class="sr-only">{{ __('entry.visit') }}</legend>
                @foreach(['1' => 'entry.visit_now', '0' => 'entry.visit_later'] as $v => $text)<label class="hc-check"><input type="radio" name="visit-now" value="{{ $v }}" wire:model.live="visit.now"><span>{{ __($text) }}</span></label>@endforeach
            </fieldset>
            @if($recording && $err('visit.now'))<p class="hc-error" role="alert">{{ $err('visit.now') }}</p>@endif
            @if(! $recording && isset($guide['issues']['errors']['visit.now']))<p class="hc-error" role="alert">{{ $guide['issues']['errors']['visit.now'] }}</p><x-hc.button size="sm" variant="secondary" icon="x" wire:click="clearAnswers" wire:confirm="{{ __('entry.clear_answers_confirm') }}">{{ __('entry.clear_answers') }}</x-hc.button>@endif
            @if($today)<x-hc.alert type="info">{{ __('entry.done_today') }} <a class="row-link" href="{{ route('visits.show', ['locale' => $locale, 'center' => $centerId, 'visit' => $today, 'tab' => 'family']) }}">{{ __('entry.open_today') }}</a></x-hc.alert>@endif
            @if($recording)
            @if($visitId)<p class="hc-hint">{{ __('entry.scheduled', ['date' => $visit['scheduled_on']]) }}</p>@endif
            <div class="entry-grid">
                <x-hc.field :label="__('visits.fields.visited_on')" for="entry-visited" :error="$err('visit.visited_on') ?: $err('visit.scheduled_on')" required><input id="entry-visited" type="date" class="hc-input" max="{{ now()->toDateString() }}" wire:model.live.blur="visit.visited_on" aria-invalid="{{ $err('visit.visited_on') ? 'true' : 'false' }}"></x-hc.field>
                <x-hc.field :label="__('visits.fields.me_round')" for="entry-round" :error="$err('visit.me_round')" required><select id="entry-round" class="hc-select ltr" wire:model.live="visit.me_round">@foreach(array_unique([...\App\Services\Visits\VisitService::ME_ROUNDS, (int) $visit['me_round']]) as $r)<option value="{{ $r }}">M&amp;E - {{ $r }}</option>@endforeach</select></x-hc.field>
                @foreach([1, 2] as $p)<x-hc.field :label="__('visits.fields.visitor_'.$p)" :for="'entry-visitor-'.$p" :error="$err('visit.visitor_'.$p)"><select id="entry-visitor-{{ $p }}" class="hc-select" wire:model.live="visit.visitor_{{ $p }}"><option value="">{{ __('visits.none') }}</option>@foreach($visitors as $o)<option value="{{ $o['id'] }}">{{ $name($o) }}</option>@endforeach</select></x-hc.field>@endforeach
                <x-hc.field class="entry-2" :label="__('visits.fields.other_visitors')" for="entry-others" :error="$err('visit.other_visitors')"><input id="entry-others" class="hc-input" maxlength="150" wire:model.live.blur="visit.other_visitors"></x-hc.field>
                <x-hc.field class="entry-all" :label="__('visits.fields.story')" for="entry-story" :error="$err('visit.story')"><textarea id="entry-story" class="hc-textarea" rows="4" dir="auto" wire:model.live.blur="visit.story"></textarea></x-hc.field>
            </div>
            <p class="hc-hint">{{ __('entry.links_hint') }}</p>
            @endif
        </x-hc.card>
        @if($recording)
        <section id="step-survey" class="entry-group visit-screen" aria-labelledby="entry-survey-title">
            <h2 id="entry-survey-title">{{ __('entry.survey') }}</h2>
            @if($previous)<x-hc.alert type="info"><p class="visit-copy">{{ __('survey.copy_hint') }}</p><x-hc.button icon="copy" size="sm" variant="secondary" wire:click="copyPrevious" wire:loading.attr="disabled">{{ __('survey.copy', ['name' => $previous->name ?: ($previous->visited_on ?? $previous->scheduled_on)]) }}</x-hc.button></x-hc.alert>@endif
            @include('livewire.visits.survey.family', ['form' => $survey, 'root' => 'survey', 'idp' => 'survey', 'rail' => false, 'editable' => true, 'data' => $stored])
        </section>
        @endif
        @endif

        <div class="entry-end"><x-hc.button icon="check" type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('entry.save') }}</x-hc.button></div>
    </form>
    </div>
</div>
