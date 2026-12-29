{{-- R22: payout scales, ready-made baskets and items on one page. What is opened stands in a window in the middle (catalogue-window). --}}
@php($ar = app()->getLocale() === 'ar')
@php($categoryName = fn ($c, $a = 'name_ar', $e = 'name_en') => $ar ? $c->{$a} : ($c->{$e} ?: $c->{$a}))
@php($number = fn ($v) => \App\Services\Distributions\Contents\Entitlement::trim(number_format((float) $v, 2)))
<div class="setup-page">
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_admin') }}</p><h1>{{ __('catalogue.title') }}</h1><p>{{ __('catalogue.intro') }}</p></div>
        <x-hc.button variant="secondary" icon="wallet" :href="route('distributions.index', ['locale' => app()->getLocale()])">{{ __('distributions.title') }}</x-hc.button>
    </header>
    @if($centers->count() > 1)
    <div class="hc-field setup-center"><label class="hc-label" for="cat-center">{{ __('catalogue.center') }}</label>
        <select id="cat-center" class="hc-select" wire:model.live="centerId">
            @foreach($centers as $center)<option value="{{ $center->id }}">{{ $categoryName($center) }}</option>@endforeach
        </select></div>
    @endif

    <div class="setup-sections" @if(in_array($tab, ['kits', 'items'], true)) x-data x-init="$nextTick(() => document.getElementById(@js('setup-'.$tab))?.scrollIntoView())" @endif>
    <x-hc.card flush id="setup-scales" :title="__('distributions.scales_title')" :subtitle="__('catalogue.scales_intro')">
        @if($canManage)<x-slot:actions><x-hc.button size="sm" icon="plus" wire:click="createScale" wire:loading.attr="disabled">{{ __('distributions.add_scale') }}</x-hc.button></x-slot:actions> @endif
        @if(($notice['section'] ?? null) === 'scales')<div class="setup-notice"><x-hc.alert type="success">{{ $notice['text'] }}</x-hc.alert></div>@endif
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('distributions.scales_title') }}</caption>
                <thead><tr><th scope="col">{{ __('distributions.scale_name') }}</th><th scope="col">{{ __('distributions.steps') }}</th><th scope="col">{{ __('distributions.top_amount') }}</th><th scope="col">{{ __('distributions.used_by') }}</th><th scope="col" class="hc-row-do"><span class="sr-only">{{ __('distributions.actions') }}</span></th></tr></thead>
                <tbody>
                @forelse($scales as $row)
                    <tr wire:key="scale-{{ $row->id }}">
                        <td class="full" data-label="{{ __('distributions.scale_name') }}"><strong dir="auto">{{ $row->name }}</strong> @if($row->is_default)<x-hc.badge tone="ok">{{ __('distributions.default') }}</x-hc.badge>@endif</td>
                        <td class="full" data-label="{{ __('distributions.steps') }} ({{ $row->steps_count }})">
                            <ul class="setup-steps">
                                @foreach($row->steps->take(12) as $step)<li><span>{{ $step->members_count }}@if($loop->iteration === $row->steps->count()) {{ __('catalogue.or_more') }}@endif<span class="sr-only"> {{ __('distributions.members') }}</span></span><strong class="ltr">{{ $number($step->amount) }}</strong></li>@endforeach
                            </ul>
                            @if($row->steps->count() > 12)<div class="hc-hint">{{ __('catalogue.more_steps', ['count' => $row->steps->count() - 12]) }}</div>@endif
                        </td>
                        <td data-label="{{ __('distributions.top_amount') }}"><span class="ltr">{{ $row->top_amount === null ? '—' : $number($row->top_amount) }}</span></td>
                        <td data-label="{{ __('distributions.used_by') }}">{{ number_format($row->distributions) }}</td>
                        <td class="full hc-row-do"><x-hc.button variant="secondary" size="sm" :icon="$canManage ? 'pencil' : 'eye'" wire:click="editScale({{ $row->id }})" wire:loading.attr="disabled">{{ __($canManage ? 'distributions.edit' : 'distributions.view') }}<span class="sr-only">: {{ $row->name }}</span></x-hc.button></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="full"><x-hc.empty :title="__('distributions.scales_empty')" icon="coins">{{ __('distributions.scales_empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-hc.card>

    <x-hc.card flush id="setup-kits" :title="__('catalogue.tab_kits')" :subtitle="__('catalogue.kits_intro')">
        @if($canManage)<x-slot:actions><x-hc.button size="sm" icon="plus" wire:click="createKit" wire:loading.attr="disabled">{{ __('catalogue.add_kit') }}</x-hc.button></x-slot:actions> @endif
        @if(($notice['section'] ?? null) === 'kits')<div class="setup-notice"><x-hc.alert type="success">{{ $notice['text'] }}</x-hc.alert></div>@endif
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('catalogue.tab_kits') }}</caption>
                <thead><tr><th scope="col">{{ __('catalogue.name') }}</th><th scope="col">{{ __('catalogue.contents') }}</th><th scope="col">{{ __('catalogue.status') }}</th><th scope="col" class="hc-row-do"><span class="sr-only">{{ __('catalogue.actions') }}</span></th></tr></thead>
                <tbody>
                @forelse($kits as $kit)
                    <tr wire:key="kit-{{ $kit->id }}">
                        <td data-label="{{ __('catalogue.name') }}"><strong dir="auto">{{ $kit->name }}</strong>@if($kit->notes)<div class="hc-hint setup-note" dir="auto">{{ $kit->notes }}</div>@endif</td>
                        <td class="setup-contents" data-label="{{ __('catalogue.contents') }}">@foreach($kit->lines as $line)<div><bdi>{{ $line->name }}</bdi>: <span class="ltr">{{ $number($line->quantity) }}</span> <bdi>{{ $line->unit }}</bdi></div>@endforeach</td>
                        <td data-label="{{ __('catalogue.status') }}"><x-hc.badge :tone="$kit->is_active ? 'ok' : 'warn'">{{ __($kit->is_active ? 'catalogue.active' : 'catalogue.inactive') }}</x-hc.badge></td>
                        <td class="full hc-row-do">@if($canManage)<div class="setup-actions">
                            <x-hc.button variant="secondary" size="sm" icon="pencil" wire:click="editKit({{ $kit->id }})" wire:loading.attr="disabled">{{ __('catalogue.edit') }}<span class="sr-only">: {{ $kit->name }}</span></x-hc.button>
                            <x-hc.button variant="secondary" size="sm" icon="copy" wire:click="editKit({{ $kit->id }}, true)" wire:loading.attr="disabled">{{ __('catalogue.copy') }}<span class="sr-only">: {{ $kit->name }}</span></x-hc.button>
                        </div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="full"><x-hc.empty :title="__('catalogue.kits_empty')" icon="layers">{{ __('catalogue.kits_empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-hc.card>

    <x-hc.card flush id="setup-items" :title="__('catalogue.tab_items')" :subtitle="__('catalogue.items_intro')">
        @if($canManage)<x-slot:actions><x-hc.button size="sm" icon="plus" wire:click="createItem" wire:loading.attr="disabled">{{ __('catalogue.add_item') }}</x-hc.button></x-slot:actions> @endif
        @if(($notice['section'] ?? null) === 'items')<div class="setup-notice"><x-hc.alert type="success">{{ $notice['text'] }}</x-hc.alert></div>@endif
        <div class="hc-list-filters"><x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown" search="search" :placeholder="__('catalogue.items_search')"/></div>
        @php($ids = $canManage ? collect($rows->items())->map(fn ($row) => (string) $row->id)->all() : [])
        @if($ids !== [])
        <div class="hc-picked" x-data="hcPicked(@js($ids))" wire:key="picked-{{ md5(implode(',', $ids)) }}">
            <label class="hc-check"><input type="checkbox" :checked="all" x-on:change="page($event.target.checked)"><span>{{ __('catalogue.pick_items') }}</span></label>
            <div x-show="count" x-cloak role="status"><strong><span class="num" x-text="count"></span> {{ __('tables.picked') }}</strong></div>
            <div class="hc-picked-do" x-show="count" x-cloak role="group" aria-label="{{ __('tables.picked_actions') }}">
                <x-hc.button variant="secondary" size="sm" icon="pause" wire:click="switchPicked(false)" wire:loading.attr="disabled">{{ __('catalogue.stop') }}</x-hc.button>
                <x-hc.button variant="secondary" size="sm" icon="check" wire:click="switchPicked(true)" wire:loading.attr="disabled">{{ __('catalogue.start') }}</x-hc.button>
                <x-hc.button variant="secondary" size="sm" icon="x" x-on:click="none()">{{ __('tables.pick_none') }}</x-hc.button>
            </div>
        </div>
        @endif
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('catalogue.tab_items') }}</caption>
                <thead><tr>@if($ids !== [])<th scope="col" class="hc-pick"><span class="sr-only">{{ __('tables.pick') }}</span></th>@endif<th scope="col">{{ __('catalogue.name') }}</th><th scope="col">{{ __('catalogue.unit') }}</th><th scope="col">{{ __('catalogue.category') }}</th><th scope="col">{{ __('catalogue.status') }}</th><th scope="col" class="hc-row-do"><span class="sr-only">{{ __('catalogue.actions') }}</span></th></tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr wire:key="item-{{ $row->id }}">
                        @if($ids !== [])<td class="hc-pick full"><label><input type="checkbox" value="{{ $row->id }}" wire:model="picked"><span>{{ __('tables.pick') }}<span class="sr-only">: {{ $row->name }}</span></span></label></td>@endif
                        <td data-label="{{ __('catalogue.name') }}"><strong dir="auto">{{ $row->name }}</strong></td>
                        <td data-label="{{ __('catalogue.unit') }}"><bdi>{{ $row->unit }}</bdi></td>
                        <td data-label="{{ __('catalogue.category') }}">{{ $categoryName($row, 'category_ar', 'category_en') }}</td>
                        <td data-label="{{ __('catalogue.status') }}"><x-hc.badge :tone="$row->is_active ? 'ok' : 'warn'">{{ __($row->is_active ? 'catalogue.active' : 'catalogue.inactive') }}</x-hc.badge></td>
                        <td class="full hc-row-do">@if($canManage)<x-hc.button variant="secondary" size="sm" icon="pencil" wire:click="editItem({{ $row->id }})" wire:loading.attr="disabled">{{ __('catalogue.edit') }}<span class="sr-only">: {{ $row->name }}</span></x-hc.button>@endif</td>
                    </tr>
                @empty
                    @php($filtered = trim($search) !== '' || \App\Support\Filters\Multi::clean($category) !== [])
                    <tr><td colspan="6" class="full"><x-hc.empty :title="__($filtered ? 'tables.empty' : 'catalogue.items_empty')" icon="layers">{{ $filtered ? '' : __('catalogue.items_empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-hc.live-pager :rows="$rows"/>
    </x-hc.card>
    </div>

    @if($editing !== null)@include('livewire.distributions.catalogue-window')@endif
</div>
