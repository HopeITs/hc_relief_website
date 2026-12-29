<div class="visit-screen">
    <header class="hc-page-head"><div><h1>{{ __('visits.title') }}</h1><p>{{ __('visits.intro') }}</p></div>
        @if($canAdd)<x-hc.button icon="plus" wire:click="openNew" wire:loading.attr="disabled">{{ __('visits.create') }}</x-hc.button>@endif
    </header>
    @php
    $show = fn ($row) => route('visits.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'visit' => $row->id]);
    $cell = fn ($column, $row) => match ($column->key) {
        'family' => new \Illuminate\Support\HtmlString('<a class="row-link ltr" href="'.e(route('families.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'family' => $row->family_id])).'">'.e($row->family).'</a>'),
        'state' => new \Illuminate\Support\HtmlString(view('livewire.visits.state', ['state' => $row->state])->render()),
        default => null,
    };
    $actions = fn ($row) => new \Illuminate\Support\HtmlString('<a class="hc-btn hc-btn-secondary hc-btn-sm" href="'.e($show($row)).'">'.e(__('visits.open')).'</a>');
    @endphp
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('visits.search')"/>
        <x-table.grid :table="$table" :rows="$rows" :pick="$canExport" :cell="$cell" :actions="$actions"/>
    </x-hc.card>
    @if($adding)
        <x-hc.drawer id="new-visit" :title="__('visits.create')">
            <form wire:submit="startVisit" class="hc-form-stack">
                <x-hc.field :label="__('visits.fields.family')" for="new-visit-family" :error="$errors->first('newFamily')" :hint="__('visits.new_hint')" required>
                    <input id="new-visit-family" class="hc-input ltr" wire:model="newFamily" maxlength="12" autocomplete="off" autofocus required aria-invalid="{{ $errors->has('newFamily') ? 'true' : 'false' }}">
                </x-hc.field>
                <div class="visit-footer"><x-hc.button icon="x" variant="secondary" wire:click="close">{{ __('visits.cancel') }}</x-hc.button><x-hc.button icon="clipboard" variant="secondary" wire:click="startEntry" wire:loading.attr="disabled">{{ __('entry.record_visit') }}</x-hc.button><x-hc.button icon="calendar" type="submit" wire:loading.attr="disabled">{{ __('entry.schedule_visit') }}</x-hc.button></div>
            </form>
        </x-hc.drawer>
    @endif
</div>
