{{-- One list field of the person form: active values plus the inactive one already chosen (marked). --}}
<x-hc.field :label="$label" :for="$id" :error="$error" :required="$required" :hint="$hint ?? null">
    <select id="{{ $id }}" class="hc-select" wire:model.live="{{ $model }}" @required($required) aria-invalid="{{ $error ? 'true' : 'false' }}">
        <option value="">—</option>
        @foreach($options as $o)<option value="{{ $o['id'] }}">{{ $o['label'] }}@unless($o['active']) ({{ __('lookups.inactive') }})@endunless</option>@endforeach
    </select>
</x-hc.field>
