{{-- Schema v8: the families of a distribution without partners — filters (criteria), codes, and the chosen families. --}}
<section class="distribution-editor" id="distribution-targets" aria-labelledby="dist-targets-title">
    <h2 id="dist-targets-title" style="margin-block-end:4px">{{ __('distributions.targets') }} ({{ number_format($targets->total()) }})</h2>
    <p class="hc-hint" style="margin-block-end:12px">{{ __('distributions.targets_hint') }}</p>
    @if(session('targets_status'))<div style="margin-block-end:12px"><x-hc.alert type="success">{{ session('targets_status') }}</x-hc.alert></div>@endif
    @foreach(['criteria', 'target'] as $key)
        @error($key)<div style="margin-block-end:12px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
    @endforeach

    @if($canManage && $editing->audience === 'criteria')
    <form wire:submit="previewTargets" style="display:grid;gap:12px;margin-block-end:16px">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
            <x-hc.field :label="__('distributions.criterion')" for="t-criterion">
                <select id="t-criterion" class="hc-select" wire:model.live="filters.criterion_id">
                    <option value="">{{ __('distributions.no_criterion') }}</option>
                    @foreach($criteria as $c)<option value="{{ $c->id }}">{{ $name($c) }}{{ $c->year ? ' ('.$c->year.')' : '' }}</option>@endforeach
                </select>
            </x-hc.field>
            <x-hc.field :label="__('distributions.members_from')" for="t-min">
                <input id="t-min" type="number" min="1" max="999" class="hc-input ltr" wire:model.live.debounce.500ms="filters.members_min">
            </x-hc.field>
            <x-hc.field :label="__('distributions.members_to')" for="t-max">
                <input id="t-max" type="number" min="1" max="999" class="hc-input ltr" wire:model.live.debounce.500ms="filters.members_max">
            </x-hc.field>
            <x-hc.field :label="__('distributions.funding')" for="t-funding">
                <select id="t-funding" class="hc-select" wire:model.live="filters.funding">
                    <option value="">{{ __('distributions.funding_any') }}</option>
                    @foreach(\App\Services\Distributions\Targets::FUNDING as $f)<option value="{{ $f }}">{{ __('distributions.funding_options.'.$f) }}</option>@endforeach
                </select>
            </x-hc.field>
            <x-hc.field :label="__('distributions.split')" for="t-split">
                <select id="t-split" class="hc-select" wire:model="filters.split">
                    @foreach(\App\Services\Distributions\Targets::SPLITS as $s)<option value="{{ $s }}">{{ __('distributions.splits.'.$s) }}</option>@endforeach
                </select>
            </x-hc.field>
        </div>
        @if($areas->isNotEmpty())
        <fieldset style="border:1px solid var(--line);border-radius:var(--radius-sm);padding:10px 12px">
            <legend class="hc-label">{{ __('distributions.areas') }}</legend>
            <div style="display:flex;flex-wrap:wrap;gap:6px 16px;max-height:160px;overflow:auto">
                @foreach($areas as $area)<label wire:key="area-{{ $area->id }}" style="display:flex;gap:6px;align-items:center"><input type="checkbox" wire:model.live="filters.areas" value="{{ $area->id }}"><span dir="auto">{{ $name($area) }}</span></label>@endforeach
            </div>
        </fieldset>
        @endif
        @if($others->isNotEmpty())
        <x-hc.field :label="__('distributions.exclude')" for="t-exclude" :hint="__('distributions.exclude_hint')">
            <select id="t-exclude" class="hc-select" multiple size="4" wire:model.live="filters.exclude" style="height:auto">
                @foreach($others as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach
            </select>
        </x-hc.field>
        @endif
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
            <x-hc.button type="submit" variant="secondary" icon="search" wire:loading.attr="disabled">{{ __('distributions.preview') }}</x-hc.button>
            @if($previewCount !== null)
                <span role="status">{{ __('distributions.preview_count', ['count' => number_format($previewCount)]) }}</span>
                <x-hc.button type="button" icon="check" wire:click="applyTargets" wire:loading.attr="disabled">{{ __('distributions.apply') }}</x-hc.button>
            @endif
        </div>
    </form>
    @endif

    @if($canManage)
    <form wire:submit="addCodes" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-block-end:16px">
        <x-hc.field :label="__('distributions.codes')" for="t-codes" :error="$errors->first('codes')" :hint="__('distributions.codes_hint')" style="flex:1 1 280px">
            <textarea id="t-codes" class="hc-input ltr" rows="2" wire:model="codes"></textarea>
        </x-hc.field>
        <x-hc.button type="submit" variant="secondary" icon="plus" wire:loading.attr="disabled">{{ __('distributions.add_codes') }}</x-hc.button>
    </form>
    @endif

    <div class="hc-field" style="max-width:260px;margin-block-end:8px">
        <label class="hc-label" for="t-search">{{ __('distributions.target_search') }}</label>
        <input id="t-search" type="search" class="hc-input ltr" wire:model.live.debounce.300ms="targetSearch" maxlength="20">
    </div>
    <div class="hc-table-wrap">
        <table class="hc-table stack">
            <caption class="sr-only">{{ __('distributions.targets') }}</caption>
            <thead><tr>
                <th scope="col">{{ __('distributions.target_code') }}</th><th scope="col">{{ __('distributions.receiver') }}</th><th scope="col">{{ __('distributions.members') }}</th>
                <th scope="col">{{ __('distributions.area') }}</th><th scope="col">{{ __('distributions.target_list') }}</th><th scope="col">{{ __('distributions.source') }}</th>
                <th scope="col"><span class="sr-only">{{ __('distributions.actions') }}</span></th>
            </tr></thead>
            <tbody>
            @forelse($targets as $t)
                <tr wire:key="target-{{ $t->family_id }}">
                    <td data-label="{{ __('distributions.target_code') }}" class="ltr">{{ $t->code }}</td>
                    <td data-label="{{ __('distributions.receiver') }}" dir="auto">{{ $t->receiver ?: '—' }}</td>
                    <td data-label="{{ __('distributions.members') }}">{{ $t->members }}</td>
                    <td data-label="{{ __('distributions.area') }}" dir="auto">{{ ($ar ? $t->area_ar : ($t->area_en ?: $t->area_ar)) ?: '—' }}</td>
                    <td data-label="{{ __('distributions.target_list') }}" dir="auto">{{ $t->list }}</td>
                    <td data-label="{{ __('distributions.source') }}">{{ __('distributions.sources.'.$t->source) }}</td>
                    <td class="full">@if($canManage)<x-hc.button variant="secondary" size="sm" icon="x" wire:click="removeTarget({{ $t->family_id }})" wire:confirm="{{ __('distributions.confirm_remove_target') }}">{{ __('distributions.remove') }}</x-hc.button>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-hc.empty :title="__('distributions.no_targets')" icon="users">{{ __('distributions.audience_hints.'.$editing->audience) }}</x-hc.empty></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($targets->hasPages())<div style="padding:12px 0">{{ $targets->links() }}</div>@endif
</section>
