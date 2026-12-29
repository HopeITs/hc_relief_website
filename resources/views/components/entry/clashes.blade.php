{{-- R13: someone else saved this record after the form was opened, and both changed the same fields. --}}
@props(['rows', 'by' => null])
@if($rows !== [])
<section class="entry-clash" role="alert" tabindex="-1" x-data x-init="$nextTick(() => { $el.scrollIntoView({ block: 'center' }); $el.focus({ preventScroll: true }); })">
    <h2><x-hc.icon name="warning" :size="20"/> {{ $by && $by['name'] !== '' ? __('entry.clash_by', ['name' => $by['name']]) : __('entry.clash') }}@if($by) <span class="ltr num">{{ $by['at'] }}</span>@endif</h2>
    <p>{{ __('entry.clash_hint') }}</p>
    <ul>
        @foreach($rows as $row)
        <li wire:key="clash-{{ $row['path'] }}">
            <strong dir="auto">{{ $row['label'] }}</strong>
            @if($row['row'])<p>{{ __('entry.clash_row') }}</p>
            <div class="entry-clash-actions"><x-hc.button size="sm" variant="secondary" icon="check" wire:click="keepMine('{{ $row['path'] }}')">{{ __('entry.clash_ok') }}</x-hc.button></div>
            @else
            <dl><div><dt>{{ __('entry.clash_theirs') }}</dt><dd dir="auto">{{ $row['theirs'] }}</dd></div><div><dt>{{ __('entry.clash_mine') }}</dt><dd dir="auto">{{ $row['mine'] }}</dd></div></dl>
            <div class="entry-clash-actions"><x-hc.button size="sm" variant="secondary" wire:click="useTheirs('{{ $row['path'] }}')" wire:loading.attr="disabled">{{ __('entry.use_theirs') }}</x-hc.button>
                <x-hc.button size="sm" variant="secondary" wire:click="keepMine('{{ $row['path'] }}')" wire:loading.attr="disabled">{{ __('entry.keep_mine') }}</x-hc.button></div>
            @endif
        </li>
        @endforeach
    </ul>
</section>
@endif
