{{-- T15: payout scales. Desktop segmentsgroup: family size -> amount per family; larger families get the last step. --}}
@php($ar = app()->getLocale() === 'ar')
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('distributions.scales_title') }}</h1><p>{{ __('distributions.scales_intro') }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <x-hc.button variant="secondary" icon="wallet" :href="route('distributions.index', ['locale' => app()->getLocale()])">{{ __('distributions.title') }}</x-hc.button>
            @if($canManage)<x-hc.button wire:click="create" icon="plus" wire:loading.attr="disabled">{{ __('distributions.add_scale') }}</x-hc.button>@endif
        </div>
    </header>
    @if(session('scales_status') && !$open)<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('scales_status') }}</x-hc.alert></div>@endif
    @error('record')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror

    <x-hc.card flush>
        @if($centers->count() > 1)
        <div class="hc-toolbar"><div class="hc-field"><label class="hc-label" for="scales-center">{{ __('distributions.center') }}</label>
            <select id="scales-center" class="hc-select" wire:model.live="centerId">
                @foreach($centers as $center)<option value="{{ $center->id }}">{{ $ar ? $center->name_ar : $center->name_en }}</option>@endforeach
            </select></div></div>
        @endif
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('distributions.scales_title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('distributions.scale_name') }}</th><th scope="col">{{ __('distributions.steps') }}</th>
                    <th scope="col">{{ __('distributions.top_amount') }}</th><th scope="col">{{ __('distributions.used_by') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('distributions.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr wire:key="scale-{{ $row->id }}">
                        <td data-label="{{ __('distributions.scale_name') }}"><strong dir="auto">{{ $row->name }}</strong> @if($row->is_default)<x-hc.badge tone="ok">{{ __('distributions.default') }}</x-hc.badge>@endif</td>
                        <td data-label="{{ __('distributions.steps') }}">{{ number_format($row->steps_count) }}</td>
                        <td data-label="{{ __('distributions.top_amount') }}" class="ltr">{{ $row->top_amount === null ? '—' : number_format((float) $row->top_amount, 2) }}</td>
                        <td data-label="{{ __('distributions.used_by') }}">{{ number_format($row->distributions) }}</td>
                        <td class="full"><x-hc.button variant="secondary" size="sm" :icon="$canManage ? 'pencil' : 'eye'" wire:click="edit({{ $row->id }})" wire:loading.attr="disabled">{{ __($canManage ? 'distributions.edit' : 'distributions.view') }}</x-hc.button></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-hc.empty :title="__('distributions.scales_empty')" icon="coins">{{ __('distributions.scales_empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-hc.card>

    @if($open)
    <x-hc.drawer id="scale-drawer" :title="$editing ? $editing->name : __('distributions.add_scale')">
        @error('record')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
        @if($editing && $editing->distributions)<div style="margin-block-end:16px"><x-hc.alert type="info">{{ __('distributions.scale_in_use', ['count' => $editing->distributions]) }}</x-hc.alert></div>@endif
        <form wire:submit="save" id="scale-form" style="display:grid;gap:16px">
            <x-hc.field :label="__('distributions.scale_name')" for="scale-name" :error="$errors->first('name')" required>
                <input id="scale-name" class="hc-input" dir="auto" wire:model="form.name" maxlength="60" required @disabled(!$canManage) aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
            </x-hc.field>
            <div>
                <label class="hc-check"><input type="checkbox" wire:model="form.is_default" @disabled(!$canManage)><span>{{ __('distributions.scale_default') }}</span></label>
                @error('is_default')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <section aria-labelledby="scale-steps-title">
                <h3 id="scale-steps-title" style="margin-block-end:4px">{{ __('distributions.steps') }}</h3>
                <p class="hc-hint" style="margin-block-end:12px">{{ __('distributions.steps_hint') }}</p>
                @error('steps')<div style="margin-block-end:12px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
                <div style="display:grid;gap:8px">
                @foreach($form['steps'] ?? [] as $i => $step)
                    <div wire:key="step-{{ $i }}" style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;align-items:end">
                        <x-hc.field :label="__('distributions.members')" :for="'steps.'.$i.'.members_count'" :error="$errors->first('steps.'.$i.'.members_count')">
                            <input class="hc-input ltr" inputmode="numeric" wire:model="form.steps.{{ $i }}.members_count" maxlength="5" @disabled(!$canManage)>
                        </x-hc.field>
                        <x-hc.field :label="__('distributions.amount')" :for="'steps.'.$i.'.amount'" :error="$errors->first('steps.'.$i.'.amount')">
                            <input class="hc-input ltr" inputmode="decimal" wire:model="form.steps.{{ $i }}.amount" maxlength="18" @disabled(!$canManage)>
                        </x-hc.field>
                        @if($canManage)<x-hc.button icon="trash" type="button" variant="danger" size="sm" wire:click="removeStep({{ $i }})">{{ __('distributions.remove') }}</x-hc.button>@endif
                    </div>
                @endforeach
                </div>
                @if($canManage)<div style="margin-block-start:12px"><x-hc.button type="button" variant="secondary" size="sm" icon="plus" wire:click="addStep">{{ __('distributions.add_step') }}</x-hc.button></div>@endif
            </section>
        </form>
        <x-slot:footer>
            <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;width:100%">
                <div style="display:flex;gap:8px">
                    @if($canManage)<x-hc.button icon="check" type="submit" form="scale-form" wire:loading.attr="disabled">{{ __('distributions.save') }}</x-hc.button>@endif
                    <x-hc.button variant="secondary" wire:click="close">{{ __($canManage ? 'distributions.cancel' : 'distributions.close') }}</x-hc.button>
                </div>
                @if($canManage && $editing && !$editing->distributions)
                    <x-hc.button variant="danger" wire:click="delete({{ $editing->id }})" wire:confirm="{{ __('distributions.confirm_delete_scale') }}" wire:loading.attr="disabled">{{ __('distributions.delete_scale') }}</x-hc.button>
                @endif
            </div>
        </x-slot:footer>
    </x-hc.drawer>
    @endif
</div>
