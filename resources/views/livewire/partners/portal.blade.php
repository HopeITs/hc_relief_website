{{-- The partner's own staff: their money of the year, then their lists in the order they need them. --}}
@php($ar = app()->getLocale() === 'ar')
@php($money = fn ($v) => number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2))
@php($several = $partners->count() > 1)
<div class="hc-portal">
    <header class="hc-page-head">
        <div><h1>{{ __('partner_portal.title') }}</h1><p>{{ $partners->isEmpty() ? __('partner_portal.no_partner') : $partners->pluck('name')->implode('، ') }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            @if($centers->count() > 1)<select class="hc-select" aria-label="{{ __('distributions.center') }}" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select>@endif
            @if($years->count() > 1)<select class="hc-select" aria-label="{{ __('distributions.year') }}" wire:model.live="year">@foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select>@endif
        </div>
    </header>
    @if(session('portal_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('portal_status') }}</x-hc.alert></div>@endif
    @error('state')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror

    @foreach($partners as $p)
    <section aria-label="{{ __('partner_portal.money', ['year' => $year]) }}" style="margin-block-end:20px">
        <h2 class="hc-portal-title">{{ __('partner_portal.money', ['year' => $year]) }}@if($several) — <span dir="auto">{{ $p->name }}</span>@endif</h2>
        <x-hc.figures class="hc-portal-money">
            <x-hc.stat :label="__('partner_portal.incoming')" :value="$money($p->money['incoming'])" :note="(float) $p->money['opening'] != 0 ? __('partner_portal.opening', ['amount' => $money($p->money['opening'])]) : null"/>
            <x-hc.stat :label="__('budgets.delivered')" :value="$money($p->money['delivered'])"/>
            <x-hc.stat :label="__('budgets.admin')" :value="$money($p->money['admin'])" :note="(float) $p->money['adjustments_total'] != 0 ? __('partner_portal.adjustments', ['amount' => $money($p->money['adjustments_total'])]) : null"/>
            <x-hc.stat :label="__('budgets.remaining')" :value="$money($p->money['closing'])"/>
        </x-hc.figures>
    </section>
    @endforeach

    @foreach(['deliver', 'submitted', 'waiting', 'closed'] as $stage)
    @php($group = $lists->where('stage', $stage))
    @continue($group->isEmpty())
    <section class="hc-portal-group" aria-labelledby="portal-{{ $stage }}">
        <h2 class="hc-portal-title" id="portal-{{ $stage }}">{{ __('partner_portal.stages.'.$stage) }} <span class="muted">({{ $group->count() }})</span></h2>
        <ul class="hc-portal-lists">
            @foreach($group as $l)
            @php($pct = $l->families > 0 ? (int) floor($l->received / $l->families * 100) : 0)
            <li class="hc-card" wire:key="portal-list-{{ $l->id }}">
                <div class="hc-portal-head"><strong dir="auto">{{ $l->distribution }}</strong><span class="muted ltr">{{ $l->distributed_on ? substr($l->distributed_on, 0, 7) : '' }}</span></div>
                <p class="hc-hint">@if($several)<span dir="auto">{{ $l->partner }}</span> · @endif{{ __('distributions.kinds.'.$l->kind) }}@if($l->budget) · <span dir="auto">{{ $l->budget }}</span>@endif @if($l->next_slot) · {{ __('desk.next_slot') }} <span class="ltr">{{ substr($l->next_slot, 0, 10) }}</span>@endif</p>
                @if($stage !== 'waiting')
                <div class="hc-recv-track" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $l->families }}" aria-valuenow="{{ $l->received }}" aria-label="{{ __('desk.received_progress') }}"><span style="inline-size:{{ $pct }}%"></span></div>
                <p>{{ __('payouts.progress', ['received' => number_format($l->received), 'rows' => number_format($l->families)]) }}@if($l->kind === 'cash') · <span class="ltr">{{ $money($l->delivered) }} / {{ $money($l->total) }}</span>@endif</p>
                @else
                <p>{{ __('partner_portal.waiting', ['n' => number_format($l->families)]) }}</p>
                @endif
                <div class="hc-portal-actions">
                    <a class="hc-btn hc-btn-sm {{ $stage === 'deliver' ? 'hc-btn-primary' : 'hc-btn-secondary' }}" href="{{ route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $l->id]) }}" wire:navigate>{{ __($stage === 'deliver' ? 'partner_portal.deliver' : 'board.open') }}</a>
                    @if($stage === 'deliver' && $l->families > 0)<x-hc.button variant="secondary" size="sm" icon="share" wire:click="hand({{ $l->id }}, true)" wire:confirm="{{ __('payouts.confirm_submit', ['received' => number_format($l->received), 'rows' => number_format($l->families), 'pending' => number_format($l->families - $l->received)]) }}" wire:loading.attr="disabled">{{ __('payouts.submit') }}</x-hc.button>@endif
                    @if($stage === 'submitted')<x-hc.button variant="secondary" size="sm" icon="sync" wire:click="hand({{ $l->id }}, false)" wire:confirm="{{ __('payouts.confirm_return') }}" wire:loading.attr="disabled">{{ __('payouts.take_back') }}</x-hc.button>@endif
                </div>
            </li>
            @endforeach
        </ul>
    </section>
    @endforeach
    @if($lists->isEmpty())<x-hc.card><x-hc.empty :title="__('partner_portal.empty')" icon="clipboard">{{ __('partner_portal.empty_hint') }}</x-hc.empty></x-hc.card>@endif

    @if($budgets->isNotEmpty())
    <section aria-labelledby="portal-budgets">
        <h2 class="hc-portal-title" id="portal-budgets">{{ __('partner_portal.shares') }}</h2>
        <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table stack">
            <caption class="sr-only">{{ __('partner_portal.shares') }}</caption>
            <thead><tr><th scope="col">{{ __('budgets.fields.name') }}</th><th scope="col">{{ __('board.lists') }}</th><th scope="col">{{ __('board.families') }}</th><th scope="col">{{ __('budgets.planned') }}</th><th scope="col">{{ __('budgets.delivered') }}</th></tr></thead>
            <tbody>@foreach($budgets as $b)<tr>
                <td data-label="{{ __('budgets.fields.name') }}"><span dir="auto">{{ $b->name ?? __('distributions.no_budget') }}</span>@if($b->kind)<div class="hc-hint">{{ __('distributions.kinds.'.$b->kind) }}</div>@endif</td>
                <td data-label="{{ __('board.lists') }}">{{ number_format($b->lists) }}</td>
                <td data-label="{{ __('board.families') }}"><span class="ltr">{{ number_format($b->received) }} / {{ number_format($b->families) }}</span></td>
                <td data-label="{{ __('budgets.planned') }}" class="ltr">{{ $b->kind === 'in_kind' ? '—' : $money($b->planned) }}</td>
                <td data-label="{{ __('budgets.delivered') }}" class="ltr">{{ $b->kind === 'in_kind' ? '—' : $money($b->delivered) }}</td>
            </tr>@endforeach</tbody>
        </table></div></x-hc.card>
    </section>
    @endif
</div>
