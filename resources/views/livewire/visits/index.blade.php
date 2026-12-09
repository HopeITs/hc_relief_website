<div class="visit-screen">
    @include('livewire.visits.styles')
    <header class="hc-page-head"><div><h1>{{ __('visits.title') }}</h1><p>{{ __('visits.intro') }}</p></div></header>
    <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('visits.search')"/>
    @php
    $show = fn ($row) => route('visits.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'visit' => $row->id]);
    $cell = fn ($column, $row) => match ($column->key) {
        'family' => new \Illuminate\Support\HtmlString('<a class="row-link ltr" href="'.e(route('families.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'family' => $row->family_id])).'">'.e($row->family).'</a>'),
        'state' => new \Illuminate\Support\HtmlString(view('livewire.visits.state', ['state' => $row->state])->render()),
        default => null,
    };
    $actions = fn ($row) => new \Illuminate\Support\HtmlString('<a class="hc-btn hc-btn-secondary hc-btn-sm" href="'.e($show($row)).'">'.e(__('visits.open')).'</a>');
    @endphp
    <x-hc.card flush><x-table.grid :table="$table" :rows="$rows" :cell="$cell" :actions="$actions"/></x-hc.card>
</div>
