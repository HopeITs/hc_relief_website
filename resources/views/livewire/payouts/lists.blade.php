{{-- T17: a partner's payout list of one distribution: draft -> approved (frozen) -> receipts -> receipt approved. Desktop signature list. --}}
@php($ar = app()->getLocale() === 'ar')
@php($partnerName = $ar ? $h->partner_ar : ($h->partner_en ?: $h->partner_ar))
@php($isCash = $h->kind === 'cash')
<div>
    <header class="hc-page-head">
        <div>
            <p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p>
            <h1 dir="auto">{{ $h->name }} — {{ $partnerName }}</h1>
            <p>
                <x-hc.badge :tone="$h->state === 'draft' ? 'warn' : 'ok'">{{ __('payouts.state_'.$h->state) }}</x-hc.badge>
                <x-hc.badge>{{ __($isCash ? 'payouts.kind_cash' : 'payouts.kind_in_kind') }}</x-hc.badge>
                <span class="muted ltr">{{ $h->program_code }}</span>
                @if($h->distributed_on)<span class="muted ltr">{{ substr($h->distributed_on, 0, 10) }}</span>@endif
            </p>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <x-hc.button variant="secondary" icon="wallet" :href="route('distributions.index', ['locale' => app()->getLocale()])">{{ __('payouts.back') }}</x-hc.button>
            <x-hc.button variant="secondary" icon="printer" :href="route('payouts.print', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $partnerId])" target="_blank" rel="noopener">{{ __('payouts.print') }}</x-hc.button>
            @if($overview['can_generate'])<x-hc.button wire:click="generate" icon="sync" wire:loading.attr="disabled">{{ __('payouts.generate') }}</x-hc.button>@endif
            @if($overview['can_approve'] && $h->rows > 0)<x-hc.button wire:click="approveList" wire:confirm="{{ __('payouts.confirm_approve') }}" icon="check" wire:loading.attr="disabled">{{ __('payouts.approve_list') }}</x-hc.button>@endif
            @if($h->can_approve_receipt)<x-hc.button wire:click="approveReceipt" wire:confirm="{{ __('payouts.confirm_approve_receipt') }}" icon="check" wire:loading.attr="disabled">{{ __('payouts.approve_receipt') }}</x-hc.button>@endif
        </div>
    </header>

    @if(session('payouts_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('payouts_status') }}</x-hc.alert></div>@endif
    @foreach(['locked', 'not_ready', 'rows', 'state', 'family_id'] as $key)
        @error($key)<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
    @endforeach

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-block-end:16px">
        <x-hc.stat :label="__('payouts.rows')" :value="number_format($h->rows)" />
        <x-hc.stat :label="__('payouts.received_count')" :value="number_format($h->received)" />
        @if($isCash)
        <x-hc.stat :label="__('payouts.total')" :value="number_format((float) $h->total, 2)" />
        <x-hc.stat :label="__('payouts.received_total')" :value="number_format((float) $h->received_total, 2)" />
        @endif
    </div>
    @if($h->slots->isNotEmpty())
    <p class="hc-hint">{{ __('payouts.slots') }}: @foreach($h->slots as $slot)<span class="ltr">{{ $slot->slot_date ? substr($slot->slot_date, 0, 10) : '' }}</span> {{ $slot->slot_time }}@if(!$loop->last) · @endif @endforeach</p>
    @endif

    <x-hc.card flush>
        <div class="hc-toolbar" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            <div class="hc-field"><label class="hc-label" for="payout-search">{{ __('payouts.search') }}</label>
                <input id="payout-search" class="hc-input ltr" wire:model.live.debounce.400ms="search" maxlength="20" autocomplete="off"></div>
            <div class="hc-field"><label class="hc-label" for="payout-status">{{ __('payouts.status') }}</label>
                <select id="payout-status" class="hc-select" wire:model.live="status">
                    <option value="">{{ __('payouts.all') }}</option><option value="received">{{ __('payouts.received') }}</option><option value="pending">{{ __('payouts.pending') }}</option>
                </select></div>
        </div>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('payouts.title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('payouts.family') }}</th><th scope="col">{{ __('payouts.receiver') }}</th><th scope="col">{{ __('payouts.members') }}</th>
                    <th scope="col">{{ __($isCash ? 'payouts.amount' : 'payouts.items') }}</th><th scope="col">{{ __('payouts.status') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('payouts.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr wire:key="pl-{{ $row->id }}">
                        <td data-label="{{ __('payouts.family') }}"><a class="ltr" href="{{ route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $row->family_id]) }}">{{ $row->code }}</a>@if($row->legacy_id) <x-hc.badge>{{ __('payouts.archive_dup') }}</x-hc.badge>@endif</td>
                        <td data-label="{{ __('payouts.receiver') }}" dir="auto">{{ $row->receiver ?: '—' }}</td>
                        <td data-label="{{ __('payouts.members') }}">{{ $row->members_count }}</td>
                        <td data-label="{{ __($isCash ? 'payouts.amount' : 'payouts.items') }}" @if($isCash) class="ltr" @endif>
                            @if($isCash){{ $row->amount === null ? '—' : number_format((float) $row->amount, 2) }}
                            @else @forelse($row->lines as $line)<div dir="auto">{{ $line['item_name'] }}: <span class="ltr">{{ rtrim(rtrim($line['total'], '0'), '.') }}</span> {{ $line['unit'] }}</div>@empty — @endforelse @endif
                        </td>
                        <td data-label="{{ __('payouts.status') }}">
                            @if($row->is_received)
                                <x-hc.badge tone="ok">{{ __('payouts.received') }}</x-hc.badge>
                                <div class="hc-hint"><span class="ltr">{{ $row->received_at ? substr($row->received_at, 0, 10) : '' }}</span> {{ $row->receipt_method ? __('payouts.method_'.$row->receipt_method) : '' }}@if($row->received_by_name) · {{ $row->received_by_name }}@endif</div>
                                @if($row->manual_reason)<div class="hc-hint" dir="auto">{{ $row->manual_reason }}</div>@endif
                            @else
                                <x-hc.badge tone="warn">{{ __('payouts.pending') }}</x-hc.badge>
                            @endif
                        </td>
                        <td class="full">
                            @if($h->can_receive && !$row->is_received)<x-hc.button variant="secondary" size="sm" icon="check" wire:click="openReceive({{ $row->family_id }})" wire:loading.attr="disabled">{{ __('payouts.receive') }}</x-hc.button>@endif
                            @if($overview['can_generate'] && !$row->legacy_id)<x-hc.button variant="danger" size="sm" wire:click="removeFamily({{ $row->family_id }})" wire:confirm="{{ __('payouts.confirm_remove') }}" wire:loading.attr="disabled">{{ __('payouts.remove') }}</x-hc.button>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-hc.empty :title="__('payouts.empty')" icon="wallet">{{ __('payouts.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())<div style="padding:16px">{{ $rows->links() }}</div>@endif
    </x-hc.card>

    @if($overview['can_late'])
    <x-hc.card style="margin-block-start:16px">
        <h2 style="margin-block-end:4px">{{ __('payouts.late_title') }}</h2>
        <p class="hc-hint" style="margin-block-end:12px">{{ __('payouts.late_hint') }}</p>
        @if($late === [])
            <p class="muted">{{ __('payouts.late_none') }}</p>
        @else
        <form wire:submit="addLate" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
            <x-hc.field :label="__('payouts.late_choose')" for="late-family" :error="$errors->first('family_id')" style="flex:1 1 220px">
                <select id="late-family" class="hc-select" wire:model="lateFamily" required>
                    <option value="">{{ __('payouts.late_choose') }}</option>
                    @foreach($late as $f)<option value="{{ $f['id'] }}">{{ $f['code'] }}</option>@endforeach
                </select>
            </x-hc.field>
            <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled">{{ __('payouts.late_add') }}</x-hc.button>
        </form>
        @endif
    </x-hc.card>
    @endif

    @if($receiving)
    <x-hc.drawer id="receive-drawer" :title="__('payouts.receive_title').' — '.$receiving->code">
        <p class="hc-hint" style="margin-block-end:12px">{{ __('payouts.receive_hint') }}</p>
        <form wire:submit="receive" style="display:grid;gap:16px">
            <x-hc.field :label="__('payouts.date')" for="receive-date" :error="$errors->first('date')" required>
                <input id="receive-date" type="date" class="hc-input ltr" wire:model="date" min="2000-01-01" max="{{ now()->toDateString() }}" required>
            </x-hc.field>
            <x-hc.field :label="__('payouts.reason_label')" for="receive-reason" :error="$errors->first('reason')" :hint="__('payouts.reason_hint')" required>
                <textarea id="receive-reason" class="hc-input" dir="auto" rows="3" wire:model="reason" maxlength="255" required aria-invalid="{{ $errors->has('reason') ? 'true' : 'false' }}"></textarea>
            </x-hc.field>
            @error('state')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
            @error('family_id')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
            <div style="display:flex;gap:8px">
                <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('payouts.save') }}</x-hc.button>
                <x-hc.button type="button" variant="secondary" wire:click="close">{{ __('payouts.cancel') }}</x-hc.button>
            </div>
        </form>
    </x-hc.drawer>
    @endif
</div>
