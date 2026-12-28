<div class="visit-screen">
    @include('livewire.visits.styles')
    <header class="hc-page-head"><div><h1>{{ __('visits.title') }}</h1><p>{{ __('visits.intro') }}</p></div>
        @if($canAdd)<form wire:submit="startVisit" style="display:flex;gap:8px;align-items:flex-end"><div class="hc-field"><label class="hc-label" for="new-visit-family">{{ __('visits.new_for_family') }}</label><input id="new-visit-family" class="hc-input ltr" wire:model="newFamily" maxlength="12" autocomplete="off" aria-invalid="{{ $errors->has('newFamily') ? 'true' : 'false' }}">@error('newFamily')<p class="hc-error" role="alert">{{ $message }}</p>@enderror</div><x-hc.button type="submit" icon="plus">{{ __('visits.add') }}</x-hc.button></form>@endif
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
</div>
