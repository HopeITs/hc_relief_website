{{-- Schema v9: what an in-kind distribution hands out: baskets and single items, each with its rule, and a preview. --}}
@php($off = !$canManage || $locked)
<section aria-labelledby="dist-items-title">
    <h4 id="dist-items-title">{{ __('distributions.items') }}</h4>
    <p class="hc-hint dist-lead">{{ __('distributions.items_hint') }}</p>
    @error('items')<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
    <datalist id="catalogue-items">@foreach($catalogue->unique('name') as $c)<option value="{{ $c->name }}"></option>@endforeach</datalist>

    <div class="dist-contents">
    @foreach($form['kits'] ?? [] as $k => $kit)
        <fieldset wire:key="kit-{{ $k }}-{{ $kit['id'] ?? 'n' }}" class="dist-kit">
            <legend dir="auto">{{ $kit['name'] ?: __('distributions.basket') }}</legend>
            <div class="dist-item">
                <x-hc.field :label="__('distributions.basket_name')" :for="'kits.'.$k.'.name'" :error="$errors->first('kits.'.$k.'.name')">
                    <input id="kits.{{ $k }}.name" class="hc-input" dir="auto" wire:model.blur="form.kits.{{ $k }}.name" maxlength="100" @disabled($off)>
                </x-hc.field>
                @include('livewire.distributions.setup.rule', ['path' => 'kits.'.$k, 'row' => $kit, 'whole' => true])
            </div>
            <p class="hc-hint">{{ __('distributions.basket_lines_hint') }}</p>
            @foreach($kit['lines'] ?? [] as $l => $line)
                <div wire:key="kit-{{ $k }}-line-{{ $l }}-{{ $line['id'] ?? 'n' }}" class="dist-item dist-item-line">
                    @include('livewire.distributions.setup.line', ['path' => 'kits.'.$k.'.lines.'.$l])
                    <x-hc.field :label="__('distributions.in_basket')" :for="'kits.'.$k.'.lines.'.$l.'.quantity'" :error="$errors->first('kits.'.$k.'.lines.'.$l.'.quantity')">
                        <input id="kits.{{ $k }}.lines.{{ $l }}.quantity" class="hc-input ltr" inputmode="decimal" wire:model.blur="form.kits.{{ $k }}.lines.{{ $l }}.quantity" maxlength="10" @disabled($off)>
                    </x-hc.field>
                    @if(!$off)<div><x-hc.button icon="trash" type="button" variant="danger" size="sm" wire:click="removeLine({{ $k }}, {{ $l }})">{{ __('distributions.remove') }}</x-hc.button></div>@endif
                </div>
            @endforeach
            @if(!$off)
                <div class="dist-actions">
                    <x-hc.button type="button" variant="secondary" size="sm" icon="plus" wire:click="addLine({{ $k }})">{{ __('distributions.add_item') }}</x-hc.button>
                    <x-hc.button type="button" variant="danger" size="sm" icon="trash" wire:click="removeKit({{ $k }})">{{ __('distributions.remove_basket') }}</x-hc.button>
                </div>
            @endif
        </fieldset>
    @endforeach

    @foreach($form['items'] ?? [] as $i => $item)
        <div wire:key="item-{{ $i }}-{{ $item['id'] ?? 'n' }}" class="dist-item dist-item-box">
            @include('livewire.distributions.setup.line', ['path' => 'items.'.$i])
            @include('livewire.distributions.setup.rule', ['path' => 'items.'.$i, 'row' => $item, 'whole' => false])
            @if(!$off)<div><x-hc.button icon="trash" type="button" variant="danger" size="sm" wire:click="removeItem({{ $i }})">{{ __('distributions.remove') }}</x-hc.button></div>@endif
        </div>
    @endforeach
    </div>

    @if(!$off)
        <div class="dist-line">
            <div class="hc-field"><label class="hc-label" for="pick-kit">{{ __('distributions.ready_basket') }}</label>
                <select id="pick-kit" class="hc-select" wire:model="pickKit">
                    <option value="">{{ __('distributions.new_basket') }}</option>
                    @foreach($kitOptions as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
                </select></div>
            <x-hc.button type="button" variant="secondary" icon="plus" wire:click="addKit">{{ __('distributions.add_basket') }}</x-hc.button>
            <div class="hc-field"><label class="hc-label" for="pick-item">{{ __('distributions.from_catalogue') }}</label>
                <select id="pick-item" class="hc-select" wire:model="pickItem">
                    <option value="">{{ __('distributions.blank_item') }}</option>
                    @foreach($catalogue as $c)<option value="{{ $c->id }}">{{ $c->name }} ({{ $c->unit }})</option>@endforeach
                </select></div>
            <x-hc.button type="button" variant="secondary" icon="plus" wire:click="addItem">{{ __('distributions.add_item') }}</x-hc.button>
        </div>
    @endif

    <div class="dist-preview">
        <div class="hc-field"><label class="hc-label" for="preview-members">{{ __('distributions.preview_members') }}</label>
            <input id="preview-members" class="hc-input ltr" inputmode="numeric" wire:model.live.debounce.400ms="previewMembers" maxlength="3"></div>
        <div aria-live="polite">
            @if($previewLines === null || $previewLines === [])<p class="hc-hint">{{ __('distributions.preview_nothing') }}</p>
            @else @include('payouts.lines', ['lines' => $previewLines]) @endif
        </div>
    </div>
</section>
