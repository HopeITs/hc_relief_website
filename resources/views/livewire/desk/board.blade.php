@php($ar = app()->getLocale() === 'ar')
@php($hour = (int) now()->format('G'))
@php($name = trim(explode(' ', (string) auth()->user()->name)[0]))
@php($canFamily = app(\App\Services\AccountAccess::class)->check(auth()->user(), $centerId, 'families.manage'))
<div class="hc-board" wire:poll.90s.visible>
    <section class="hc-board-hero" aria-labelledby="board-hello">
        <div>
            <p class="hc-eyebrow">{{ now()->locale(app()->getLocale())->translatedFormat('l j F') }}</p>
            <h1 id="board-hello">{{ __($hour < 12 ? 'desk.hello_morning' : 'desk.hello_evening', ['name' => $name]) }}</h1>
            <p class="hc-board-sentence">
                @if($partnerLists > 0)
                    {{ __('desk.sentence_partner', ['n' => $partnerLists]) }}
                @elseif($buckets['overdue'] + $buckets['today'] + $buckets['week'] === 0)
                    {{ __('desk.sentence_clear') }}
                @else
                    @if($buckets['overdue'] > 0)<strong class="is-danger">{{ __('desk.sentence_overdue', ['n' => $buckets['overdue']]) }}</strong>{{ $buckets['today'] > 0 ? __('desk.sentence_today', ['n' => $buckets['today']]) : '.' }}
                    @elseif($buckets['today'] > 0){{ __('desk.sentence_today_only', ['n' => $buckets['today']]) }}
                    @else{{ __('desk.sentence_week', ['n' => $buckets['week']]) }}@endif
                @endif
            </p>
        </div>
        <div class="hc-board-actions">
            @if($canFamily)<a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ route('families.create', ['locale' => app()->getLocale()]) }}"><x-hc.icon name="plus" :size="16"/> {{ __('desk.new_family') }}</a>@endif
            <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" x-data x-on:click="window.dispatchEvent(new KeyboardEvent('keydown', { code: 'KeyK', ctrlKey: true, bubbles: true }))"><x-hc.icon name="search" :size="16"/> {{ __('desk.search') }} <kbd class="ltr">Ctrl K</kbd></button>
            <button type="button" class="hc-btn {{ $editing ? 'hc-btn-primary' : 'hc-btn-ghost' }} hc-btn-sm" wire:click="toggleEdit" aria-pressed="{{ $editing ? 'true' : 'false' }}"><x-hc.icon name="settings" :size="16"/> {{ $editing ? __('desk.done') : __('desk.customize') }}</button>
        </div>
    </section>

    @if($editing)
    <div class="hc-board-editbar" role="region" aria-label="{{ __('desk.customize') }}">
        <p>{{ __('desk.edit_hint') }}</p>
        <div>
            <button type="button" class="hc-btn hc-btn-primary hc-btn-sm" wire:click="openPicker"><x-hc.icon name="plus" :size="16"/> {{ __('desk.add_widget') }}</button>
            @unless($isDefault)<button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="resetLayout" wire:confirm="{{ __('desk.reset_confirm') }}">{{ __('desk.reset') }}</button>@endunless
        </div>
    </div>
    @endif

    @if($widgets === [])
        <x-hc.empty :title="__('desk.empty_title')" icon="task"><button type="button" class="hc-btn hc-btn-primary" wire:click="openPicker">{{ __('desk.add_widget') }}</button></x-hc.empty>
    @endif

    <div class="hc-board-grid {{ $editing ? 'is-editing' : '' }}">
        @foreach($widgets as $i => $w)
            @php($meta = $w['meta'])
            <article class="hc-w hc-w-{{ $meta['size'] }} hc-w-{{ $meta['kind'] }}" wire:key="w-{{ $w['key'] }}" aria-label="{{ $meta['kind'] === 'link' ? __('hc.nav_'.$meta['nav']) : __('desk.w.'.$w['key']) }}">
                @if($editing)
                <div class="hc-w-tools">
                    <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="move('{{ $w['key'] }}', -1)" @disabled($i === 0) aria-label="{{ __('desk.earlier') }}">→</button>
                    <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="move('{{ $w['key'] }}', 1)" @disabled($i === count($widgets) - 1) aria-label="{{ __('desk.later') }}">←</button>
                    <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="remove('{{ $w['key'] }}')" aria-label="{{ __('desk.remove') }}"><x-hc.icon name="x" :size="16"/></button>
                </div>
                @endif
                @include('livewire.desk.widgets.'.$meta['kind'], ['key' => $w['key'], 'meta' => $meta, 'data' => $w['data'], 'buckets' => $buckets])
            </article>
        @endforeach
    </div>

    @if($picking)
    <x-hc.drawer id="desk-picker" :title="__('desk.add_widget')" close="closePicker">
        <div x-data="{ q: '' }" class="hc-picker">
            <input type="search" class="hc-input" x-model="q" placeholder="{{ __('desk.find') }}" aria-label="{{ __('desk.find') }}">
            @forelse($catalogue as $group => $items)
                <section class="hc-picker-group" x-data="{ n: {{ count($items) }} }">
                    <h3>{{ __('desk.group_'.$group) }}</h3>
                    @foreach($items as $key => $meta)
                        @php($label = $meta['kind'] === 'link' ? __('hc.nav_'.$meta['nav']) : __('desk.w.'.$key))
                        @php($note = $meta['kind'] === 'link' ? __('desk.shortcut_note') : __('desk.wd.'.$key))
                        <div class="hc-picker-item" x-show="q === '' || @js(mb_strtolower($label.' '.$note)).includes(q.toLowerCase())" wire:key="pick-{{ $key }}">
                            <span class="hc-picker-icon"><x-hc.icon :name="$meta['icon']" :size="18"/></span>
                            <span class="hc-picker-text"><strong>{{ $label }}</strong><small>{{ $note }}</small></span>
                            <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" wire:click="add('{{ $key }}')" aria-label="{{ __('desk.add') }}: {{ $label }}"><x-hc.icon name="plus" :size="16"/> {{ __('desk.add') }}</button>
                        </div>
                    @endforeach
                </section>
            @empty
                <p class="hc-hint">{{ __('desk.all_added') }}</p>
            @endforelse
        </div>
    </x-hc.drawer>
    @endif
</div>
