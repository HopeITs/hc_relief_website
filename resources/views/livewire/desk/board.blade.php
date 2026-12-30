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
                    @if($buckets['overdue'] > 0)<strong class="is-danger">{{ __('desk.sentence_overdue', ['n' => $buckets['overdue']]) }}</strong>{{ $buckets['today'] > 0 ? ' '.__('desk.sentence_today', ['n' => $buckets['today']]) : '.' }}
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

    @include('livewire.desk.start')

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

    <div class="hc-board-grid {{ $editing ? 'is-editing' : '' }}" x-data="{ from: null, over: null }"
        x-on:desk-kept.window="$nextTick(() => { const tools = [...$el.querySelectorAll('.hc-w-tools')].find(t => t.dataset.card === $event.detail.key); (tools?.querySelector('[data-step=\'' + $event.detail.step + '\']:not(:disabled)') ?? tools?.querySelector('button:not(:disabled)'))?.focus() })">
        @foreach($widgets as $i => $w)
            @php($meta = $w['meta'])
            @php($label = $meta['label'] ?? ($meta['kind'] === 'link' ? __('hc.nav_'.$meta['nav']) : __('desk.w.'.$w['key'])))
            <article class="hc-w hc-w-{{ $meta['size'] }} hc-w-{{ $meta['kind'] }}" wire:key="w-{{ $w['key'] }}{{ $editing ? '-edit' : '' }}" aria-label="{{ $label }}"
                @if($editing) draggable="true" x-on:dragstart="from = '{{ $w['key'] }}'; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', from)" x-on:dragend="from = over = null"
                x-on:dragover="if (from) { $event.preventDefault(); over = '{{ $w['key'] }}' }" x-on:drop.prevent="if (from && from !== '{{ $w['key'] }}') $wire.place(from, '{{ $w['key'] }}'); from = over = null"
                x-bind:class="{ 'is-dragged': from === '{{ $w['key'] }}', 'is-over': from && from !== over && over === '{{ $w['key'] }}' }" @endif>
                @if($editing)
                <div class="hc-w-tools" role="group" data-card="{{ $w['key'] }}" aria-label="{{ $label }}">
                    <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" data-step="-1" wire:click="move('{{ $w['key'] }}', -1)" @disabled($i === 0) aria-label="{{ __('desk.earlier') }}" title="{{ __('desk.earlier') }}">{{ $ar ? '→' : '←' }}</button>
                    <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" data-step="1" wire:click="move('{{ $w['key'] }}', 1)" @disabled($i === count($widgets) - 1) aria-label="{{ __('desk.later') }}" title="{{ __('desk.later') }}">{{ $ar ? '←' : '→' }}</button>
                    <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" data-step="0" wire:click="resize('{{ $w['key'] }}')" aria-label="{{ __('desk.size', ['size' => __('desk.size_'.$meta['size'])]) }}" title="{{ __('desk.size', ['size' => __('desk.size_'.$meta['size'])]) }}">{{ __('desk.size_'.$meta['size']) }}</button>
                    <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="remove('{{ $w['key'] }}')" aria-label="{{ __('desk.remove') }}" title="{{ __('desk.remove') }}"><x-hc.icon name="x" :size="16"/></button>
                </div>
                @endif
                <div class="hc-w-in" @if($editing) inert @endif>@include('livewire.desk.widgets.'.$meta['kind'], ['key' => $w['key'], 'meta' => $meta, 'data' => $w['data'], 'buckets' => $buckets])</div>
            </article>
        @endforeach
    </div>

    @if($picking)
    <x-hc.drawer id="desk-picker" :title="__('desk.add_widget')" close="closePicker">
        <div x-data="{ q: '' }" class="hc-picker">
            <input type="search" class="hc-input" x-model="q" wire:model.live.debounce.400ms="find" placeholder="{{ __('desk.find') }}" aria-label="{{ __('desk.find') }}">
            @if($canFollow)
            <section class="hc-picker-group" aria-live="polite">
                <h3>{{ __('desk.group_follow') }}</h3>
                @forelse($found as $type => $records)
                    @foreach($records as $key => $label)
                    <div class="hc-picker-item" wire:key="follow-{{ $key }}">
                        <span class="hc-picker-icon"><x-hc.icon :name="collect(\App\Services\Desk\DeskFollows::TYPES)->firstWhere(0, $type)[3]" :size="18"/></span>
                        <span class="hc-picker-text"><strong><bdi>{{ $label }}</bdi></strong><small>{{ __('desk.type_'.$type) }}</small></span>
                        <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" wire:click="add('{{ $key }}')" aria-label="{{ __('desk.follow_this') }}: {{ $label }}"><x-hc.icon name="eye" :size="16"/> {{ __('desk.follow_this') }}</button>
                    </div>
                    @endforeach
                @empty
                    <p class="hc-hint">{{ __(mb_strlen(trim($find)) < 2 ? 'desk.follow_how' : 'desk.follow_nothing') }}</p>
                @endforelse
            </section>
            @endif
            @forelse($catalogue as $group => $items)
                @php($words = array_map(fn ($key, $meta) => mb_strtolower($meta['kind'] === 'link' ? __('hc.nav_'.$meta['nav']).' '.__('desk.shortcut_note') : __('desk.w.'.$key).' '.__('desk.wd.'.$key)), array_keys($items), $items))
                <section class="hc-picker-group" x-show="q === '' || @js($words).some(w => w.includes(q.toLowerCase()))">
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
