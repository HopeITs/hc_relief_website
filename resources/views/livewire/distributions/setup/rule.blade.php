{{-- Schema v9: how many a family gets. $path = "items.0" or "kits.1", $row its form data, $whole = baskets (whole numbers). --}}
@php($off = !$canManage || $locked)
<x-hc.field :label="__('distributions.fields.basis')" :for="$path.'.basis'" :error="$errors->first($path.'.basis')">
    <select class="hc-select" wire:model.live="form.{{ $path }}.basis" @disabled($off)>
        @foreach(\App\Services\Distributions\Contents\Entitlement::BASES as $b)<option value="{{ $b }}">{{ __('distributions.bases.'.$b) }}</option>@endforeach
    </select>
</x-hc.field>
@if(($row['basis'] ?? '') !== 'tiers')
    <x-hc.field :label="__($whole ? 'distributions.basket_count' : 'distributions.fields.quantity')" :for="$path.'.quantity'" :error="$errors->first($path.'.quantity')">
        <input class="hc-input ltr" inputmode="decimal" wire:model.blur="form.{{ $path }}.quantity" maxlength="10" @disabled($off)>
    </x-hc.field>
@else
    <div style="grid-column:1/-1;display:grid;gap:6px">
        @error($path.'.tiers')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
        @foreach($row['tiers'] ?? [] as $n => $tier)
            <div wire:key="tier-{{ $path }}-{{ $n }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
                <div class="hc-field" style="max-width:170px"><label class="hc-label" for="tier-from-{{ $path }}-{{ $n }}">{{ __('distributions.tier_from') }}</label>
                    <input id="tier-from-{{ $path }}-{{ $n }}" class="hc-input ltr" inputmode="numeric" wire:model.blur="form.{{ $path }}.tiers.{{ $n }}.from" maxlength="3" @disabled($off || $n === 0)></div>
                <div class="hc-field" style="max-width:170px"><label class="hc-label" for="tier-qty-{{ $path }}-{{ $n }}">{{ __($whole ? 'distributions.basket_count' : 'distributions.fields.quantity') }}</label>
                    <input id="tier-qty-{{ $path }}-{{ $n }}" class="hc-input ltr" inputmode="decimal" wire:model.blur="form.{{ $path }}.tiers.{{ $n }}.qty" maxlength="10" @disabled($off)></div>
                @if(!$off && $n > 0)<x-hc.button icon="trash" type="button" variant="danger" size="sm" wire:click="removeTier('{{ $path }}', {{ $n }})">{{ __('distributions.remove') }}</x-hc.button>@endif
            </div>
        @endforeach
        <p class="hc-hint">{{ __('distributions.tiers_hint') }}</p>
        @if(!$off)<div><x-hc.button type="button" variant="secondary" size="sm" icon="plus" wire:click="addTier('{{ $path }}')">{{ __('distributions.add_tier') }}</x-hc.button></div>@endif
    </div>
@endif
