@php($value = data_get($this->form, $path))
@php($id = 'sv-'.str_replace('.', '-', $path))
@php($err = $errors->first('form.'.$path))
@php($changed = $compare !== null && (string) data_get($compare, $path, '') !== (string) $value)
<x-hc.field :label="$label" :for="$id" :error="$err" class="{{ ($wide ?? false) ? 'visit-wide' : '' }}">
    <select id="{{ $id }}" class="hc-select" wire:model.live="form.{{ $path }}" @disabled(!$editable) aria-invalid="{{ $err ? 'true' : 'false' }}">
        <option value="">{{ __('survey.choose') }}</option>
        @foreach($options as $key => $text)<option value="{{ $key }}">{{ $text }}</option>@endforeach
    </select>
    @if($changed)<x-hc.badge tone="info" style="margin-block-start:6px">{{ __('survey.changed') }}</x-hc.badge>@endif
</x-hc.field>
