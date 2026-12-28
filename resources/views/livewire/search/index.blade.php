{{-- T22: unified search. Tabs are the record kinds; each tab is that kind's list with its own filters, columns and export. --}}
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('search.title') }}</h1><p>{{ __('search.intro') }}</p></div></header>
    <nav aria-label="{{ __('search.scopes_label') }}" style="display:flex;flex-wrap:wrap;gap:8px;margin-block-end:12px">
        @foreach($allowed as $s)
            <button type="button" class="hc-chip" aria-pressed="{{ $s === $scope ? 'true' : 'false' }}" wire:click="openScope('{{ $s }}')" wire:key="scope-{{ $s }}">
                {{ __('search.scopes.'.$s) }} <span class="muted">({{ number_format($counts[$s]) }})</span>
            </button>
        @endforeach
    </nav>
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :can-export="$canExport" :export-error="$exportError" :placeholder="__('search.placeholder')"/>
        <x-table.grid :table="$table" :rows="$rows" :pick="$canExport" :cell="$cell"/>
    </x-hc.card>
</div>
