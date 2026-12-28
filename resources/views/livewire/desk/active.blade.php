{{-- T26: families funded now, by program, partner and month of activation, with first and last aid. --}}
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_families') }}</p><h1>{{ __('desk.active.title') }}</h1><p>{{ __('desk.active.intro') }}</p></div>
        @if(\Illuminate\Support\Facades\Route::has('families.aid') && app(\App\Services\AccountAccess::class)->centers(auth()->user(), 'distributions.view')->isNotEmpty())<div><x-hc.button variant="secondary" icon="wallet" :href="route('families.aid', ['locale' => app()->getLocale()])">{{ __('desk.aid.title') }}</x-hc.button></div>@endif</header>
    @php
    $cell = fn ($column, $row) => $column->key === 'code'
        ? new \Illuminate\Support\HtmlString('<a class="row-link ltr" href="'.e(route('families.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'family' => $row->family_id])).'">'.e($row->code).'</a>') : null;
    @endphp
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('desk.search')"/>
        <x-table.grid :table="$table" :rows="$rows" :pick="$canExport" :cell="$cell"/>
    </x-hc.card>
</div>
