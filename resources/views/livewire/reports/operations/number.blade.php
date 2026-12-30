{{-- A number that opens the names behind it. --}}
@if($n > 0)<x-hc.button variant="secondary" size="sm" style="min-width:44px" wire:click="showNames('{{ $of }}')" :aria-label="($shown ?? number_format($n)).' — '.__('months.show_names', ['of' => $label])" :aria-pressed="$names === $of ? 'true' : 'false'"><span class="ltr">{{ $shown ?? number_format($n) }}</span></x-hc.button>@else 0 @endif
