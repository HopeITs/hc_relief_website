{{-- Table, or summary and chart (App\Livewire\Concerns\WithSummary). --}}
@props(['shape'])
<div class="hc-shape" role="group" aria-label="{{ __('tables.shape') }}">
    @foreach(['table' => 'table', 'summary' => 'chart'] as $key => $icon)
        <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" wire:click="showAs('{{ $key }}')" aria-pressed="{{ $shape === $key ? 'true' : 'false' }}"><x-hc.icon :name="$icon" :size="16"/>{{ __('tables.shape_'.$key) }}</button>
    @endforeach
</div>
