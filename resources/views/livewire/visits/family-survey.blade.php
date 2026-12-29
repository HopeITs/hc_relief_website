<div class="visit-survey" x-data x-on:beforeunload.window="if ($wire.dirty) { $event.preventDefault(); $event.returnValue = '' }">

    <x-entry.clashes :rows="$clashRows" :by="$clashBy"/>
    @if(session('survey_status'))<div class="visit-notice" role="status"><x-hc.alert type="success">{{ session('survey_status') }}</x-hc.alert></div>@endif
    @if(session('survey_error'))<div class="visit-notice"><x-hc.alert type="danger">{{ session('survey_error') }}</x-hc.alert></div>@endif
    @if($draftAt)<div class="visit-notice"><x-hc.alert type="info">{{ __('survey.draft_restored', ['time' => $draftAt]) }} <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="discardDraft">{{ __('survey.draft_discard') }}</button></x-hc.alert></div>@endif
    @if(! $editable)<p class="visit-small visit-readonly">{{ $data['visit']['state'] !== 'done' ? __('survey.not_done') : __('survey.read_only') }}</p>@endif
    @if($previous)
    <div class="visit-notice"><x-hc.alert type="info"><p class="visit-copy">{{ __('survey.copy_hint') }}</p>
        <x-hc.button icon="copy" size="sm" variant="secondary" wire:click="copyPrevious">{{ __('survey.copy', ['name' => $previous->name ?: ($previous->visited_on ?? $previous->scheduled_on)]) }}</x-hc.button></x-hc.alert></div>
    @endif

    @include('livewire.visits.survey.family', ['root' => 'form'])
    @if($editable)<div class="visit-footer visit-end"><x-hc.button icon="check" type="button" wire:click="save" wire:loading.attr="disabled">{{ __('survey.save') }}</x-hc.button></div>@endif
</div>
