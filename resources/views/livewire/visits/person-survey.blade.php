<div class="visit-survey" x-data x-on:beforeunload.window="if ($wire.dirty) { $event.preventDefault(); $event.returnValue = '' }">
    @if(! $editable)<p class="visit-small visit-readonly">{{ $visit->state !== 'done' ? __('survey.not_done') : __('survey.read_only') }}</p>@endif
    @if($people === [])
        <x-hc.empty :title="__('survey.person.none')" />
    @else
    <div class="survey-people" role="group" aria-label="{{ __('survey.person.choose') }}">
        @foreach($people as $p)
        <button type="button" wire:click="choose({{ $p['id'] }})" wire:key="sp-{{ $p['id'] }}" aria-pressed="{{ $p['id'] === $personId ? 'true' : 'false' }}" @class(['survey-person', 'is-active' => $p['id'] === $personId])>
            <span>{{ $p['name'] }}</span>@if($p['relation'])<small>{{ $p['relation'] }}</small>@endif
            @if($p['answered'])<x-hc.icon name="check" :size="14" aria-label="{{ __('survey.person.answered') }}"/>@endif
        </button>
        @endforeach
    </div>

    @php($member = collect($people)->firstWhere('id', $personId))
    @if($member)
    <x-visits.fixed-line wire:key="fixed-{{ $personId }}" :title="$member['name']" :edit="$canEditPerson ? route('people.edit', ['locale' => app()->getLocale(), 'center' => $centerId, 'person' => $personId]) : null"
        :facts="array_filter([__('family-ui.relation') => $member['relation'], __('people.fields.sex') => $member['sex'] ? __('people.sex.'.$member['sex']) : null,
            __('record.birth') => $member['birth'] ? \App\Services\People\PersonLabels::birth($member['birth']) : null, __('record.age') => \App\Services\People\PersonLabels::age($member['birth'])], fn ($x) => $x !== null && $x !== '')"/>
    @endif
    <x-entry.clashes :rows="$clashRows" :by="$clashBy"/>
    @if(session('survey_status'))<div class="visit-notice" role="status"><x-hc.alert type="success">{{ session('survey_status') }}</x-hc.alert></div>@endif
    @if(session('survey_error'))<div class="visit-notice"><x-hc.alert type="danger">{{ session('survey_error') }}</x-hc.alert></div>@endif
    @if($draftAt)<div class="visit-notice"><x-hc.alert type="info">{{ __('survey.draft_restored', ['time' => $draftAt]) }} <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="discardDraft">{{ __('survey.draft_discard') }}</button></x-hc.alert></div>@endif
    @if($previous)
    <div class="visit-notice"><x-hc.alert type="info"><p class="visit-copy">{{ __('survey.copy_hint') }}</p>
        <x-hc.button icon="copy" size="sm" variant="secondary" wire:click="copyPrevious">{{ __('survey.copy', ['name' => $previous->name ?: ($previous->visited_on ?? $previous->scheduled_on)]) }}</x-hc.button></x-hc.alert></div>
    @endif

    @include('livewire.visits.survey.person', ['root' => 'form', 'who' => $personId, 'sex' => $member['sex'] ?? null])
    @if($editable)<div class="visit-footer visit-end"><x-hc.button icon="check" type="button" wire:click="save" wire:loading.attr="disabled">{{ __('survey.save') }}</x-hc.button></div>@endif
    @endif
</div>
