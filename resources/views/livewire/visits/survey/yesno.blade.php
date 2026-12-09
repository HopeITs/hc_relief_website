@php($value = (string) data_get($this->form, $path))
@php($id = 'sv-'.str_replace('.', '-', $path))
@php($err = $errors->first('form.'.$path))
@php($changed = $compare !== null && (string) data_get($compare, $path, '') !== $value)
<fieldset @class(['visit-yesno', 'visit-wide' => $wide ?? false]) aria-describedby="{{ $err ? $id.'-err' : '' }}">
    <legend class="hc-label">{{ $label }}</legend>
    <div class="visit-states">
        @foreach(['1' => __('survey.yes'), '0' => __('survey.no'), '' => __('survey.unanswered')] as $v => $text)
        <label class="visit-state"><input type="radio" name="{{ $id }}" value="{{ $v }}" wire:model.live="form.{{ $path }}" @disabled(!$editable)> {{ $text }}</label>
        @endforeach
        @if($changed)<x-hc.badge tone="info">{{ __('survey.changed') }}</x-hc.badge>@endif
    </div>
    @if($err)<p class="hc-error" id="{{ $id }}-err" role="alert">{{ $err }}</p>@endif
</fieldset>
