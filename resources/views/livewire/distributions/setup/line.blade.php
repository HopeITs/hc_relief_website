{{-- Name, unit and category of one item. $path = "items.0" or "kits.1.lines.0". --}}
@php($off = !$canManage || $locked)
<x-hc.field :label="__('distributions.fields.item_name')" :for="$path.'.item_name'" :error="$errors->first($path.'.item_name')">
    <input id="{{ $path }}.item_name" class="hc-input" dir="auto" list="catalogue-items" wire:model.blur="form.{{ $path }}.item_name" maxlength="150" @disabled($off)>
</x-hc.field>
<x-hc.field :label="__('distributions.fields.unit')" :for="$path.'.unit'" :error="$errors->first($path.'.unit')">
    <input id="{{ $path }}.unit" class="hc-input" dir="auto" wire:model="form.{{ $path }}.unit" maxlength="40" @disabled($off)>
</x-hc.field>
<x-hc.field :label="__('catalogue.category')" :for="$path.'.category_id'" :error="$errors->first($path.'.category_id')">
    <select id="{{ $path }}.category_id" class="hc-select" wire:model="form.{{ $path }}.category_id" @disabled($off)>
        <option value="">{{ __('distributions.category_auto') }}</option>
        @foreach($categories as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : ($c->name_en ?: $c->name_ar) }}</option>@endforeach
    </select>
</x-hc.field>
