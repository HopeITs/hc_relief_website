{{-- T17: a partner's payout list of one distribution: draft -> approved (frozen) -> receipts -> receipt approved. Desktop signature list. --}}
@php($ar = app()->getLocale() === 'ar')
@php($partnerName = $ar ? $h->partner_ar : ($h->partner_en ?: $h->partner_ar))
@php($isCash = $h->kind === 'cash')
@php($canBulk = $h->can_receive && $h->state !== 'draft')
@php($canPick = $canBulk || $overview['can_generate'])
{{-- On a phone a list that is being delivered opens in receiving mode; the button switches it off. --}}
<div class="pay-screen" x-data="{ rm: @js($canBulk) && (localStorage.getItem('hcRecv') ?? (matchMedia('(max-width: 767px)').matches ? '1' : '0')) === '1' }" :class="{ 'hc-recvmode': rm }">
    @vite('resources/js/signature-pad.js')
    <x-orphans-notice :center="$centerId" />
    <header class="hc-page-head">
        <div>
            <p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p>
            <h1 dir="auto">{{ $h->name }} — {{ $partnerName }}</h1>
            <p>
                <x-hc.badge :tone="$h->state === 'draft' ? 'warn' : 'ok'">{{ __('payouts.state_'.$h->state) }}</x-hc.badge>
                @if($h->state === 'approved' && $h->submitted_at)<x-hc.badge tone="info">{{ __('payouts.state_submitted') }}</x-hc.badge>@endif
                <x-hc.badge>{{ __($isCash ? 'payouts.kind_cash' : 'payouts.kind_in_kind') }}</x-hc.badge>
                @if($h->program_code)<span class="muted ltr">{{ $h->program_code }}</span>@endif
                @if($h->distributed_on)<span class="muted ltr">{{ substr($h->distributed_on, 0, 7) }}</span>@endif
                @if($overview['titled'])<x-hc.badge>{{ __('distributions.audiences.'.$h->audience) }}</x-hc.badge>@endif
                @if($h->budget_name)<span class="muted" dir="auto">{{ __('distributions.fields.budget_id') }}: {{ $h->budget_name }} — {{ $h->budget_funder }}</span>@endif
            </p>
        </div>
        <div class="dist-actions">
            @if($canBulk)<button type="button" class="hc-btn hc-btn-secondary" :aria-pressed="rm ? 'true' : 'false'" @click="rm = !rm; localStorage.setItem('hcRecv', rm ? '1' : '0')">{{ __('payouts.receive_mode') }}</button>@endif
            @php($canSeeAll = app(\App\Services\AccountAccess::class)->check(auth()->user(), $centerId, 'distributions.view'))
            <x-hc.button class="hc-norecv" variant="secondary" icon="wallet" :href="$canSeeAll ? route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $h->distribution_id, 'stage' => 'lists']) : route('partner.home', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __($canSeeAll ? 'payouts.back_all' : 'partner_portal.title') }}</x-hc.button>
            @if($h->rows > 0)<x-hc.button variant="secondary" icon="printer" :href="route('payouts.print', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $partnerId])" target="_blank" rel="noopener">{{ __('payouts.print') }}</x-hc.button>@endif
            @if($overview['can_generate'])<x-hc.button wire:click="generate" icon="sync" wire:loading.attr="disabled">{{ __('payouts.generate') }}</x-hc.button>@endif
            @if($overview['can_approve'] && ($h->rows > 0 || $overview['open_event']))<x-hc.button wire:click="approveList" wire:confirm="{{ $overview['open_event'] ? __('payouts.confirm_open_event') : __($isCash ? 'payouts.confirm_approve' : 'payouts.confirm_approve_kind', ['count' => number_format($h->rows), 'total' => number_format((float) $h->total, 2)]) }}" icon="check" wire:loading.attr="disabled">{{ __('payouts.approve_list') }}</x-hc.button>@endif
            @if($h->can_submit)<x-hc.button wire:click="submitList(true)" wire:confirm="{{ __('payouts.confirm_submit', ['received' => number_format($h->received), 'rows' => number_format($h->rows), 'pending' => number_format(max(0, $h->rows - $h->received))]) }}" icon="share" wire:loading.attr="disabled">{{ __('payouts.submit') }}</x-hc.button>@endif
            @if($h->can_return)<x-hc.button variant="secondary" wire:click="submitList(false)" wire:confirm="{{ __('payouts.confirm_return') }}" icon="sync" wire:loading.attr="disabled">{{ __($canSeeAll ? 'board.return' : 'payouts.take_back') }}</x-hc.button>@endif
            @if($h->can_approve_receipt)<x-hc.button wire:click="approveReceipt" wire:confirm="{{ __('payouts.confirm_approve_receipt', ['received' => number_format($h->received), 'rows' => number_format($h->rows), 'pending' => number_format(max(0, $h->rows - $h->received))]) }}" icon="check" wire:loading.attr="disabled">{{ __('payouts.approve_receipt') }}</x-hc.button>@endif
        </div>
    </header>

    @if($canSeeAll)<x-distributions.steps class="hc-norecv" :steps="app(\App\Services\Distributions\DistributionSteps::class)->for($centerId, (int) $h->distribution_id, app()->getLocale())"/>@endif
    @if($overview['state'] === 'draft' && $h->rows > 0 && ! $overview['can_approve'])<div class="dist-notice"><x-hc.alert type="info">{{ __('payouts.waiting_approval') }}</x-hc.alert></div>@endif
    @if($h->state === 'approved' && $h->submitted_at && ! $h->can_receive)<div class="dist-notice"><x-hc.alert type="info">{{ __('payouts.submitted_note') }}</x-hc.alert></div>@endif
    @if($overview['can_unapprove'])
    <x-hc.card class="pay-block hc-norecv" x-data="{ open: {{ $errors->has('undo_reason') ? 'true' : 'false' }} }">
        <div class="pay-between">
            <div><strong>{{ __('payouts.unapprove_title') }}</strong><p class="hc-hint">{{ __('payouts.unapprove_hint') }}</p></div>
            <x-hc.button type="button" variant="secondary" icon="sync" x-show="!open" @click="open = true">{{ __('board.unapprove') }}</x-hc.button>
        </div>
        <form x-show="open" x-cloak wire:submit="unapprove" class="pay-form">
            <x-hc.field :label="__('board.reason')" for="unapprove-reason" :error="$errors->first('undo_reason')" required>
                <textarea id="unapprove-reason" class="hc-input" dir="auto" rows="2" maxlength="255" wire:model="undoReason"></textarea>
            </x-hc.field>
            <div class="dist-actions"><x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('board.unapprove') }}</x-hc.button><x-hc.button type="button" variant="secondary" @click="open = false">{{ __('payouts.cancel') }}</x-hc.button></div>
        </form>
    </x-hc.card>
    @endif
    @if($h->can_reopen ?? false)
    <x-hc.card class="pay-block" x-data="{ open: {{ $errors->has('reopen_reason') ? 'true' : 'false' }} }">
        <div class="pay-between">
            <div><strong>{{ __('payouts.reopen_title') }}</strong><p class="hc-hint">{{ __('payouts.reopen_hint') }}</p></div>
            <x-hc.button type="button" variant="secondary" icon="sync" x-show="!open" @click="open = true">{{ __('payouts.reopen') }}</x-hc.button>
        </div>
        <form x-show="open" x-cloak wire:submit="reopenReceipt" class="pay-form">
            <x-hc.field :label="__('payouts.reopen_reason_label')" for="reopen-reason" :error="$errors->first('reopen_reason')" required>
                <textarea id="reopen-reason" class="hc-input" dir="auto" rows="2" maxlength="255" wire:model="reopenReason"></textarea>
            </x-hc.field>
            <div class="dist-actions"><x-hc.button type="submit" icon="check" wire:loading.attr="disabled" wire:confirm="{{ __('payouts.confirm_reopen') }}">{{ __('payouts.reopen') }}</x-hc.button><x-hc.button type="button" variant="secondary" @click="open = false">{{ __('payouts.cancel') }}</x-hc.button></div>
        </form>
    </x-hc.card>
    @endif
    @if(session('payouts_status'))<div class="dist-notice"><x-hc.alert type="success">{{ session('payouts_status') }}</x-hc.alert></div>@endif
    @foreach(['locked', 'not_ready', 'rows', 'state', 'family_id', 'year', 'received_amount', 'admin_cost'] as $key)
        @error($key)<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
    @endforeach
    @if(session('payouts_warning'))<div class="dist-notice"><x-hc.alert type="warning">{{ session('payouts_warning') }}</x-hc.alert></div>@endif
    @if($over)<div class="dist-notice"><x-hc.alert type="warning">{{ __('budgets.approval_over', ['name' => $over['name'], 'over' => $over['over'], 'currency' => __('budgets.currencies.'.$over['currency'])]) }}</x-hc.alert></div>@endif

    @if($overview['can_register'])
    <x-hc.card class="pay-block">
        <h2 class="pay-title">{{ __('payouts.register_title') }}</h2>
        <p class="hc-hint dist-lead">{{ __('payouts.register_hint') }}</p>
        <form wire:submit="register" class="dist-line">
            <x-hc.field :label="__('payouts.family')" for="register-code">
                <input id="register-code" class="hc-input ltr" wire:model="code" maxlength="20" autocomplete="off" required>
            </x-hc.field>
            <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled">{{ __('payouts.register') }}</x-hc.button>
        </form>
    </x-hc.card>
    @elseif($overview['open_event'] && $overview['state'] === 'draft')
    <div class="dist-notice"><x-hc.alert type="warning">{{ __('payouts.open_event_draft') }}</x-hc.alert></div>
    @endif

    <x-hc.figures class="hc-norecv pay-figures">
        <x-hc.stat :label="__('payouts.rows')" :value="number_format($h->rows)" />
        <x-hc.stat :label="__('payouts.received_count')" :value="number_format($h->received)" />
        @if($isCash)
        <x-hc.stat :label="__('payouts.total')" :value="number_format((float) $h->total, 2)" />
        <x-hc.stat :label="__('payouts.received_total')" :value="number_format((float) $h->received_total, 2)" />
        @endif
    </x-hc.figures>
    @if($h->rows > 0 && $h->state !== 'draft')
    <div class="hc-recv">
        <div class="hc-recv-text">{{ __('payouts.progress', ['received' => number_format($h->received), 'rows' => number_format($h->rows)]) }}</div>
        <div class="hc-recv-track" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $h->rows }}" aria-valuenow="{{ $h->received }}" aria-label="{{ __('payouts.progress', ['received' => $h->received, 'rows' => $h->rows]) }}"><span style="inline-size:{{ round($h->received / max(1, $h->rows) * 100) }}%"></span></div>
    </div>
    @endif
    @if($h->slots->isNotEmpty())
    <p class="hc-hint">{{ __('payouts.slots') }}: @foreach($h->slots as $slot)<span class="ltr">{{ $slot->slot_date ? substr($slot->slot_date, 0, 10) : '' }}</span> {{ $slot->slot_time }}@if(!$loop->last) · @endif @endforeach</p>
    @endif

    <x-hc.card flush>
        <div class="hc-toolbar pay-bar" @if($canBulk) x-data="qrCamera('scanCard')" data-denied="{{ __('card.camera_denied') }}" data-none="{{ __('card.camera_none') }}" data-failed="{{ __('card.camera_failed') }}" @endif>
            <div class="hc-field pay-search"><label class="hc-label" for="payout-search">{{ __('payouts.search') }}</label>
                <input id="payout-search" type="search" class="hc-input" dir="auto" wire:model.live.debounce.400ms="search" maxlength="60" autocomplete="off"></div>
            @if($canBulk)<button type="button" class="hc-btn hc-btn-secondary pay-scan" :aria-pressed="on ? 'true' : 'false'" @click="on ? stop() : start()"><x-hc.icon name="camera"/><span x-text="on ? @js(__('card.camera_off')) : @js(__('payouts.scan_card'))">{{ __('payouts.scan_card') }}</span></button>@endif
            @if($canBulk)
            <div class="pay-camera" x-show="on || error" x-cloak>
                <p class="hc-hint" role="alert" x-show="error" x-text="error"></p>
                <video x-ref="video" x-show="on" playsinline muted aria-label="{{ __('card.camera') }}"></video>
            </div>
            @if($scanned)<div class="pay-scanned"><x-payouts.scan-result :r="$scanned"/></div>@endif
            @endif
        </div>
        <div class="hc-toolbar pay-bulk">
            <div class="hc-field"><label class="hc-label" for="payout-status">{{ __('payouts.status') }}</label>
                <select id="payout-status" class="hc-select" wire:model.live="status">
                    <option value="">{{ __('payouts.all') }}</option><option value="received">{{ __('payouts.received') }}</option><option value="pending">{{ __('payouts.pending') }}</option>
                </select></div>
            @if($canBulk)
            <x-hc.button type="button" variant="secondary" size="sm" icon="check" wire:click="selectAllPending" wire:loading.attr="disabled">{{ __('payouts.select_all') }}</x-hc.button>
            {{-- Ticking stays in the browser (no request per tick); the list is sent with the next action. --}}
            <span x-show="$wire.selected.length" x-cloak class="dist-actions">
            <span class="hc-hint" role="status" x-text="@js(__('payouts.selected_count', ['n' => '#'])).replace('#', $wire.selected.length)"></span>
            <x-hc.button type="button" variant="secondary" size="sm" icon="x" wire:click="clearSelection">{{ __('payouts.clear_selection') }}</x-hc.button>
            </span>
            @endif
        </div>
        @if($overview['can_generate'])
        <div class="hc-toolbar pay-bulk" x-show="$wire.selected.length" x-cloak>
            <span class="hc-hint" role="status" x-text="@js(__('payouts.selected_count', ['n' => '#'])).replace('#', $wire.selected.length)"></span>
            <x-hc.button type="button" variant="danger" size="sm" icon="trash" wire:click="removeSelected" wire:confirm="{{ __('payouts.confirm_remove_many') }}" wire:loading.attr="disabled">{{ __('payouts.remove_selected') }}</x-hc.button>
            <x-hc.button type="button" variant="secondary" size="sm" icon="x" wire:click="clearSelection">{{ __('payouts.clear_selection') }}</x-hc.button>
        </div>
        @endif
        @php($canFamily = app(\App\Services\AccountAccess::class)->check(auth()->user(), $centerId, 'families.view'))
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('payouts.title') }}</caption>
                <thead><tr>
                    @if($canPick)<th scope="col"><span class="sr-only">{{ __('payouts.select') }}</span></th>@endif
                    <th scope="col">{{ __('payouts.family') }}</th><th scope="col">{{ __('payouts.receiver') }}</th><th scope="col">{{ __('payouts.members') }}</th>
                    <th scope="col">{{ __($isCash ? 'payouts.amount' : 'payouts.items') }}</th><th scope="col">{{ __('payouts.status') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('payouts.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($rows as $row)
                    @php($tickable = $canPick && ! $row->is_received && $row->family_id !== null && ($canBulk || ! $row->legacy_id))
                    {{-- The whole row ticks its box; the box itself stays for the keyboard and screen readers. --}}
                    <tr wire:key="pl-{{ $row->id }}" @if($tickable) class="pay-tick" @click="if (! $event.target.closest('a, button, input, label') && ! getSelection().toString()) $el.querySelector('input[type=checkbox]').click()" @endif>
                        @if($canPick)<td class="full pay-c-pick">@if($tickable)<label class="hc-lboard-pick"><input type="checkbox" wire:model="selected" value="{{ $row->family_id }}" aria-label="{{ __('payouts.select') }} {{ $row->code }}"></label>@endif</td>@endif
                        <td class="pay-c-code" data-label="{{ __('payouts.family') }}">@if($row->family_id === null || ! $canFamily)<span>{{ $row->code }}</span>@else<a class="ltr" href="{{ route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $row->family_id]) }}">{{ $row->code }}</a>@endif@if($row->legacy_id) <x-hc.badge>{{ __('payouts.archive_dup') }}</x-hc.badge>@endif</td>
                        <td class="pay-c-name" data-label="{{ __('payouts.receiver') }}" dir="auto">{{ $row->receiver ?: '—' }}</td>
                        <td class="pay-c-members" data-label="{{ __('payouts.members') }}">{{ $row->members_count }}</td>
                        <td data-label="{{ __($isCash ? 'payouts.amount' : 'payouts.items') }}" class="pay-c-amount @if($isCash) ltr @endif">
                            @if($isCash){{ $row->amount === null ? '—' : number_format((float) $row->amount, 2) }}
                            @else @include('payouts.lines', ['lines' => $row->lines]) @endif
                        </td>
                        <td class="pay-c-state" data-label="{{ __('payouts.status') }}">
                            @if($row->is_received)
                                <x-hc.badge tone="ok">{{ __('payouts.received') }}</x-hc.badge>
                                <div class="hc-hint"><span class="ltr">{{ $row->received_at ? substr($row->received_at, 0, 10) : '' }}</span> {{ $row->receipt_method ? __('payouts.method_'.$row->receipt_method) : '' }}@if($row->received_by_name) · {{ $row->received_by_name }}@endif</div>
                                @if($row->receipt_method === 'signature')<a class="hc-hint" href="{{ route('payouts.signature', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $partnerId, 'family' => $row->family_id]) }}" target="_blank" rel="noopener">{{ __('payouts.view_signature') }}</a>@endif
                                @if($row->proxy_name)<div class="hc-hint" dir="auto">{{ \App\Services\Payouts\PayoutReceipts::proxyText($row) }}</div>@endif
                                @if($row->manual_reason)<div class="hc-hint" dir="auto">{{ $row->manual_reason }}</div>@endif
                            @else
                                <x-hc.badge class="pay-waiting" tone="warn">{{ __('payouts.pending') }}</x-hc.badge>
                            @endif
                        </td>
                        <td class="full pay-c-do">
                            @if($h->can_receive && !$row->is_received && $row->family_id !== null)<x-hc.button variant="secondary" size="sm" icon="check" wire:click="openReceive({{ $row->family_id }})" wire:loading.attr="disabled">{{ __('payouts.receive') }}</x-hc.button>@endif
                            @if(in_array($row->family_id, $undoable, true))<x-hc.button variant="secondary" size="sm" icon="sync" wire:click="openUndo({{ $row->family_id }})" wire:loading.attr="disabled">{{ __('payouts.undo') }}</x-hc.button>@endif
                            @if($overview['can_generate'] && !$row->legacy_id)<x-hc.button icon="trash" variant="danger" size="sm" wire:click="removeFamily({{ $row->family_id }})" wire:confirm="{{ __('payouts.confirm_remove') }}" wire:loading.attr="disabled">{{ __('payouts.remove') }}</x-hc.button>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-hc.empty :title="__('payouts.empty')" icon="wallet">{{ __('payouts.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())<div class="dist-pages">{{ $rows->links() }}</div>@endif
    </x-hc.card>
    @if($canBulk && $h->received < $h->rows)
    {{-- The one button of the hand-out: it follows the ticks, and always asks for the date before it records. --}}
    <div class="pay-deliver">
        <x-hc.button type="button" icon="check" x-show="! $wire.selected.length" wire:click="deliverAll" wire:loading.attr="disabled">{{ __('payouts.deliver_rest') }}</x-hc.button>
        <x-hc.button type="button" icon="check" x-show="$wire.selected.length" x-cloak wire:click="openBulk" wire:loading.attr="disabled"><span x-text="@js(__('payouts.deliver_selected', ['n' => '#'])).replace('#', $wire.selected.length)"></span></x-hc.button>
    </div>
    @endif

    @if($overview['can_late'])
    <x-hc.card class="pay-block">
        <h2 class="pay-title">{{ __('payouts.late_title') }}</h2>
        <p class="hc-hint dist-lead">{{ __($overview['titled'] ? 'payouts.late_code_hint' : 'payouts.late_hint') }}</p>
        @if($overview['titled'])
        <form wire:submit="addLate" class="dist-line">
            <x-hc.field :label="__('payouts.family')" for="late-code">
                <input id="late-code" class="hc-input ltr" wire:model="lateFamily" maxlength="20" autocomplete="off" required>
            </x-hc.field>
            <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled">{{ __('payouts.late_add') }}</x-hc.button>
        </form>
        @elseif($late === [])
            <p class="muted">{{ __('payouts.late_none') }}</p>
        @else
        <form wire:submit="addLate" class="dist-line">
            <x-hc.field :label="__('payouts.late_choose')" for="late-family" :error="$errors->first('family_id')">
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

    @if($canAdminCost)
    <x-hc.card class="pay-block hc-norecv">
        <form wire:submit="saveAdminCost" class="dist-line">
            <x-hc.field :label="__('payouts.admin_cost')" for="admin-cost" :hint="__('payouts.admin_hint')">
                <input id="admin-cost" class="hc-input ltr" inputmode="decimal" wire:model="adminCost" maxlength="18">
            </x-hc.field>
            <x-hc.button type="submit" variant="secondary" icon="check" wire:loading.attr="disabled">{{ __('payouts.save') }}</x-hc.button>
        </form>
    </x-hc.card>
    @endif

    @if($receiving)
    <x-hc.drawer id="receive-drawer" :title="__('payouts.receive_title').' — '.$receiving->code">
        <p class="hc-hint dist-lead">{{ __('payouts.receive_hint') }}</p>
        <div x-data="{ mode: 'manual' }" class="pay-stack">
            <x-hc.field :label="__('payouts.date')" for="receive-date" :error="$errors->first('date')" required>
                <input id="receive-date" type="date" class="hc-input ltr" wire:model="date" min="2000-01-01" max="{{ now()->toDateString() }}" required>
            </x-hc.field>
            @error('state')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
            @error('family_id')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
            <fieldset class="pay-who">
                <legend class="hc-label">{{ __('payouts.who') }}</legend>
                <label><input type="radio" wire:model.live="who" value="registered"> {{ __('payouts.who_registered') }}@if($receiving->receiver) <span dir="auto">({{ $receiving->receiver }})</span>@endif</label>
                <label><input type="radio" wire:model.live="who" value="other"> {{ __('payouts.who_other') }}</label>
            </fieldset>
            @if($who === 'other')
            @php($picked = $proxies->firstWhere('id', (int) $proxyMember))
            <x-hc.field :label="__('payouts.proxy_from')" for="proxy-member" :error="$errors->first('proxy_member')">
                <select id="proxy-member" class="hc-select" wire:model.live="proxyMember">
                    <option value="">{{ __('payouts.proxy_outside') }}</option>
                    @foreach($proxies as $member)<option value="{{ $member->id }}">{{ $member->relation ? $member->name.' ('.$member->relation.')' : $member->name }}</option>@endforeach
                </select>
            </x-hc.field>
            @if(! $picked)
            <x-hc.field :label="__('payouts.proxy_name')" for="proxy-name" :error="$errors->first('proxy_name')" required>
                <input id="proxy-name" class="hc-input" dir="auto" maxlength="100" wire:model="proxyName">
            </x-hc.field>
            @endif
            @if(! $picked || ! $picked->relation)
            <x-hc.field :label="__('payouts.proxy_relation')" for="proxy-relation" :hint="__('payouts.proxy_relation_hint')" :error="$errors->first('proxy_relation')" required>
                <input id="proxy-relation" class="hc-input" dir="auto" maxlength="60" wire:model="proxyRelation">
            </x-hc.field>
            @endif
            @endif
            <div role="tablist" class="dist-actions">
                <button type="button" role="tab" class="hc-btn" :class="mode === 'signature' ? 'hc-btn-primary' : 'hc-btn-secondary'" :aria-selected="mode === 'signature'" @click="mode = 'signature'">{{ __('payouts.tab_signature') }}</button>
                <button type="button" role="tab" class="hc-btn" :class="mode === 'manual' ? 'hc-btn-primary' : 'hc-btn-secondary'" :aria-selected="mode === 'manual'" @click="mode = 'manual'">{{ __('payouts.tab_manual') }}</button>
            </div>

            <div x-show="mode === 'signature'" x-data="signaturePad()" x-cloak wire:ignore.self data-empty="{{ __('payouts.sign_empty') }}"><div class="pay-stack">
                <p class="hc-hint">{{ __('payouts.sign_hint') }}</p>
                <div wire:ignore>
                    <canvas x-ref="pad" role="img" aria-label="{{ __('payouts.sign_pad') }}" class="pay-pad"
                            @pointerdown.prevent="start($event)" @pointermove.prevent="move($event)" @pointerup="end()" @pointercancel="end()" @pointerleave="end()"></canvas>
                </div>
                @error('signature')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
                <p class="hc-hint" x-show="notice" x-text="notice" role="status"></p>
                <div class="dist-actions">
                    <x-hc.button type="button" icon="check" wire:loading.attr="disabled"
                        @click="const d = dataUrl(); if (!d) { notice = $root.dataset.empty; return } notice = ''; $wire.signWith(d)">{{ __('payouts.sign_submit') }}</x-hc.button>
                    <x-hc.button icon="x" type="button" variant="secondary" @click="clear(); notice = ''">{{ __('payouts.sign_clear') }}</x-hc.button>
                </div>
            </div></div>

            <form x-show="mode === 'manual'" x-cloak wire:submit="receive"><div class="pay-stack">
                <div class="dist-actions">
                    <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('payouts.save') }}</x-hc.button>
                </div>
            </div></form>
            <x-hc.button icon="x" type="button" variant="secondary" wire:click="close">{{ __('payouts.cancel') }}</x-hc.button>
        </div>
    </x-hc.drawer>
    @endif
    @if($undoFamily !== null && $h->can_receive)
    <x-hc.drawer id="undo-drawer" :title="__('payouts.undo_title')">
        <p class="hc-hint dist-lead">{{ __('payouts.undo_hint') }}</p>
        <form wire:submit="undoReceive" class="pay-stack">
            @error('state')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
            <x-hc.field :label="__('board.reason')" for="undo-reason" :error="$errors->first('undo_reason')" required>
                <textarea id="undo-reason" class="hc-input" dir="auto" rows="2" maxlength="255" wire:model="undoReason"></textarea>
            </x-hc.field>
            <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('payouts.undo') }}</x-hc.button>
            <x-hc.button icon="x" type="button" variant="secondary" wire:click="close">{{ __('payouts.cancel') }}</x-hc.button>
        </form>
    </x-hc.drawer>
    @endif
    @if($bulk && $canBulk)
    <x-hc.drawer id="bulk-receive-drawer" :title="__('payouts.bulk_title', ['n' => number_format(count($selected))])">
        <p class="hc-hint dist-lead">{{ __('payouts.receive_hint') }}</p>
        <form wire:submit="receiveSelected" class="pay-stack">
            <x-hc.field :label="__('payouts.date')" for="bulk-date" :error="$errors->first('date')" required>
                <input id="bulk-date" type="date" class="hc-input ltr" wire:model="date" min="2000-01-01" max="{{ now()->toDateString() }}" required>
            </x-hc.field>
            @error('state')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
            <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('payouts.save') }}</x-hc.button>
            <x-hc.button icon="x" type="button" variant="secondary" wire:click="close">{{ __('payouts.cancel') }}</x-hc.button>
        </form>
    </x-hc.drawer>
    @endif
</div>
