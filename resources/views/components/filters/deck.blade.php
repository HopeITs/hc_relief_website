{{-- The filters of a report screen: the sentence box, one multi-choice list per field, what is applied, and any other inputs (slot). --}}
@props(['fields', 'done' => false, 'unknown' => [], 'example' => null, 'search' => null, 'placeholder' => null, 'max' => 100])
@php
    $shown = array_filter($fields, fn ($f) => ! ($f['single'] ?? false) && ! isset($f['bound']) && ! ($f['range'] ?? false) && ! ($f['hidden'] ?? false));
    $chips = [];
    foreach ($shown as $field) {
        foreach (\App\Support\Filters\Multi::clean($field['chosen'] ?? []) as $value) {
            isset($field['options'][$value]) && $chips[] = [$field, $value];
        }
    }
@endphp
<section class="hc-deck" aria-label="{{ __('tables.filters') }}">
    <x-filters.ask :done="$done" :unknown="$unknown" :example="$example" :search="$search" :placeholder="$placeholder" :max="$max"/>
    <div class="hc-deck-fields">
        @foreach($shown as $field)
            <x-filters.multi :label="$field['label']" :model="$field['model']" :options="$field['options']" :chosen="$field['chosen'] ?? []"/>
        @endforeach
        {{ $slot }}
    </div>
    @if($chips !== [])
        <div class="hc-applied-filters">
            @foreach($chips as [$field, $value])
                <button type="button" class="hc-chip" aria-pressed="true" wire:key="chip-{{ $field['model'] }}-{{ $value }}" wire:click="toggleChoice('{{ $field['model'] }}', @js((string) $value))" title="{{ __('tables.remove_filter') }}">
                    {{ $field['label'] }}: <span dir="auto">{{ $field['options'][$value] }}</span><x-hc.icon name="x" :size="14"/>
                </button>
            @endforeach
        </div>
    @endif
    <div class="hc-deck-busy" wire:loading.delay><span></span>{{ __('tables.calculating') }}</div>
</section>
