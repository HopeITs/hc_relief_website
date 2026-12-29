{{-- T23: one complaint. System lines of the timeline are stored as sys:<what>:<value> and translated here. --}}
@php($ar = app()->getLocale() === 'ar')
@php($line = function ($u) {
    if (! str_starts_with($u->note, 'sys:')) return $u->note;
    [, $what, $value] = array_pad(explode(':', $u->note, 3), 3, '');
    return match ($what) {
        'created' => __('complaints.sys_created'), 'status' => __('complaints.sys_status', ['status' => __('complaints.statuses.'.$u->status)]),
        'within' => __('complaints.sys_within', ['value' => __('complaints.within.'.$value)]), 'assigned' => __('complaints.sys_assigned', ['name' => $value]),
        'unassigned' => __('complaints.sys_unassigned'), default => '',
    };
})
<div class="complaint-screen">
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('complaints.title') }}</p><h1><span class="ltr">{{ $c->family_code }}</span> · {{ __('complaints.number', ['id' => $c->id]) }}</h1></div>
        <div class="complaint-actions">
            <x-hc.button icon="back" variant="secondary" :href="route('complaints.index', ['locale' => app()->getLocale()])">{{ __('complaints.back') }}</x-hc.button>
            <x-hc.button variant="secondary" icon="home-heart" :href="route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $c->family_id])">{{ __('complaints.family_file') }}</x-hc.button>
            <x-attachments.button owner="complaint" :id="$complaintId" :center="$centerId" :count="$attachmentCount" :name="$c->family_code" size="" />
        </div>
    </header>
    <div class="complaint-sections">
    @if(session('complaints_status'))<x-hc.alert type="success">{{ session('complaints_status') }}</x-hc.alert>@endif

    <x-hc.card :title="__('complaints.details')">
        @if($canManage && $c->status !== 'closed' && ! $editing)<x-slot:actions><x-hc.button variant="secondary" size="sm" icon="edit" wire:click="edit">{{ __('complaints.edit') }}</x-hc.button></x-slot:actions> @endif
        @if($editing)
        <form wire:submit="save" class="complaint-form">
            <x-entry.clashes :rows="$clashRows" :by="$clashBy"/>
            <div class="complaint-grid">
                <x-hc.field :label="__('complaints.received_on')" for="received_on" :required="true"><input id="received_on" type="date" class="hc-input" wire:model="form.received_on" max="{{ now()->toDateString() }}"></x-hc.field>
                <x-hc.field :label="__('complaints.within_criteria')" for="within_criteria"><select id="within_criteria" class="hc-select" wire:model="form.within_criteria">@foreach(\App\Services\Complaints\ComplaintService::WITHIN as $w)<option value="{{ $w }}">{{ __('complaints.within.'.$w) }}</option>@endforeach</select></x-hc.field>
                <x-hc.field :label="__('complaints.outcome')" for="outcome"><input id="outcome" class="hc-input" dir="auto" maxlength="255" wire:model="form.outcome"></x-hc.field>
            </div>
            <label class="hc-check"><input type="checkbox" wire:model="form.is_priority"><span>{{ __('complaints.priority') }}</span></label>
            <x-hc.field :label="__('complaints.description')" for="description" :required="true"><textarea id="description" class="hc-textarea" rows="5" maxlength="5000" dir="auto" wire:model="form.description"></textarea></x-hc.field>
            <div class="complaint-actions"><x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('complaints.save') }}</x-hc.button><x-hc.button icon="x" variant="secondary" wire:click="cancel">{{ __('complaints.cancel') }}</x-hc.button></div>
        </form>
        @else
        <div class="complaint-badges">
            <x-hc.badge :tone="['new' => 'warn', 'under_review' => 'info', 'closed' => 'ok'][$c->status]">{{ __('complaints.statuses.'.$c->status) }}</x-hc.badge>
            <x-hc.badge>{{ __('complaints.within_criteria') }}: {{ __('complaints.within.'.$c->within_criteria) }}</x-hc.badge>
            @if($c->is_priority)<x-hc.badge tone="danger">{{ __('complaints.priority') }}</x-hc.badge>@endif
        </div>
        <p class="complaint-text" dir="auto">{{ $c->description }}</p>
        <dl class="file-details">
            <div><dt>{{ __('complaints.received_on') }}</dt><dd>{{ $c->received_on ?: '—' }}</dd></div>
            <div><dt>{{ __('complaints.assignee') }}</dt><dd>{{ $c->assignee_name ?: __('complaints.unassigned') }}</dd></div>
            <div><dt>{{ __('complaints.follow_up_on') }}</dt><dd>{{ $c->follow_up_on ?: '—' }}@if($late) <x-hc.badge tone="danger">{{ __('complaints.follow_up_late') }}</x-hc.badge>@endif</dd></div>
            <div><dt>{{ __('complaints.outcome') }}</dt><dd dir="auto">{{ $c->outcome ?: '—' }}</dd></div>
            <div><dt>{{ __('complaints.resolved_at') }}</dt><dd>{{ $c->resolved_at ?: '—' }}</dd></div>
        </dl>
        @endif
    </x-hc.card>

    @if($canManage && ! $editing)
    @if($c->status !== 'closed')
    <x-hc.card :title="__('complaints.follow')"><div class="complaint-form">
        <div class="complaint-grid">
            <form wire:submit="assign" class="complaint-line">
                <x-hc.field :label="__('complaints.assignee')" for="assignTo" :error="$errors->first('assigned_to')"><select id="assignTo" class="hc-select" wire:model="assignTo"><option value="">{{ __('complaints.unassigned') }}</option>@foreach($assignees as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></x-hc.field>
                <x-hc.button type="submit" icon="user" variant="secondary" wire:loading.attr="disabled">{{ __('complaints.assign') }}</x-hc.button>
            </form>
            <form wire:submit="saveFollowUp" class="complaint-line">
                <x-hc.field :label="__('complaints.follow_up_on')" for="followUpOn" :error="$errors->first('follow_up_on')"><input id="followUpOn" type="date" class="hc-input" wire:model="followUpOn" min="{{ $c->received_on }}"></x-hc.field>
                <x-hc.button type="submit" icon="calendar" variant="secondary" wire:loading.attr="disabled">{{ __('complaints.follow_up_set') }}</x-hc.button>
            </form>
        </div>
        <form wire:submit="addNote" class="complaint-form">
            <x-hc.field :label="__('complaints.add_note')" for="note"><textarea id="note" class="hc-textarea" rows="2" maxlength="2000" dir="auto" wire:model="note"></textarea></x-hc.field>
            <div class="complaint-actions"><x-hc.button type="submit" variant="secondary" icon="plus" wire:loading.attr="disabled">{{ __('complaints.add_note_button') }}</x-hc.button></div>
        </form>
    </div></x-hc.card>
    @endif
    @if($next !== [])
    <x-hc.card :title="__('complaints.decision')"><div class="complaint-form">
        <x-hc.field :label="__('complaints.status_note')" for="statusNote" :hint="__('complaints.status_note_hint')" :error="$errors->first('note') ?: $errors->first('within_criteria')"><textarea id="statusNote" class="hc-textarea" rows="2" maxlength="2000" dir="auto" wire:model="statusNote"></textarea></x-hc.field>
        <div class="complaint-actions">@foreach($next as $s)<x-hc.button :icon="$s === 'closed' ? 'check' : null" :variant="$s === 'closed' ? 'primary' : 'secondary'" wire:click="changeStatus('{{ $s }}')" wire:loading.attr="disabled" wire:key="go-{{ $s }}">{{ __('complaints.go_'.$s.($c->status === 'closed' ? '_reopen' : '')) }}</x-hc.button>@endforeach</div>
    </div></x-hc.card>
    @endif
    @endif

    <x-hc.card :title="__('complaints.timeline')">
        <ol class="complaint-timeline">
            @forelse($updates as $u)
            <li wire:key="u-{{ $u->id }}">
                <p class="muted">{{ $u->occurred_at }} · {{ $u->account_name ?: __('complaints.unknown_actor') }}@if($u->status) · {{ __('complaints.statuses.'.$u->status) }}@endif</p>
                <p dir="auto">{{ $line($u) }}</p>
            </li>
            @empty<li class="muted">{{ __('complaints.no_updates') }}</li>
            @endforelse
        </ol>
    </x-hc.card>
    </div>
    <livewire:attachments.panel />
</div>
