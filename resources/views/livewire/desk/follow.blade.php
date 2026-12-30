<div class="hc-follow">
    @if($may)
    <button type="button" class="hc-btn hc-btn-secondary" wire:click="toggle" wire:loading.attr="disabled" aria-pressed="{{ $on ? 'true' : 'false' }}" title="{{ __($on ? 'desk.follow_off' : 'desk.follow_hint') }}"><x-hc.icon :name="$on ? 'check' : 'eye'" :size="18"/>{{ __($on ? 'desk.followed' : 'desk.follow') }}</button>
    @endif
</div>
