{{-- The window of the setup page: one payout scale, basket or item. Included by catalogue.blade.php while $editing is set. --}}
@php($write = $canManage)
@php($heading = match(true) {
    $editing === 'scale' => $scale ? $scale->name : __('distributions.add_scale'),
    $editing === 'item' => __($editingId ? 'catalogue.edit_item' : 'catalogue.add_item'),
    default => __($editingId ? 'catalogue.edit_kit' : 'catalogue.add_kit'),
})
<x-hc.drawer id="catalogue-window" :title="$heading">
    @error('record')<div class="setup-alert"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
    @if($scale && $scale->distributions)<div class="setup-alert"><x-hc.alert type="info">{{ __('catalogue.scale_used', ['count' => number_format($scale->distributions)]) }}</x-hc.alert></div>@endif
    <form wire:submit="save" id="catalogue-form" class="setup-form">
        <x-hc.field :label="__($editing === 'scale' ? 'distributions.scale_name' : 'catalogue.name')" for="cat-name" :error="$errors->first('name')" required>
            <input id="cat-name" class="hc-input" dir="auto" wire:model="form.name" maxlength="{{ ['scale' => 60, 'kit' => 100, 'item' => 150][$editing] }}" required @disabled(! $write) aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
        </x-hc.field>

        @if($editing === 'scale')
            <div>
                <label class="hc-check"><input type="checkbox" wire:model="form.is_default" @disabled(! $write)><span>{{ __('distributions.scale_default') }}</span></label>
                @error('is_default')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <fieldset class="setup-lines">
                <legend>{{ __('distributions.steps') }}</legend>
                <p class="hc-hint">{{ __('distributions.steps_hint') }}</p>
                @error('steps')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
                @foreach($form['steps'] ?? [] as $i => $step)
                    <div wire:key="step-{{ $i }}" @class(['setup-line setup-line-step', 'is-first' => $loop->first])>
                        <x-hc.field :label="__('distributions.members')" :for="'steps.'.$i.'.members_count'">
                            <input id="steps.{{ $i }}.members_count" class="hc-input ltr" inputmode="numeric" wire:model="form.steps.{{ $i }}.members_count" maxlength="5" @disabled(! $write)>
                        </x-hc.field>
                        <x-hc.field :label="__('distributions.amount')" :for="'steps.'.$i.'.amount'">
                            <input id="steps.{{ $i }}.amount" class="hc-input ltr" inputmode="decimal" wire:model="form.steps.{{ $i }}.amount" maxlength="18" @disabled(! $write)>
                        </x-hc.field>
                        @if($write)<x-hc.button icon="trash" variant="danger" size="sm" wire:click="removeStep({{ $i }})" :title="__('distributions.remove')"><span class="sr-only">{{ __('distributions.remove') }} {{ $step['members_count'] ?? '' }}</span></x-hc.button>@endif
                    </div>
                @endforeach
                @if($write)<div><x-hc.button variant="secondary" size="sm" icon="plus" wire:click="addStep">{{ __('distributions.add_step') }}</x-hc.button></div>@endif
            </fieldset>
        @elseif($editing === 'item')
            <x-hc.field :label="__('catalogue.unit')" for="cat-unit" :error="$errors->first('unit')" :hint="__('catalogue.unit_hint')" required>
                <input id="cat-unit" class="hc-input" dir="auto" wire:model="form.unit" maxlength="40" required @disabled(! $write)>
            </x-hc.field>
            <x-hc.field :label="__('catalogue.category')" for="cat-category" :error="$errors->first('category_id')" required>
                <select id="cat-category" class="hc-select" wire:model="form.category_id" required @disabled(! $write)>
                    <option value=""></option>
                    @foreach($categories as $c)<option value="{{ $c->id }}">{{ $categoryName($c) }}</option>@endforeach
                </select>
            </x-hc.field>
        @else
            <fieldset class="setup-lines">
                <legend>{{ __('catalogue.contents') }}</legend>
                @error('lines')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
                @foreach($form['lines'] ?? [] as $i => $line)
                    <div wire:key="line-{{ $i }}" @class(['setup-line setup-line-item', 'is-first' => $loop->first])>
                        <x-hc.field :label="__('catalogue.item')" :for="'lines.'.$i.'.catalog_item_id'">
                            <select id="lines.{{ $i }}.catalog_item_id" class="hc-select" wire:model="form.lines.{{ $i }}.catalog_item_id" @disabled(! $write)>
                                <option value="">{{ __('catalogue.choose_item') }}</option>
                                @foreach($choices as $c)<option value="{{ $c->id }}">{{ $c->name }} ({{ $c->unit }})</option>@endforeach
                            </select>
                        </x-hc.field>
                        <x-hc.field :label="__('catalogue.quantity')" :for="'lines.'.$i.'.quantity'">
                            <input id="lines.{{ $i }}.quantity" class="hc-input ltr" inputmode="decimal" wire:model="form.lines.{{ $i }}.quantity" maxlength="10" @disabled(! $write)>
                        </x-hc.field>
                        @if($write)<x-hc.button icon="trash" variant="danger" size="sm" wire:click="removeLine({{ $i }})" :title="__('catalogue.remove')"><span class="sr-only">{{ __('catalogue.remove') }}</span></x-hc.button>@endif
                    </div>
                @endforeach
                @if($write)<div><x-hc.button variant="secondary" size="sm" icon="plus" wire:click="addLine">{{ __('catalogue.add_line') }}</x-hc.button></div>@endif
            </fieldset>
            <x-hc.field :label="__('catalogue.notes')" for="cat-notes" :error="$errors->first('notes')">
                <textarea id="cat-notes" class="hc-input" rows="2" dir="auto" wire:model="form.notes" maxlength="5000" @disabled(! $write)></textarea>
            </x-hc.field>
        @endif
        @if($editing !== 'scale')<label class="hc-check"><input type="checkbox" wire:model="form.is_active" @disabled(! $write)><span>{{ __('catalogue.active') }}</span></label>@endif
    </form>
    <x-slot:footer>
        <div class="setup-foot">
            <div class="setup-actions">
                @if($write)<x-hc.button icon="check" type="submit" form="catalogue-form" wire:loading.attr="disabled">{{ __('catalogue.save') }}</x-hc.button>@endif
                <x-hc.button variant="secondary" wire:click="close">{{ __($write ? 'catalogue.cancel' : 'distributions.close') }}</x-hc.button>
            </div>
            @if($write && $editing === 'kit' && $editingId)<x-hc.button variant="danger" icon="trash" wire:click="deleteKit({{ $editingId }})" wire:confirm="{{ __('catalogue.confirm_delete') }}" wire:loading.attr="disabled">{{ __('catalogue.delete') }}</x-hc.button>@endif
            @if($write && $scale && ! $scale->distributions)<x-hc.button variant="danger" icon="trash" wire:click="deleteScale({{ $scale->id }})" wire:confirm="{{ __('distributions.confirm_delete_scale') }}" wire:loading.attr="disabled">{{ __('distributions.delete_scale') }}</x-hc.button>@endif
        </div>
    </x-slot:footer>
</x-hc.drawer>
