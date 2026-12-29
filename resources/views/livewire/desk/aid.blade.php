{{-- T26: every recorded receipt, newest first. Read only. --}}
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('desk.aid.title') }}</h1><p>{{ __('desk.aid.intro') }}</p></div>
        <div><x-hc.button variant="secondary" icon="check" :href="route('families.active', ['locale' => app()->getLocale()])">{{ __('desk.active.title') }}</x-hc.button></div></header>
    <x-payouts.receipts-tabs on="log"/>
    @php
    $cell = fn ($column, $row) => $column->key === 'code' && $row->family_id !== null && app(\App\Services\AccountAccess::class)->check(auth()->user(), (int) $row->center_id, 'families.view')
        ? new \Illuminate\Support\HtmlString('<a class="row-link ltr" href="'.e(route('families.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'family' => $row->family_id])).'">'.e($row->code).'</a>') : null;
    @endphp
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('desk.search')"/>
        <x-table.grid :table="$table" :rows="$rows" :pick="$canExport" :cell="$cell"/>
    </x-hc.card>
</div>
