{{-- When the numbers on the screen were calculated, with a button to calculate them again. --}}
@props(['at'])
<p class="hc-stamp muted">{{ __('tables.calculated_at', ['time' => $at]) }} · <button type="button" wire:click="recalculate" wire:loading.attr="disabled">{{ __('tables.recalculate') }}</button></p>
