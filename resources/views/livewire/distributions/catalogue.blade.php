{{-- Schema v9: the item catalogue and ready-made baskets. --}}
@php($ar = app()->getLocale() === 'ar')
@php($categoryName = fn ($c, $a = 'name_ar', $e = 'name_en') => $ar ? $c->{$a} : ($c->{$e} ?: $c->{$a}))
<div class="distribution-screen">
    @include('livewire.distributions.setup.styles')
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('catalogue.title') }}</h1><p>{{ __('catalogue.intro') }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <x-hc.button variant="secondary" icon="wallet" :href="route('distributions.index', ['locale' => app()->getLocale()])">{{ __('distributions.title') }}</x-hc.button>
            @if($canManage)<x-hc.button wire:click="{{ $tab === 'kits' ? 'createKit' : 'createItem' }}" icon="plus" wire:loading.attr="disabled">{{ __($tab === 'kits' ? 'catalogue.add_kit' : 'catalogue.add_item') }}</x-hc.button>@endif
        </div>
    </header>
    @if(session('catalogue_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('catalogue_status') }}</x-hc.alert></div>@endif

    <div role="group" aria-label="{{ __('catalogue.title') }}" style="display:flex;gap:8px;margin-block-end:16px">
        @foreach(['items' => 'catalogue.tab_items', 'kits' => 'catalogue.tab_kits'] as $key => $label)
            <button type="button" class="hc-btn {{ $tab === $key ? 'hc-btn-primary' : 'hc-btn-secondary' }}" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')">{{ __($label) }}</button>
        @endforeach
    </div>

    <x-hc.card flush>
        <div class="hc-toolbar" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($centers->count() > 1)
            <div class="hc-field"><label class="hc-label" for="cat-center">{{ __('catalogue.center') }}</label>
                <select id="cat-center" class="hc-select" wire:model.live="centerId">
                    @foreach($centers as $center)<option value="{{ $center->id }}">{{ $categoryName($center) }}</option>@endforeach
                </select></div>
            @endif
            @if($rows !== null)
            <div class="hc-field"><label class="hc-label" for="cat-search">{{ __('catalogue.search') }}</label><input id="cat-search" class="hc-input" dir="auto" wire:model.live.debounce.300ms="search"></div>
            <div class="hc-field"><label class="hc-label" for="cat-filter">{{ __('catalogue.category') }}</label>
                <select id="cat-filter" class="hc-select" wire:model.live="category">
                    <option value="">{{ __('catalogue.all') }}</option>
                    @foreach($categories as $c)<option value="{{ $c->id }}">{{ $categoryName($c) }}</option>@endforeach
                </select></div>
            @endif
        </div>
        <div class="hc-table-wrap">
        @if($rows !== null)
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('catalogue.tab_items') }}</caption>
                <thead><tr><th scope="col">{{ __('catalogue.name') }}</th><th scope="col">{{ __('catalogue.unit') }}</th><th scope="col">{{ __('catalogue.category') }}</th><th scope="col">{{ __('catalogue.status') }}</th><th scope="col"><span class="sr-only">{{ __('catalogue.actions') }}</span></th></tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr wire:key="item-{{ $row->id }}">
                        <td data-label="{{ __('catalogue.name') }}" dir="auto"><strong>{{ $row->name }}</strong></td>
                        <td data-label="{{ __('catalogue.unit') }}" dir="auto">{{ $row->unit }}</td>
                        <td data-label="{{ __('catalogue.category') }}">{{ $categoryName($row, 'category_ar', 'category_en') }}</td>
                        <td data-label="{{ __('catalogue.status') }}"><x-hc.badge :tone="$row->is_active ? 'ok' : 'warn'">{{ __($row->is_active ? 'catalogue.active' : 'catalogue.inactive') }}</x-hc.badge></td>
                        <td class="full">@if($canManage)<x-hc.button variant="secondary" size="sm" icon="pencil" wire:click="editItem({{ $row->id }})" wire:loading.attr="disabled">{{ __('catalogue.edit') }}</x-hc.button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-hc.empty :title="__('catalogue.items_empty')" icon="layers">{{ __('catalogue.items_empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        @else
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('catalogue.tab_kits') }}</caption>
                <thead><tr><th scope="col">{{ __('catalogue.name') }}</th><th scope="col">{{ __('catalogue.contents') }}</th><th scope="col">{{ __('catalogue.status') }}</th><th scope="col"><span class="sr-only">{{ __('catalogue.actions') }}</span></th></tr></thead>
                <tbody>
                @forelse($kits as $kit)
                    <tr wire:key="kit-{{ $kit->id }}">
                        <td data-label="{{ __('catalogue.name') }}" dir="auto"><strong>{{ $kit->name }}</strong>@if($kit->notes)<div class="hc-hint">{{ $kit->notes }}</div>@endif</td>
                        <td data-label="{{ __('catalogue.contents') }}">@foreach($kit->lines as $line)<div dir="auto">{{ $line->name }}: <span class="ltr">{{ \App\Services\Distributions\Contents\Entitlement::trim($line->quantity) }}</span> {{ $line->unit }}</div>@endforeach</td>
                        <td data-label="{{ __('catalogue.status') }}"><x-hc.badge :tone="$kit->is_active ? 'ok' : 'warn'">{{ __($kit->is_active ? 'catalogue.active' : 'catalogue.inactive') }}</x-hc.badge></td>
                        <td class="full">@if($canManage)<div style="display:flex;flex-wrap:wrap;gap:8px">
                            <x-hc.button variant="secondary" size="sm" icon="pencil" wire:click="editKit({{ $kit->id }})" wire:loading.attr="disabled">{{ __('catalogue.edit') }}</x-hc.button>
                            <x-hc.button variant="secondary" size="sm" icon="plus" wire:click="editKit({{ $kit->id }}, true)" wire:loading.attr="disabled">{{ __('catalogue.copy') }}</x-hc.button>
                        </div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-hc.empty :title="__('catalogue.kits_empty')" icon="layers">{{ __('catalogue.kits_empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        @endif
        </div>
        @if($rows !== null && $rows->hasPages())<div class="distribution-pages">{{ $rows->links() }}</div>@endif
    </x-hc.card>

    @if($editing !== null)
    <x-hc.drawer id="catalogue-drawer" :title="__($editing === 'item' ? ($editingId ? 'catalogue.edit_item' : 'catalogue.add_item') : ($editingId ? 'catalogue.edit_kit' : 'catalogue.add_kit'))">
        <form wire:submit="save" id="catalogue-form" style="display:grid;gap:16px">
            <x-hc.field :label="__('catalogue.name')" for="cat-name" :error="$errors->first('name')" required>
                <input id="cat-name" class="hc-input" dir="auto" wire:model="form.name" maxlength="{{ $editing === 'item' ? 150 : 100 }}" required>
            </x-hc.field>
            @if($editing === 'item')
                <x-hc.field :label="__('catalogue.unit')" for="cat-unit" :error="$errors->first('unit')" :hint="__('catalogue.unit_hint')" required>
                    <input id="cat-unit" class="hc-input" dir="auto" wire:model="form.unit" maxlength="40" required>
                </x-hc.field>
                <x-hc.field :label="__('catalogue.category')" for="cat-category" :error="$errors->first('category_id')" required>
                    <select id="cat-category" class="hc-select" wire:model="form.category_id" required>
                        <option value=""></option>
                        @foreach($categories as $c)<option value="{{ $c->id }}">{{ $categoryName($c) }}</option>@endforeach
                    </select>
                </x-hc.field>
            @else
                <x-hc.field :label="__('catalogue.notes')" for="cat-notes" :error="$errors->first('notes')">
                    <textarea id="cat-notes" class="hc-input" rows="2" dir="auto" wire:model="form.notes" maxlength="5000"></textarea>
                </x-hc.field>
                <div style="display:grid;gap:8px">
                    @error('lines')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
                    @foreach($form['lines'] ?? [] as $i => $line)
                        <div wire:key="line-{{ $i }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;align-items:end;padding-block-end:8px;border-block-end:1px dashed var(--line)">
                            <x-hc.field :label="__('catalogue.item')" :for="'lines.'.$i.'.catalog_item_id'" :error="$errors->first('lines.'.$i.'.catalog_item_id')">
                                <select class="hc-select" wire:model="form.lines.{{ $i }}.catalog_item_id">
                                    <option value="">{{ __('catalogue.choose_item') }}</option>
                                    @foreach($choices as $c)<option value="{{ $c->id }}">{{ $c->name }} ({{ $c->unit }})</option>@endforeach
                                </select>
                            </x-hc.field>
                            <x-hc.field :label="__('catalogue.quantity')" :for="'lines.'.$i.'.quantity'" :error="$errors->first('lines.'.$i.'.quantity')">
                                <input class="hc-input ltr" inputmode="decimal" wire:model="form.lines.{{ $i }}.quantity" maxlength="10">
                            </x-hc.field>
                            <div><x-hc.button icon="trash" type="button" variant="danger" size="sm" wire:click="removeLine({{ $i }})">{{ __('catalogue.remove') }}</x-hc.button></div>
                        </div>
                    @endforeach
                    <div><x-hc.button type="button" variant="secondary" size="sm" icon="plus" wire:click="addLine">{{ __('catalogue.add_line') }}</x-hc.button></div>
                </div>
            @endif
            <label class="hc-check"><input type="checkbox" wire:model="form.is_active"><span>{{ __('catalogue.active') }}</span></label>
        </form>
        <x-slot:footer>
            <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;width:100%">
                <div style="display:flex;gap:8px">
                    <x-hc.button icon="check" type="submit" form="catalogue-form" wire:loading.attr="disabled">{{ __('catalogue.save') }}</x-hc.button>
                    <x-hc.button variant="secondary" wire:click="close">{{ __('catalogue.cancel') }}</x-hc.button>
                </div>
                @if($editing === 'kit' && $editingId)<x-hc.button variant="danger" wire:click="deleteKit({{ $editingId }})" wire:confirm="{{ __('catalogue.confirm_delete') }}" wire:loading.attr="disabled">{{ __('catalogue.delete') }}</x-hc.button>@endif
            </div>
        </x-slot:footer>
    </x-hc.drawer>
    @endif
</div>
