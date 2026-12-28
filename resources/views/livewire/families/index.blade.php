<div class="family-screen">
    @include('livewire.families.styles')
    <header class="hc-page-head"><div><h1>{{ __('family-ui.title') }}</h1><p>{{ __('family-ui.intro') }}</p></div><div class="family-actions">@if(app(\App\Services\AccountAccess::class)->centers(auth()->user(), 'distributions.view')->isNotEmpty())<x-hc.button variant="secondary" icon="wallet" :href="route('families.aid',['locale'=>app()->getLocale()])">{{ __('desk.aid.title') }}</x-hc.button>@endif <x-hc.button variant="secondary" icon="printer" :href="route('families.cards',['locale'=>app()->getLocale()])" target="_blank">{{ __('card.bulk') }}</x-hc.button> @if($canCreate)<x-hc.button :href="route('families.create',['locale'=>app()->getLocale()])" icon="plus">{{ __('family-ui.create') }}</x-hc.button>@endif</div></header>
    @php
    $cell = fn ($column,$row) => $column->key === 'code' ? new \Illuminate\Support\HtmlString('<a class="row-link ltr" href="'.e(route('families.show',['locale'=>app()->getLocale(),'center'=>$row->center_id,'family'=>$row->id])).'">'.e($row->code).'</a>') : null;
    $actions = fn ($row) => new \Illuminate\Support\HtmlString('<a class="hc-btn hc-btn-secondary hc-btn-sm" href="'.e(route('families.show',['locale'=>app()->getLocale(),'center'=>$row->center_id,'family'=>$row->id])).'">'.e(__('family-ui.open')).'</a>');
    @endphp
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('family-ui.search')"/>
        <x-table.grid :table="$table" :rows="$rows" :pick="$canExport" :cell="$cell" :actions="$actions"/>
    </x-hc.card>
</div>
