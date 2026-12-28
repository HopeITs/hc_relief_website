{{-- T23: complaints list with a tab and counter per status. --}}
@php
    $ar = app()->getLocale() === 'ar';
    $current = $table->state->filters['status'] ?? '';
@endphp
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('complaints.title') }}</h1><p>{{ __('complaints.intro') }}</p></div>
        @if($canReport)<div><x-hc.button variant="secondary" icon="chart" :href="route('complaints.report', ['locale' => app()->getLocale()])">{{ __('complaints.report_title') }}</x-hc.button></div>@endif
    </header>
    @if(session('complaints_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('complaints_status') }}</x-hc.alert></div>@endif

    @if($manageCenters->isNotEmpty())
    <x-hc.card style="margin-block-end:16px">
        <h2 style="margin-block-end:8px">{{ __('complaints.start') }}</h2>
        <form wire:submit="start" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($manageCenters->count() > 1)<div class="hc-field"><label class="hc-label" for="cm-center">{{ __('complaints.center') }}</label><select id="cm-center" class="hc-select" wire:model="startCenter">@foreach($manageCenters as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select></div>@endif
            <x-hc.field :label="__('complaints.family_code')" for="startCode"><input id="startCode" class="hc-input" dir="ltr" maxlength="10" wire:model="startCode"></x-hc.field>
            <x-hc.button type="submit" icon="plus">{{ __('complaints.new') }}</x-hc.button>
        </form>
    </x-hc.card>
    @endif

    <nav aria-label="{{ __('complaints.status') }}" style="display:flex;flex-wrap:wrap;gap:8px;margin-block-end:12px">
        <button type="button" class="hc-chip" aria-pressed="{{ $current === '' ? 'true' : 'false' }}" wire:click="showStatus('')">{{ __('complaints.all') }}</button>
        @foreach($counts as $status => $n)
            <button type="button" class="hc-chip" aria-pressed="{{ $current === $status ? 'true' : 'false' }}" wire:click="showStatus('{{ $status }}')" wire:key="st-{{ $status }}">{{ __('complaints.statuses.'.$status) }} <span>{{ number_format($n) }}</span></button>
        @endforeach
    </nav>
    @php
    $cell = fn ($column, $row) => $column->key === 'family'
        ? new \Illuminate\Support\HtmlString('<a class="row-link ltr" href="'.e(route('complaints.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'complaint' => $row->id])).'">'.e($row->family).'</a>') : null;
    @endphp
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('complaints.search')"/>
        <x-table.grid :table="$table" :rows="$rows" :pick="$canExport" :cell="$cell"/>
    </x-hc.card>
</div>
