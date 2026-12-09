{{-- T19: partner balances per year: opening + incoming + adjustments - delivered - admin costs; figures per list, adjustments and the year closing. --}}
@php($ar = app()->getLocale() === 'ar')
@php($fmt = fn ($v) => number_format((float) $v, 2))
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('balances.title') }}</h1><p>{{ __('balances.intro') }}</p></div>
    </header>
    @if(session('balances_status') && !$detail)<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('balances_status') }}</x-hc.alert></div>@endif

    <x-hc.card flush>
        <div class="hc-toolbar" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($centers->count() > 1)
            <div class="hc-field"><label class="hc-label" for="bal-center">{{ __('balances.center') }}</label>
                <select id="bal-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select></div>
            @endif
            <div class="hc-field"><label class="hc-label" for="bal-year">{{ __('balances.year') }}</label>
                <select id="bal-year" class="hc-select" wire:model.live="year">@foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></div>
        </div>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('balances.title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('balances.partner') }}</th><th scope="col">{{ __('balances.opening') }}</th><th scope="col">{{ __('balances.incoming') }}</th><th scope="col">{{ __('balances.adjustments') }}</th>
                    <th scope="col">{{ __('balances.delivered') }}</th><th scope="col">{{ __('balances.admin') }}</th><th scope="col">{{ __('balances.closing') }}</th><th scope="col">{{ __('balances.status') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('balances.details') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($rows as $r)
                    <tr wire:key="bal-{{ $r->id }}">
                        <td data-label="{{ __('balances.partner') }}"><strong dir="auto">{{ $ar ? $r->name_ar : ($r->name_en ?: $r->name_ar) }}</strong></td>
                        <td data-label="{{ __('balances.opening') }}" class="ltr">{{ $fmt($r->opening) }}</td>
                        <td data-label="{{ __('balances.incoming') }}" class="ltr">{{ $fmt($r->incoming) }}</td>
                        <td data-label="{{ __('balances.adjustments') }}" class="ltr">{{ $fmt($r->adjustments_total) }}</td>
                        <td data-label="{{ __('balances.delivered') }}" class="ltr">{{ $fmt($r->delivered) }}</td>
                        <td data-label="{{ __('balances.admin') }}" class="ltr">{{ $fmt($r->admin) }}</td>
                        <td data-label="{{ __('balances.closing') }}" class="ltr"><strong>{{ $fmt($r->closing) }}</strong></td>
                        <td data-label="{{ __('balances.status') }}"><x-hc.badge :tone="$r->closed ? 'ok' : 'warn'">{{ __($r->closed ? 'balances.closed' : 'balances.open') }}</x-hc.badge></td>
                        <td class="full"><x-hc.button variant="secondary" size="sm" icon="eye" wire:click="select({{ $r->id }})" wire:loading.attr="disabled">{{ __('balances.details') }}</x-hc.button></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-hc.empty :title="__('balances.empty')" icon="coins">{{ __('balances.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-hc.card>

    @if($detail)
    <x-hc.drawer id="balance-drawer" :title="$partnerName.' — '.$year" close="closeDetails">
        @if(session('balances_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('balances_status') }}</x-hc.alert></div>@endif
        @foreach(['year', 'carry'] as $key)@error($key)<div style="margin-block-end:12px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror @endforeach
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-block-end:16px">
            <x-hc.stat :label="__('balances.opening')" :value="$fmt($detail['opening'])" /><x-hc.stat :label="__('balances.incoming')" :value="$fmt($detail['incoming'])" />
            <x-hc.stat :label="__('balances.adjustments')" :value="$fmt($detail['adjustments_total'])" /><x-hc.stat :label="__('balances.delivered')" :value="$fmt($detail['delivered'])" />
            <x-hc.stat :label="__('balances.admin')" :value="$fmt($detail['admin'])" /><x-hc.stat :label="__('balances.closing')" :value="$fmt($detail['closing'])" />
        </div>
        @if($detail['closed'])
            <x-hc.alert type="info">{{ __('balances.closed') }} — {{ __('balances.carried') }}: <span class="ltr">{{ $fmt($detail['closed']->carried_amount) }}</span> · {{ __('balances.kept') }}: <span class="ltr">{{ $fmt($detail['closed']->kept_amount) }}</span> · {{ __('balances.closed_on') }} <span class="ltr">{{ substr($detail['closed']->closed_at, 0, 10) }}</span></x-hc.alert>
        @endif

        <h3 style="margin-block:16px 8px">{{ __('balances.distribution') }}</h3>
        <ul style="list-style:none;padding:0;margin:0;display:grid;gap:10px">
            @forelse($detail['lines'] as $l)
            <li wire:key="line-{{ $l->id }}" style="padding:10px 12px;border:1px solid var(--line);border-radius:var(--radius-sm)">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px"><strong dir="auto">{{ $l->name }}</strong><span class="muted"><span class="ltr">{{ $l->program_code }}</span> <span class="ltr">{{ $l->distributed_on ? substr($l->distributed_on, 0, 10) : '' }}</span></span></div>
                <div class="hc-hint">{{ __('balances.delivered') }}: <span class="ltr">{{ $fmt($l->delivered) }}</span> · {{ __('balances.running') }}: <span class="ltr">{{ $fmt($l->running) }}</span>@if($l->kind === 'in_kind') · {{ __('balances.kind_in_kind') }}@endif</div>
                @if($canFigures && !$detail['closed'])
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-block-start:8px">
                    <x-hc.field :label="__('balances.received_amount')" :for="'recv'.$l->id" :error="$errors->first('received_amount')" style="flex:1 1 140px"><input id="recv{{ $l->id }}" class="hc-input ltr" inputmode="decimal" wire:model="figures.{{ $l->id }}.received_amount" maxlength="16"></x-hc.field>
                    <x-hc.field :label="__('balances.admin_cost')" :for="'cost'.$l->id" :error="$errors->first('admin_cost')" style="flex:1 1 140px"><input id="cost{{ $l->id }}" class="hc-input ltr" inputmode="decimal" wire:model="figures.{{ $l->id }}.admin_cost" maxlength="16"></x-hc.field>
                    <x-hc.button type="button" variant="secondary" size="sm" wire:click="saveFigures({{ $l->id }})" wire:loading.attr="disabled">{{ __('balances.save_figures') }}</x-hc.button>
                </div>
                @else
                <div class="hc-hint">{{ __('balances.received_amount') }}: <span class="ltr">{{ $fmt($l->received_amount) }}</span> · {{ __('balances.admin_cost') }}: <span class="ltr">{{ $fmt($l->admin_cost) }}</span></div>
                @endif
            </li>
            @empty<li class="muted">{{ __('balances.no_lines') }}</li>@endforelse
        </ul>

        <h3 style="margin-block:20px 4px">{{ __('balances.adjust_title') }}</h3>
        <ul style="list-style:none;padding:0;margin:8px 0;display:grid;gap:6px">
            @forelse($detail['adjustments'] as $a)<li wire:key="adj-{{ $a->id }}"><span class="ltr">{{ $fmt($a->amount) }}</span> — <span dir="auto">{{ $a->reason }}</span> <span class="muted">{{ $a->by }}</span></li>@empty<li class="muted">{{ __('balances.no_adjustments') }}</li>@endforelse
        </ul>
        @if($canClose && !$detail['closed'])
        <p class="hc-hint" style="margin-block-end:8px">{{ __('balances.adjust_hint') }}</p>
        <form wire:submit="addAdjustment" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
            <x-hc.field :label="__('balances.amount')" for="adj-amount" :error="$errors->first('amount')" style="flex:1 1 120px"><input id="adj-amount" class="hc-input ltr" inputmode="decimal" wire:model="adjust.amount" maxlength="16"></x-hc.field>
            <x-hc.field :label="__('balances.reason')" for="adj-reason" :error="$errors->first('reason')" style="flex:2 1 220px"><input id="adj-reason" class="hc-input" dir="auto" wire:model="adjust.reason" maxlength="255"></x-hc.field>
            <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled">{{ __('balances.add_adjustment') }}</x-hc.button>
        </form>

        <hr style="border:0;border-block-start:1px solid var(--line);margin-block:20px">
        <h3 style="margin-block-end:4px">{{ __('balances.close_title') }}</h3>
        <p class="hc-hint" style="margin-block-end:8px">{{ __('balances.close_hint') }}</p>
        <form wire:submit="closeYear" wire:confirm="{{ __('balances.confirm_close') }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
            <x-hc.field :label="__('balances.carry')" for="close-carry" :hint="__('balances.carry_hint')" :error="$errors->first('carry')" style="flex:1 1 160px"><input id="close-carry" class="hc-input ltr" inputmode="decimal" wire:model="close.carry" maxlength="16"></x-hc.field>
            <x-hc.field :label="__('balances.note')" for="close-note" style="flex:2 1 200px"><input id="close-note" class="hc-input" dir="auto" wire:model="close.note" maxlength="255"></x-hc.field>
            <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('balances.close_year') }}</x-hc.button>
        </form>
        @endif
    </x-hc.drawer>
    @endif
</div>
