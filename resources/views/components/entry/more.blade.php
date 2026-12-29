{{-- R13: an optional part of the entry page, opened by the person or by an error inside it. --}}
@props(['part', 'open', 'label'])
<div class="entry-more">
    <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" wire:click="toggle('{{ $part }}')" wire:loading.attr="disabled" aria-expanded="{{ $open ? 'true' : 'false' }}"><x-hc.icon :name="$open ? 'x' : 'plus'" :size="16"/> {{ $open ? __('entry.hide', ['part' => $label]) : $label }}</button>
    @if($open)<div class="entry-more-body">{{ $slot }}</div>@endif
</div>
