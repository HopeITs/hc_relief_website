{{-- The three files of a list, behind one button: of the whole list as it is searched and filtered, or (picked) of the ticked rows. --}}
@props(['id', 'picked' => false])
<div class="hc-table-picker hc-export-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.stop="open = false">
    <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" x-on:click="open = ! open" :aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $id }}">
        <x-hc.icon name="download" :size="16"/>{{ __($picked ? 'tables.export_of_picked' : 'tables.export') }}
    </button>
    <div id="{{ $id }}" class="hc-dropdown" x-show="open" x-cloak role="group" aria-label="{{ __($picked ? 'tables.export_of_picked' : 'tables.export_whole') }}">
        @foreach(['xlsx' => 'table', 'pdf' => 'printer', 'csv' => 'file'] as $format => $icon)
            <button type="button" x-on:click="open = false" wire:click="exportList('{{ $format }}'{{ $picked ? ', true' : '' }})" wire:loading.attr="disabled" wire:target="exportList"><x-hc.icon :name="$icon" :size="18"/>{{ __('tables.export_'.$format) }}</button>
        @endforeach
    </div>
</div>
