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
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('complaints.title') }}</p><h1><span class="ltr">{{ $c->family_code }}</span> — {{ __('complaints.number', ['id' => $c->id]) }}</h1></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <x-hc.button icon="back" variant="secondary" :href="route('complaints.index', ['locale' => app()->getLocale()])">{{ __('complaints.back') }}</x-hc.button>
            <x-hc.button variant="secondary" :href="route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $c->family_id])">{{ __('complaints.family_file') }}</x-hc.button>
            <x-attachments.button owner="complaint" :id="$complaintId" :center="$centerId" :count="$attachmentCount" :name="$c->family_code" size="" />
        </div>
    </header>
    @if(session('complaints_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('complaints_status') }}</x-hc.alert></div>@endif

    <x-hc.card style="margin-block-end:16px">
        @if($editing)
        <form wire:submit="save">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                <x-hc.field :label="__('complaints.received_on')" for="received_on" :required="true"><input id="received_on" type="date" class="hc-input" wire:model="form.received_on" max="{{ now()->toDateString() }}"></x-hc.field>
                <x-hc.field :label="__('complaints.within_criteria')" for="within_criteria"><select id="within_criteria" class="hc-select" wire:model="form.within_criteria">@foreach(\App\Services\Complaints\ComplaintService::WITHIN as $w)<option value="{{ $w }}">{{ __('complaints.within.'.$w) }}</option>@endforeach</select></x-hc.field>
                <x-hc.field :label="__('complaints.outcome')" for="outcome"><input id="outcome" class="hc-input" dir="auto" maxlength="255" wire:model="form.outcome"></x-hc.field>
                <label style="display:flex;gap:8px;align-items:center;padding-block-start:24px"><input type="checkbox" wire:model="form.is_priority"> {{ __('complaints.priority') }}</label>
            </div>
            <x-hc.field :label="__('complaints.description')" for="description" :required="true" style="margin-block-start:12px"><textarea id="description" class="hc-textarea" rows="5" maxlength="5000" dir="auto" wire:model="form.description"></textarea></x-hc.field>
            <div style="display:flex;gap:8px;margin-block-start:12px"><x-hc.button type="submit" icon="check">{{ __('complaints.save') }}</x-hc.button><x-hc.button icon="x" variant="secondary" wire:click="cancel">{{ __('complaints.cancel') }}</x-hc.button></div>
        </form>
        @else
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-block-end:8px">
            <x-hc.badge :tone="['new' => 'warn', 'under_review' => 'info', 'closed' => 'ok'][$c->status]">{{ __('complaints.statuses.'.$c->status) }}</x-hc.badge>
            <x-hc.badge>{{ __('complaints.within_criteria') }}: {{ __('complaints.within.'.$c->within_criteria) }}</x-hc.badge>
            @if($c->is_priority)<x-hc.badge tone="danger">{{ __('complaints.priority') }}</x-hc.badge>@endif
            @if($canManage && $c->status !== 'closed')<x-hc.button variant="secondary" size="sm" icon="edit" wire:click="edit">{{ __('complaints.edit') }}</x-hc.button>@endif
        </div>
        <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:8px 16px">
            <div><dt class="muted">{{ __('complaints.received_on') }}</dt><dd>{{ $c->received_on ?: '—' }}</dd></div>
            <div><dt class="muted">{{ __('complaints.assignee') }}</dt><dd>{{ $c->assignee_name ?: __('complaints.unassigned') }}</dd></div>
            <div><dt class="muted">{{ __('complaints.outcome') }}</dt><dd dir="auto">{{ $c->outcome ?: '—' }}</dd></div>
            <div><dt class="muted">{{ __('complaints.resolved_at') }}</dt><dd>{{ $c->resolved_at ?: '—' }}</dd></div>
        </dl>
        <p style="margin-block-start:12px;white-space:pre-line" dir="auto">{{ $c->description }}</p>
        @endif
    </x-hc.card>

    @if($canManage && ! $editing)
    <x-hc.card style="margin-block-end:16px">
        <h2 style="margin-block-end:8px">{{ __('complaints.actions') }}</h2>
        @if($next !== [])
        <x-hc.field :label="__('complaints.status_note')" for="statusNote" :hint="__('complaints.status_note_hint')"><textarea id="statusNote" class="hc-textarea" rows="2" maxlength="2000" dir="auto" wire:model="statusNote"></textarea></x-hc.field>
        @error('note')<p class="hc-error" role="alert">{{ $message }}</p>@enderror @error('within_criteria')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-block:8px">@foreach($next as $s)<x-hc.button :variant="$s === 'closed' ? 'primary' : 'secondary'" wire:click="changeStatus('{{ $s }}')" wire:loading.attr="disabled" wire:key="go-{{ $s }}">{{ __('complaints.go_'.$s.($c->status === 'closed' ? '_reopen' : '')) }}</x-hc.button>@endforeach</div>
        @endif
        @if($c->status !== 'closed')
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-block-start:12px">
            <div class="hc-field"><label class="hc-label" for="assignTo">{{ __('complaints.assignee') }}</label><select id="assignTo" class="hc-select" wire:model="assignTo"><option value="">{{ __('complaints.unassigned') }}</option>@foreach($assignees as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            <x-hc.button icon="user" variant="secondary" wire:click="assign">{{ __('complaints.assign') }}</x-hc.button>
            @error('assigned_to')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <form wire:submit="addNote" style="margin-block-start:12px">
            <x-hc.field :label="__('complaints.add_note')" for="note"><textarea id="note" class="hc-textarea" rows="2" maxlength="2000" dir="auto" wire:model="note"></textarea></x-hc.field>
            <div style="margin-block-start:8px"><x-hc.button type="submit" variant="secondary" icon="plus">{{ __('complaints.add_note_button') }}</x-hc.button></div>
        </form>
        @endif
    </x-hc.card>
    @endif

    <x-hc.card>
        <h2 style="margin-block-end:8px">{{ __('complaints.timeline') }}</h2>
        <ol style="list-style:none;padding:0;margin:0;display:grid;gap:10px">
            @foreach($updates as $u)
            <li wire:key="u-{{ $u->id }}" style="padding-inline-start:12px;border-inline-start:3px solid var(--line-strong,#ccc)">
                <div class="muted">{{ $u->occurred_at }} · {{ $u->account_name ?: __('complaints.unknown_actor') }}@if($u->status) · {{ __('complaints.statuses.'.$u->status) }}@endif</div>
                <div dir="auto" style="white-space:pre-line">{{ $line($u) }}</div>
            </li>
            @endforeach
        </ol>
    </x-hc.card>
    <livewire:attachments.panel />
</div>
