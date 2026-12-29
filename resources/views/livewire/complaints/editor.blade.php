{{-- R15: new complaint. --}}
<div class="complaint-screen">
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('complaints.title') }}</p><h1>{{ __('complaints.new') }} · <span class="ltr">{{ $familyCode }}</span></h1></div>
        <div><x-hc.button variant="secondary" icon="home-heart" :href="route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $familyId])">{{ __('complaints.family_file') }}</x-hc.button></div></header>
    <x-hc.card>
        <form wire:submit="save" class="complaint-form">
            <div class="complaint-grid">
                <x-hc.field :label="__('complaints.received_on')" for="received_on" :required="true"><input id="received_on" type="date" class="hc-input" wire:model="form.received_on" max="{{ now()->toDateString() }}"></x-hc.field>
                <x-hc.field :label="__('complaints.within_criteria')" for="within_criteria" :hint="__('complaints.suggested', ['value' => __('complaints.within.'.$suggestion)])">
                    <select id="within_criteria" class="hc-select" wire:model="form.within_criteria">@foreach(\App\Services\Complaints\ComplaintService::WITHIN as $w)<option value="{{ $w }}">{{ __('complaints.within.'.$w) }}</option>@endforeach</select></x-hc.field>
                <x-hc.field :label="__('complaints.assignee')" for="assigned_to"><select id="assigned_to" class="hc-select" wire:model="form.assigned_to"><option value="">{{ __('complaints.unassigned') }}</option>@foreach($assignees as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></x-hc.field>
                <x-hc.field :label="__('complaints.follow_up_on')" for="follow_up_on"><input id="follow_up_on" type="date" class="hc-input" wire:model="form.follow_up_on"></x-hc.field>
            </div>
            <label class="hc-check"><input type="checkbox" wire:model="form.is_priority"><span>{{ __('complaints.priority') }}</span></label>
            <x-hc.field :label="__('complaints.description')" for="description" :required="true"><textarea id="description" class="hc-textarea" rows="5" maxlength="5000" dir="auto" wire:model="form.description"></textarea></x-hc.field>
            <div class="complaint-actions"><x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('complaints.save_new') }}</x-hc.button></div>
        </form>
    </x-hc.card>
</div>
