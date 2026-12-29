{{-- R15: complaints list with a counter per status, and a new complaint from a window. --}}
@php
    $ar = app()->getLocale() === 'ar';
    $current = $table->state->filters['status'] ?? '';
    $today = now()->toDateString();
@endphp
<div class="complaint-screen">
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('complaints.title') }}</h1><p>{{ __('complaints.intro') }}</p></div>
        <div class="complaint-actions">
            @if($canReport)<x-hc.button variant="secondary" icon="chart" :href="route('complaints.report', ['locale' => app()->getLocale()])">{{ __('complaints.report_title') }}</x-hc.button>@endif
            @if($manageCenters->isNotEmpty())<x-hc.button icon="plus" wire:click="openNew" wire:loading.attr="disabled">{{ __('complaints.new') }}</x-hc.button>@endif
        </div>
    </header>
    @if(session('complaints_status'))<div class="complaint-notice"><x-hc.alert type="success">{{ session('complaints_status') }}</x-hc.alert></div>@endif

    <nav class="complaint-states" aria-label="{{ __('complaints.status') }}">
        <button type="button" class="hc-chip" aria-pressed="{{ $current === '' ? 'true' : 'false' }}" wire:click="showStatus('')">{{ __('complaints.all') }}</button>
        @foreach($counts as $status => $n)
            <button type="button" class="hc-chip" aria-pressed="{{ $current === $status ? 'true' : 'false' }}" wire:click="showStatus('{{ $status }}')" wire:key="st-{{ $status }}">{{ __('complaints.statuses.'.$status) }} <span>{{ number_format($n) }}</span></button>
        @endforeach
    </nav>
    @php
    $cell = fn ($column, $row) => match (true) {
        $column->key === 'family' => new \Illuminate\Support\HtmlString('<a class="row-link ltr" href="'.e(route('complaints.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'complaint' => $row->id])).'">'.e($row->family).'</a>'),
        $column->key === 'follow_up' && $row->follow_up !== null && $row->follow_up < $today && ($row->state_now ?? '') !== 'closed' => new \Illuminate\Support\HtmlString(e($row->follow_up).' <span class="hc-badge hc-badge-danger">'.e(__('complaints.follow_up_late')).'</span>'),
        default => null,
    };
    @endphp
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('complaints.search')"/>
        <x-table.grid :table="$table" :rows="$rows" :pick="$canExport" :cell="$cell"/>
    </x-hc.card>
    @if($adding)
        <x-hc.drawer id="new-complaint" :title="__('complaints.new')">
            <form wire:submit="start" class="hc-form-stack">
                @if($manageCenters->count() > 1)<div class="hc-field"><label class="hc-label" for="cm-center">{{ __('complaints.center') }}</label><select id="cm-center" class="hc-select" wire:model="startCenter">@foreach($manageCenters as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select></div>@endif
                <x-hc.field :label="__('complaints.family_code')" for="startCode" :error="$errors->first('startCode')" :hint="__('complaints.new_hint')" required><input id="startCode" class="hc-input ltr" maxlength="12" autocomplete="off" autofocus required wire:model="startCode" aria-invalid="{{ $errors->has('startCode') ? 'true' : 'false' }}"></x-hc.field>
                <div class="complaint-actions"><x-hc.button icon="x" variant="secondary" wire:click="close">{{ __('complaints.cancel') }}</x-hc.button><x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('complaints.next') }}</x-hc.button></div>
            </form>
        </x-hc.drawer>
    @endif
</div>
