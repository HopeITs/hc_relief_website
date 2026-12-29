{{-- Partner balances: the services own all financial calculations and permissions. --}}
@php($ar = app()->getLocale() === 'ar')
@php($fmt = fn ($v) => number_format((float) $v, 2))
<div class="balances-screen">
    <header class="hc-page-head balance-heading">
        <div>
            @if($detail)
                <nav aria-label="{{ __('balances.breadcrumb') }}" class="dist-back"><x-hc.button variant="secondary" size="sm" wire:click="closeDetails">{{ __('balances.back') }}</x-hc.button></nav>
                <h1 dir="auto">{{ $partnerName }} <span class="balance-period"><bdi dir="ltr">{{ $year }}</bdi></span></h1>
            @else
                <h1>{{ __('balances.title') }}</h1><p>{{ __('balances.intro') }}</p>
            @endif
        </div>
        <div class="dist-actions balance-controls">
            @if($centers->count() > 1)
                <div class="hc-field"><label class="hc-label" for="bal-center">{{ __('balances.center') }}</label><select id="bal-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : ($c->name_en ?: $c->name_ar) }}</option>@endforeach</select></div>
            @endif
            <div class="hc-field"><label class="hc-label" for="bal-year">{{ __('balances.year') }}</label><select id="bal-year" class="hc-select" wire:model.live="year">@foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></div>
            @if($detail)<x-hc.badge :tone="$detail['closed'] ? 'ok' : 'warn'">{{ __($detail['closed'] ? 'balances.closed' : 'balances.open') }}</x-hc.badge>@endif
        </div>
    </header>
    <x-partners.tabs :center="$centerId" on="balance" :partner="$detail ? $partnerId : null"/>
    @if(session('balances_status'))<div class="balance-notice" role="status"><x-hc.alert type="success">{{ session('balances_status') }}</x-hc.alert></div>@endif

    @if(!$detail)
        <x-hc.card flush>
            <div class="hc-table-wrap balance-table-wrap"><table class="hc-table balance-overview">
                <caption class="sr-only">{{ __('balances.title') }} — {{ $year }}</caption>
                <thead><tr>@foreach(['partner', 'opening', 'incoming', 'adjustments', 'delivered', 'admin', 'closing', 'status'] as $key)<th scope="col">{{ __('balances.'.$key) }}</th>@endforeach<th scope="col"><span class="sr-only">{{ __('balances.details') }}</span></th></tr></thead>
                <tbody>
                    @forelse($rows as $r)
                        <tr wire:key="bal-{{ $r->id }}">
                            <th scope="row" data-label="{{ __('balances.partner') }}"><button type="button" class="row-link" wire:click="select({{ $r->id }})">{{ $ar ? $r->name_ar : ($r->name_en ?: $r->name_ar) }}</button></th>
                            @foreach(['opening' => 'opening', 'incoming' => 'incoming', 'adjustments' => 'adjustments_total', 'delivered' => 'delivered', 'admin' => 'admin', 'closing' => 'closing'] as $key => $property)
                                <td class="balance-number" data-label="{{ __('balances.'.$key) }}"><bdi dir="ltr">{{ $fmt($r->{$property}) }}</bdi></td>
                            @endforeach
                            <td data-label="{{ __('balances.status') }}"><x-hc.badge :tone="$r->closed ? 'ok' : 'warn'">{{ __($r->closed ? 'balances.closed' : 'balances.open') }}</x-hc.badge></td>
                            <td class="balance-row-action"><x-hc.button variant="secondary" size="sm" icon="eye" wire:click="select({{ $r->id }})" wire:loading.attr="disabled">{{ __('balances.statement') }}</x-hc.button></td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-hc.empty :title="__('balances.empty')" icon="coins">{{ __('balances.empty_hint') }}</x-hc.empty></td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </x-hc.card>
    @else
        <section class="balance-statement" aria-labelledby="balance-statement-title">
            <h2 id="balance-statement-title" class="sr-only">{{ __('balances.statement') }}</h2>
            <dl class="balance-ledger">
                @foreach(['opening' => 'opening', 'incoming' => 'incoming', 'adjustments' => 'adjustments_total', 'delivered' => 'delivered', 'admin' => 'admin', 'closing' => 'closing'] as $key => $property)
                    <div @class(['balance-ledger-line', 'balance-closing' => $key === 'closing'])><dt>{{ __('balances.'.$key) }}</dt><dd><bdi dir="ltr">{{ $fmt($detail[$property]) }}</bdi></dd></div>
                @endforeach
            </dl>
        </section>
        @if($detail['closed'])
            <div class="balance-notice"><x-hc.alert type="info">{{ __('balances.closed') }} — {{ __('balances.carried') }}: <bdi dir="ltr">{{ $fmt($detail['closed']->carried_amount) }}</bdi> · {{ __('balances.kept') }}: <bdi dir="ltr">{{ $fmt($detail['closed']->kept_amount) }}</bdi> · {{ __('balances.closed_on') }} <bdi dir="ltr">{{ substr($detail['closed']->closed_at, 0, 10) }}</bdi></x-hc.alert></div>
        @endif

        <div class="hc-tabs balance-tabs" role="tablist" aria-label="{{ __('balances.detail_tabs') }}" x-data x-on:keydown="
            const tabs = Array.from($el.querySelectorAll('[role=tab]'));
            const i = tabs.indexOf(document.activeElement);
            const rtl = document.documentElement.dir === 'rtl';
            let next;
            if ($event.key === 'Home') next = 0;
            if ($event.key === 'End') next = tabs.length - 1;
            if ($event.key === 'ArrowRight') next = (i + (rtl ? -1 : 1) + tabs.length) % tabs.length;
            if ($event.key === 'ArrowLeft') next = (i + (rtl ? 1 : -1) + tabs.length) % tabs.length;
            if (i !== -1 &amp;&amp; next !== undefined) { $event.preventDefault(); tabs[next].focus(); tabs[next].click(); }
        ">
            @foreach(['distributions' => 'distributions_tab', 'adjustments' => 'adjustments', 'closing' => 'close_title'] as $key => $label)
                @if($key !== 'closing' || $canClose)
                    <button type="button" id="balance-tab-{{ $key }}" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" aria-controls="balance-panel-{{ $key }}" tabindex="{{ $tab === $key ? '0' : '-1' }}" wire:click="selectTab('{{ $key }}')" wire:key="balance-tab-{{ $key }}">{{ __('balances.'.$label) }}</button>
                @endif
            @endforeach
        </div>
        <section class="balance-panel" id="balance-panel-distributions" role="tabpanel" aria-labelledby="balance-tab-distributions" tabindex="0" @if($tab !== 'distributions') hidden @endif>
            @if($tab === 'distributions')@error('year')<div class="balance-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror @endif
            <div class="hc-table-wrap balance-table-wrap"><table class="hc-table balance-lines">
                <caption>{{ __('balances.movements') }}</caption>
                <thead><tr><th scope="col">{{ __('balances.distribution') }} / {{ __('balances.date') }}</th><th scope="col">{{ __('balances.received_amount') }}</th><th scope="col">{{ __('balances.delivered') }}</th><th scope="col">{{ __('balances.admin_cost') }}</th><th scope="col">{{ __('balances.running') }}</th>@if($canFigures && !$detail['closed'])<th scope="col"><span class="sr-only">{{ __('balances.edit') }}</span></th>@endif</tr></thead>
                <tbody>
                    @forelse($detail['lines'] as $l)
                        <tr wire:key="line-{{ $l->id }}" @class(['balance-editing-row' => $editingId === (int) $l->id])>
                            <th scope="row" class="balance-line-name"><strong dir="auto">{{ $l->name }}</strong><span class="balance-line-meta"><bdi dir="ltr">{{ $l->distributed_on ? substr($l->distributed_on, 0, 7) : '—' }}</bdi> · <bdi dir="ltr">{{ $l->program_code }}</bdi>@if($l->kind === 'in_kind') · {{ __('balances.kind_in_kind') }}@endif</span></th>
                            @foreach(['received_amount', 'delivered', 'admin_cost', 'running'] as $key)<td class="balance-number" data-label="{{ __('balances.'.$key) }}"><bdi dir="ltr">{{ $fmt($l->{$key}) }}</bdi></td>@endforeach
                            @if($canFigures && !$detail['closed'])<td class="balance-row-action"><x-hc.button variant="secondary" size="sm" icon="edit" wire:click="startEdit({{ $l->id }})" aria-controls="balance-line-editor" :aria-label="__('balances.edit_line', ['name' => $l->name])" wire:loading.attr="disabled">{{ __('balances.edit') }}</x-hc.button></td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canFigures && !$detail['closed'] ? 6 : 5 }}"><x-hc.empty :title="__('balances.no_lines')" icon="coins"/></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @if($editing && $canFigures && !$detail['closed'])
                <form id="balance-line-editor" class="balance-editor" wire:submit="saveFigures({{ $editing->id }})" wire:key="balance-editor-{{ $editing->id }}" x-data x-init="$nextTick(() => { $el.scrollIntoView({ block: 'nearest' }); $el.querySelector('input').focus(); })">
                    <h3>{{ __('balances.edit_line', ['name' => $editing->name]) }}</h3>
                    <div class="balance-fields">
                        <x-hc.field :label="__('balances.received_amount')" for="balance-edit-received" :error="$errors->first('received_amount')"><input id="balance-edit-received" class="hc-input balance-input" dir="ltr" inputmode="decimal" wire:model="figures.{{ $editing->id }}.received_amount" maxlength="20" @if($errors->has('received_amount')) aria-invalid="true" aria-describedby="balance-edit-received-error" @endif></x-hc.field>
                        <x-hc.field :label="__('balances.admin_cost')" for="balance-edit-admin" :error="$errors->first('admin_cost')"><input id="balance-edit-admin" class="hc-input balance-input" dir="ltr" inputmode="decimal" wire:model="figures.{{ $editing->id }}.admin_cost" maxlength="20" @if($errors->has('admin_cost')) aria-invalid="true" aria-describedby="balance-edit-admin-error" @endif></x-hc.field>
                    </div>
                    <div class="balance-form-actions"><x-hc.button variant="secondary" wire:click="cancelEdit" wire:loading.attr="disabled">{{ __('balances.cancel') }}</x-hc.button><x-hc.button icon="check" type="submit" wire:loading.attr="disabled">{{ __('balances.save_figures') }}</x-hc.button></div>
                </form>
            @endif
        </section>

        <section class="balance-panel" id="balance-panel-adjustments" role="tabpanel" aria-labelledby="balance-tab-adjustments" tabindex="0" @if($tab !== 'adjustments') hidden @endif>
            <h2>{{ __('balances.manual_adjustments') }}</h2>
            @if($tab === 'adjustments')@error('year')<div class="balance-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror @endif
            <ul class="balance-adjustments">
                @forelse($detail['adjustments'] as $a)<li wire:key="adj-{{ $a->id }}"><bdi class="balance-adjustment-amount" dir="ltr">{{ $fmt($a->amount) }}</bdi><div><p dir="auto">{{ $a->reason }}</p><p class="balance-line-meta"><bdi dir="ltr">{{ substr($a->created_at, 0, 10) }}</bdi>@if($a->by) · {{ $a->by }}@endif</p></div></li>@empty<li class="muted">{{ __('balances.no_adjustments') }}</li>@endforelse
            </ul>
            @if($canClose && !$detail['closed'])
                <form class="balance-form" wire:submit="addAdjustment">
                    <p class="hc-hint">{{ __('balances.adjust_hint') }}</p>
                    <div class="balance-fields">
                        <x-hc.field :label="__('balances.amount')" for="adj-amount" :error="$errors->first('amount')"><input id="adj-amount" class="hc-input balance-input" dir="ltr" inputmode="decimal" wire:model="adjust.amount" maxlength="20" @if($errors->has('amount')) aria-invalid="true" aria-describedby="adj-amount-error" @endif></x-hc.field>
                        <x-hc.field :label="__('balances.reason')" for="adj-reason" :error="$errors->first('reason')"><input id="adj-reason" class="hc-input" dir="auto" wire:model="adjust.reason" maxlength="255" @if($errors->has('reason')) aria-invalid="true" aria-describedby="adj-reason-error" @endif></x-hc.field>
                    </div>
                    <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled">{{ __('balances.add_adjustment') }}</x-hc.button>
                </form>
            @endif
        </section>

        @if($canClose)
            <section class="balance-panel" id="balance-panel-closing" role="tabpanel" aria-labelledby="balance-tab-closing" tabindex="0" @if($tab !== 'closing') hidden @endif>
                <h2>{{ __('balances.close_title') }} <bdi dir="ltr">{{ $year }}</bdi></h2>
                @if($tab === 'closing')@error('year')<div class="balance-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror @endif
                @if($detail['closed'])
                    <p class="balance-copy">{{ __('balances.closed_read_only') }}</p>
                @else
                    <p class="balance-copy">{{ __('balances.close_hint') }}</p>
                    <form class="balance-form" wire:submit="closeYear" wire:confirm="{{ __('balances.confirm_close') }}">
                        <div class="balance-fields">
                            <x-hc.field :label="__('balances.carry')" for="close-carry" :hint="__('balances.carry_hint')" :error="$errors->first('carry')"><input id="close-carry" class="hc-input balance-input" dir="ltr" inputmode="decimal" wire:model="close.carry" maxlength="20" aria-describedby="close-carry-{{ $errors->has('carry') ? 'error' : 'hint' }}" @if($errors->has('carry')) aria-invalid="true" @endif></x-hc.field>
                            <x-hc.field :label="__('balances.note')" for="close-note"><input id="close-note" class="hc-input" dir="auto" wire:model="close.note" maxlength="255"></x-hc.field>
                        </div>
                        <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('balances.close_year') }}</x-hc.button>
                    </form>
                @endif
            </section>
        @endif
    @endif
</div>
