@php($value = data_get($this->form, $path))
@php($id = 'sv-'.str_replace('.', '-', $path))
@php($err = $errors->first('form.'.$path))
@php($changed = $compare !== null && (string) data_get($compare, $path, '') !== (string) $value)
<x-hc.field :label="$label" :for="$id" :error="$err" class="{{ ($wide ?? false) ? 'visit-wide' : '' }}">
    @if(($type ?? 'text') === 'textarea')
    <textarea id="{{ $id }}" class="hc-textarea" rows="4" wire:model.live.blur="form.{{ $path }}" @disabled(!$editable) aria-invalid="{{ $err ? 'true' : 'false' }}"></textarea>
    @else
    <input id="{{ $id }}" class="hc-input{{ in_array($type ?? 'text', ['number', 'decimal'], true) ? ' ltr' : '' }}" wire:model.live.blur="form.{{ $path }}" @disabled(!$editable)
        @if(($type ?? 'text') === 'number') inputmode="numeric" @elseif(($type ?? '') === 'decimal') inputmode="decimal" @endif maxlength="{{ $max ?? 255 }}" aria-invalid="{{ $err ? 'true' : 'false' }}">
    @endif
    @if($changed)<x-hc.badge tone="info" style="margin-block-start:6px">{{ __('survey.changed') }}</x-hc.badge>@endif
</x-hc.field>
