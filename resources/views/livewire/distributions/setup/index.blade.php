{{-- T15: distribution setup. Desktop Distribution_Form: name, program, date, then a payout scale (cash) or items (in kind), partners and slots. --}}
@php($ar = app()->getLocale() === 'ar')
@php($name = fn ($row, $a = 'name_ar', $e = 'name_en') => $ar ? $row->{$a} : ($row->{$e} ?: $row->{$a}))
@php($isCash = ($form['kind'] ?? 'cash') === 'cash')
@php($locked = (bool) ($editing->locked ?? false))
<div class="distribution-screen">
    @include('livewire.distributions.setup.styles')
    <header class="hc-page-head">
        <div>
            @if($open)<nav class="distribution-breadcrumb" aria-label="{{ __('distributions.navigation') }}"><x-hc.button variant="secondary" size="sm" wire:click="close">{{ __('distributions.back_to_all') }}</x-hc.button></nav>@endif
            <h1>{{ $open ? ($editing ? $editing->name : __('distributions.new_title')) : __('distributions.title') }}</h1><p>{{ __($open ? 'distributions.editor_intro' : 'distributions.intro') }}</p>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <x-hc.button variant="secondary" icon="clipboard" :href="route('distribution-lists.index', ['locale' => app()->getLocale(), 'center' => $centerId] + ($editing ? ['distribution' => $editing->id] : []))">{{ __('distributions.lists_title') }}</x-hc.button>
            @if($canPartners)<x-hc.button variant="secondary" icon="layers" :href="route('partners.index', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('hc.nav_partners') }}</x-hc.button>@endif
            <x-hc.button variant="secondary" icon="coins" :href="route('distributions.scales', ['locale' => app()->getLocale()])">{{ __('distributions.scales_title') }}</x-hc.button>
            @if($canManage && !$open)<x-hc.button wire:click="create" icon="plus" wire:loading.attr="disabled">{{ __('distributions.new_title') }}</x-hc.button>@endif
        </div>
    </header>
    @if(session('distributions_status') && !$open)<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('distributions_status') }}</x-hc.alert></div>@endif
    @error('record')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror

    @if(!$open)
    <x-hc.card flush>
        <div class="hc-toolbar">
            @if($centers->count() > 1)
            <div class="hc-field"><label class="hc-label" for="dist-center">{{ __('distributions.center') }}</label>
                <select id="dist-center" class="hc-select" wire:model.live="centerId">
                    @foreach($centers as $center)<option value="{{ $center->id }}">{{ $ar ? $center->name_ar : $center->name_en }}</option>@endforeach
                </select></div>
            @endif
            <div class="hc-field grow"><label class="hc-label" for="dist-search">{{ __('distributions.search') }}</label>
                <input id="dist-search" type="search" class="hc-input" wire:model.live.debounce.300ms="search" maxlength="60" placeholder="{{ __('distributions.search_hint') }}"></div>
            <div class="hc-field"><label class="hc-label" for="dist-kind">{{ __('distributions.fields.kind') }}</label>
                <select id="dist-kind" class="hc-select" wire:model.live="kind">
                    <option value="">{{ __('distributions.all') }}</option>
                    @foreach(['cash', 'in_kind'] as $k)<option value="{{ $k }}">{{ __('distributions.kinds.'.$k) }}</option>@endforeach
                </select></div>
            <div class="hc-field"><label class="hc-label" for="dist-program">{{ __('distributions.fields.program_id') }}</label>
                <select id="dist-program" class="hc-select" wire:model.live="program">
                    <option value="">{{ __('distributions.all') }}</option>
                    @foreach($programs as $p)<option value="{{ $p->id }}">{{ $name($p) }}</option>@endforeach
                </select></div>
            <div class="hc-field"><label class="hc-label" for="dist-year">{{ __('distributions.year') }}</label>
                <select id="dist-year" class="hc-select" wire:model.live="year">
                    <option value="">{{ __('distributions.all') }}</option>
                    @foreach($years as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach
                </select></div>
        </div>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('distributions.title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('distributions.fields.name') }}</th><th scope="col">{{ __('distributions.fields.distributed_on') }}</th>
                    <th scope="col">{{ __('distributions.fields.kind') }}</th><th scope="col">{{ __('distributions.fields.program_id') }}</th>
                    <th scope="col">{{ __('distributions.basis') }}</th><th scope="col">{{ __('distributions.partners') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('distributions.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr wire:key="dist-{{ $row->id }}">
                        <td data-label="{{ __('distributions.fields.name') }}"><a class="row-link" dir="auto" href="{{ route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $row->id]) }}">{{ $row->name }}</a>
                            @if($row->audience !== 'program_partners')<div class="hc-hint">{{ __('distributions.audiences.'.$row->audience) }}</div>@endif</td>
                        <td data-label="{{ __('distributions.fields.distributed_on') }}" class="ltr">{{ $row->distributed_on ? substr($row->distributed_on, 0, 10) : '—' }}</td>
                        <td data-label="{{ __('distributions.fields.kind') }}"><x-hc.badge :tone="$row->kind === 'cash' ? 'ok' : null">{{ __('distributions.kinds.'.$row->kind) }}</x-hc.badge></td>
                        <td data-label="{{ __('distributions.fields.program_id') }}">{{ $row->program_code ? ($ar ? $row->program_ar : ($row->program_en ?: $row->program_ar)) : '—' }}</td>
                        <td data-label="{{ __('distributions.basis') }}">
                            @if($row->kind === 'cash'){{ $row->scale_name ?: '—' }}@if($row->exchange_rate) <span class="muted ltr">· {{ rtrim(rtrim($row->exchange_rate, '0'), '.') }}</span>@endif
                            @else{{ trans_choice('distributions.items_count', $row->items_count, ['count' => $row->items_count]) }}@endif
                        </td>
                        <td data-label="{{ __('distributions.partners') }}">{{ number_format($row->partners_count) }}</td>
                        <td class="full"><div style="display:flex;flex-wrap:wrap;gap:8px">
                            <x-hc.button variant="secondary" size="sm" icon="clipboard" :href="route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $row->id])">{{ __('distributions.partners_lists') }}</x-hc.button>
                            <x-attachments.button owner="distribution" :id="$row->id" :center="$centerId" :count="$attachmentCounts[$row->id] ?? 0" :name="$row->name" />
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-hc.empty :title="__('distributions.empty')" icon="wallet">{{ __('distributions.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())<div style="padding:16px">{{ $rows->links() }}</div>@endif
    </x-hc.card>
    @endif

    @if($open)
    <section class="distribution-editor" aria-labelledby="distribution-settings-title">
        <div class="distribution-editor-head">
            <div><h2 id="distribution-settings-title">{{ __('distributions.settings_title') }}</h2><p class="hc-hint">{{ __('distributions.settings_hint') }}</p></div>
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="editor-dist-center">{{ __('distributions.center') }}</label><select id="editor-dist-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $center)<option value="{{ $center->id }}">{{ $name($center) }}</option>@endforeach</select></div>@endif
            @if($editing)<x-attachments.button owner="distribution" :id="$editing->id" :center="$centerId" :count="$attachmentCounts[$editing->id] ?? 0" :name="$editing->name"/>@endif
        </div>
        @if(session('distributions_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('distributions_status') }}</x-hc.alert></div>@endif
        @error('locked')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
        @error('record')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
        @if($locked)<div style="margin-block-end:16px"><x-hc.alert type="warning">{{ __('distributions.locked_note') }}</x-hc.alert></div>@endif
        <form wire:submit="save" id="dist-form" style="display:grid;gap:16px">
            <x-hc.field :label="__('distributions.fields.name')" for="dist-name" :error="$errors->first('name')" required>
                <input id="dist-name" class="hc-input" dir="auto" wire:model="form.name" maxlength="60" required @disabled(!$canManage) aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
            </x-hc.field>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px">
                <x-hc.field :label="__('distributions.fields.kind')" for="dist-form-kind" :error="$errors->first('kind')" required>
                    <select id="dist-form-kind" class="hc-select" wire:model.live="form.kind" @disabled(!$canManage || $locked || $editing)>
                        @foreach(['cash', 'in_kind'] as $k)<option value="{{ $k }}">{{ __('distributions.kinds.'.$k) }}</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('distributions.fields.program_id')" for="dist-form-program" :error="$errors->first('program_id')">
                    <select id="dist-form-program" class="hc-select" wire:model.live="form.program_id" @disabled(!$canManage || $locked)>
                        <option value="">{{ __('distributions.no_program') }}</option>
                        @foreach($programs as $p)@if($p->is_active || (string) $p->id === (string) ($form['program_id'] ?? ''))<option value="{{ $p->id }}">{{ $name($p) }}</option>@endif @endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('distributions.fields.distributed_on')" for="dist-date" :error="$errors->first('distributed_on')" :required="!$editing">
                    <input id="dist-date" type="date" class="hc-input ltr" wire:model="form.distributed_on" min="2000-01-01" max="2100-12-31" @disabled(!$canManage)>
                </x-hc.field>
            </div>

            @php($audience = $form['audience'] ?? 'program_partners')
            @php($budget = $budgets->firstWhere('id', (int) ($form['budget_id'] ?? 0)))
            @php($foreign = $budget && $budget->currency !== 'SYP')
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                <x-hc.field :label="__('distributions.fields.audience')" for="dist-audience" :error="$errors->first('audience')" :hint="__('distributions.audience_hints.'.$audience)" required>
                    <select id="dist-audience" class="hc-select" wire:model.live="form.audience" @disabled(!$canManage || $locked)>
                        @foreach(\App\Services\Distributions\Setup\DistributionSetup::AUDIENCES as $a)<option value="{{ $a }}">{{ __('distributions.audiences.'.$a) }}</option>@endforeach
                    </select>
                </x-hc.field>
                @if($canBudget)
                <x-hc.field :label="__('distributions.fields.budget_id')" for="dist-budget" :error="$errors->first('budget_id')">
                    <select id="dist-budget" class="hc-select" wire:model.live="form.budget_id" @disabled(!$canManage)>
                        <option value="">{{ __('distributions.no_budget') }}</option>
                        @foreach($budgets as $b)<option value="{{ $b->id }}">{{ $b->name }} — {{ __('budgets.currencies.'.$b->currency) }}</option>@endforeach
                    </select>
                </x-hc.field>
                @if(!$isCash && $budget)
                <x-hc.field :label="__('distributions.fields.in_kind_cost')" for="dist-cost" :error="$errors->first('in_kind_cost')" :hint="__('distributions.cost_hint', ['currency' => __('budgets.currencies.'.$budget->currency)])">
                    <input id="dist-cost" class="hc-input ltr" inputmode="decimal" wire:model="form.in_kind_cost" maxlength="18" @disabled(!$canManage)>
                </x-hc.field>
                @if($foreign)
                <x-hc.field :label="__('distributions.fields.exchange_rate')" for="dist-kind-rate" :error="$errors->first('exchange_rate')" :hint="__('distributions.rate_budget_hint', ['currency' => __('budgets.currencies.'.$budget->currency)])">
                    <input id="dist-kind-rate" class="hc-input ltr" inputmode="decimal" wire:model="form.exchange_rate" maxlength="16" @disabled(!$canManage)>
                </x-hc.field>
                @endif
                @endif
                @endif
            </div>
            @if($editing && $audience !== $editing->audience)<x-hc.alert type="warning">{{ __('distributions.audience_change') }}</x-hc.alert>@endif
            @if(!$editing && in_array($audience, \App\Services\Distributions\Setup\DistributionSetup::PARTNER_AUDIENCES, true))
            <fieldset style="border:1px solid var(--line);border-radius:var(--radius-sm);padding:10px 12px">
                <legend class="hc-label">{{ __('distributions.choose_links') }}</legend>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,240px),1fr));gap:6px">
                    @forelse($linkOptions as $l)
                    <label wire:key="link-{{ $l->id }}" style="display:flex;gap:8px;align-items:center">
                        <input type="checkbox" wire:model="form.links" value="{{ $l->id }}">
                        <span><span dir="auto">{{ $ar ? $l->name_ar : ($l->name_en ?: $l->name_ar) }}</span> <span class="muted">({{ __('distributions.link_families', ['count' => number_format($l->families)]) }})</span></span>
                    </label>
                    @empty
                    <p class="hc-hint">{{ __((int) ($form['program_id'] ?? 0) > 0 ? 'distributions.no_links' : 'distributions.choose_program_first') }}</p>
                    @endforelse
                </div>
            </fieldset>
            @endif

            @if($isCash)
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                <x-hc.field :label="__('distributions.fields.payout_scale_id')" for="dist-scale" :error="$errors->first('payout_scale_id')" :hint="$scales->isEmpty() ? __('distributions.no_scales') : null" required>
                    <select id="dist-scale" class="hc-select" wire:model="form.payout_scale_id" @disabled(!$canManage || $locked) aria-invalid="{{ $errors->has('payout_scale_id') ? 'true' : 'false' }}">
                        <option value="">{{ __('distributions.choose_scale') }}</option>
                        @foreach($scales as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('distributions.fields.exchange_rate')" for="dist-rate" :error="$errors->first('exchange_rate')" :hint="$foreign ? __('distributions.rate_budget_hint', ['currency' => __('budgets.currencies.'.$budget->currency)]) : __('distributions.rate_hint')">
                    {{-- A rate never really entered (empty or 1) may still be filled in after the lists started. --}}
                    <input id="dist-rate" class="hc-input ltr" inputmode="decimal" wire:model="form.exchange_rate" maxlength="16" @disabled(!$canManage || ($locked && (float) ($editing->exchange_rate ?? 0) > 1)) aria-invalid="{{ $errors->has('exchange_rate') ? 'true' : 'false' }}">
                </x-hc.field>
            </div>
            @else
            <section aria-labelledby="dist-items-title">
                <h3 id="dist-items-title" style="margin-block-end:4px">{{ __('distributions.items') }}</h3>
                <p class="hc-hint" style="margin-block-end:12px">{{ __('distributions.items_hint') }}</p>
                @error('items')<div style="margin-block-end:12px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
                <div style="display:grid;gap:12px">
                @foreach($form['items'] ?? [] as $i => $item)
                    <div wire:key="item-{{ $i }}-{{ $item['id'] ?? 'n' }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;align-items:end;padding:10px 12px;border:1px solid var(--line);border-radius:var(--radius-sm)">
                        <x-hc.field :label="__('distributions.fields.item_name')" :for="'items.'.$i.'.item_name'" :error="$errors->first('items.'.$i.'.item_name')">
                            <input class="hc-input" dir="auto" wire:model="form.items.{{ $i }}.item_name" maxlength="150" @disabled(!$canManage || $locked)>
                        </x-hc.field>
                        <x-hc.field :label="__('distributions.fields.unit')" :for="'items.'.$i.'.unit'" :error="$errors->first('items.'.$i.'.unit')">
                            <input class="hc-input" dir="auto" wire:model="form.items.{{ $i }}.unit" maxlength="40" @disabled(!$canManage || $locked)>
                        </x-hc.field>
                        <x-hc.field :label="__('distributions.fields.quantity')" :for="'items.'.$i.'.quantity'" :error="$errors->first('items.'.$i.'.quantity')">
                            <input class="hc-input ltr" inputmode="decimal" wire:model="form.items.{{ $i }}.quantity" maxlength="12" @disabled(!$canManage || $locked)>
                        </x-hc.field>
                        <x-hc.field :label="__('distributions.fields.basis')" :for="'items.'.$i.'.basis'" :error="$errors->first('items.'.$i.'.basis')">
                            <select class="hc-select" wire:model="form.items.{{ $i }}.basis" @disabled(!$canManage || $locked)>
                                @foreach(['per_family', 'per_member'] as $b)<option value="{{ $b }}">{{ __('distributions.bases.'.$b) }}</option>@endforeach
                            </select>
                        </x-hc.field>
                        @if($canManage && !$locked)<div><x-hc.button icon="trash" type="button" variant="danger" size="sm" wire:click="removeItem({{ $i }})">{{ __('distributions.remove') }}</x-hc.button></div>@endif
                    </div>
                @endforeach
                </div>
                @if($canManage && !$locked)<div style="margin-block-start:12px"><x-hc.button type="button" variant="secondary" size="sm" icon="plus" wire:click="addItem">{{ __('distributions.add_item') }}</x-hc.button></div>@endif
            </section>
            @endif

            <x-hc.field :label="__('distributions.fields.notes')" for="dist-notes" :error="$errors->first('notes')">
                <textarea id="dist-notes" class="hc-input" rows="3" dir="auto" wire:model="form.notes" maxlength="5000" @disabled(!$canManage)></textarea>
            </x-hc.field>
        </form>
        <div class="distribution-form-actions">
            @if($canManage)<x-hc.button icon="check" type="submit" form="dist-form" wire:loading.attr="disabled">{{ __($editing ? 'distributions.save' : 'distributions.save_continue') }}</x-hc.button>@endif
            <x-hc.button variant="secondary" wire:click="close">{{ __($canManage ? 'distributions.cancel' : 'distributions.close') }}</x-hc.button>
        </div>
    </section>

        @if($editing)
            <section class="distribution-editor" id="distribution-partners" aria-labelledby="dist-partners-title">
                <h2 id="dist-partners-title" style="margin-block-end:4px">{{ __($byPartner ? 'distributions.partners_lists' : 'distributions.lists_section') }}</h2>
                <p class="hc-hint" style="margin-block-end:12px">{{ __($byPartner ? 'distributions.partners_hint' : ($editing->audience === 'open_event' ? 'distributions.open_event_hint' : 'distributions.lists_hint')) }}</p>
                @error('partner')<div style="margin-block-end:12px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
                <ul style="list-style:none;padding:0;margin:0;display:grid;gap:12px">
                    @forelse($editing->partners as $p)
                    <li wire:key="dp-{{ $p->id }}" style="padding:10px 12px;border:1px solid var(--line);border-radius:var(--radius-sm)">
                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
                            <div><strong dir="auto">{{ $ar ? $p->name_ar : ($p->name_en ?: $p->name_ar) }}</strong> <span class="muted ltr">{{ $p->program_code }}</span>
                                @if($p->list_items)<div class="hc-hint">{{ __('distributions.list_started', ['count' => $p->list_items]) }}</div>@endif</div>
                            <div class="distribution-partner-actions">
                                <x-hc.badge :tone="$p->list_approved ? 'ok' : 'warn'">{{ __('payouts.state_'.($p->receipt_approved ? 'receipt_approved' : ($p->list_approved ? 'approved' : 'draft'))) }}</x-hc.badge>
                                <x-hc.button size="sm" icon="clipboard" :href="route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $p->id])">{{ __('distributions.open_list') }}</x-hc.button>
                                <x-attachments.button owner="distribution" :id="$editing->id" :center="$centerId" :partner="$p->id" :name="$ar ? $p->name_ar : ($p->name_en ?: $p->name_ar)" />
                                @if($canManage && $p->removable && $editing->audience !== 'open_event')<x-hc.button icon="trash" variant="danger" size="sm" wire:click="removePartner({{ $p->id }})" wire:confirm="{{ $p->list_items ? __('distributions.confirm_remove_draft', ['count' => $p->list_items]) : __('distributions.confirm_remove_partner') }}" wire:loading.attr="disabled">{{ __('distributions.remove') }}</x-hc.button>@endif
                            </div>
                        </div>
                        <details class="distribution-slots"><summary>{{ __('distributions.appointments_count', ['count' => $p->slots->count()]) }}</summary>
                        <ul style="list-style:none;padding:0;margin:8px 0 0;display:grid;gap:6px">
                            @foreach($p->slots as $slot)
                            <li wire:key="slot-{{ $slot->id }}" style="display:flex;gap:8px;align-items:center;justify-content:space-between">
                                <span><span class="ltr">{{ $slot->slot_date ? substr($slot->slot_date, 0, 10) : '' }}</span> {{ $slot->slot_time }}@if($slot->cancelled_at) <x-hc.badge tone="warn">{{ __('calendar.cancelled') }}</x-hc.badge>@endif</span>
                                @if($canManage)<x-hc.button icon="trash" variant="secondary" size="sm" wire:click="removeSlot({{ $p->id }}, {{ $slot->id }})" wire:confirm="{{ __('distributions.confirm_remove_slot') }}">{{ __('distributions.remove') }}</x-hc.button>@endif
                            </li>
                            @endforeach
                        </ul>
                        @if($canManage)
                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-block-start:8px">
                            <x-hc.field :label="__('distributions.slot_date')" :for="'slot_date'" :error="$errors->first('slot_date')" style="flex:1 1 150px">
                                <input type="date" class="hc-input ltr" wire:model="slotInputs.{{ $p->id }}.slot_date" min="2000-01-01" max="2100-12-31">
                            </x-hc.field>
                            <x-hc.field :label="__('distributions.slot_time')" :for="'slot_time'" :error="$errors->first('slot_time')" style="flex:1 1 180px">
                                <input class="hc-input" dir="auto" wire:model="slotInputs.{{ $p->id }}.slot_time" maxlength="100" placeholder="{{ __('distributions.slot_time_hint') }}">
                            </x-hc.field>
                            <x-hc.button type="button" variant="secondary" size="sm" icon="plus" wire:click="addSlot({{ $p->id }})" wire:loading.attr="disabled">{{ __('distributions.add_slot') }}</x-hc.button>
                        </div>
                        @endif
                        </details>
                    </li>
                    @empty
                    <li class="muted">{{ __($byPartner ? 'distributions.no_partners' : 'distributions.no_lists') }}</li>
                    @endforelse
                </ul>
                @if($canManage && $available->isNotEmpty())
                <form wire:submit="addPartner" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-block-start:12px">
                    <x-hc.field :label="__('distributions.add_partner')" for="dist-partner" :error="$errors->first('partner_program_id')" style="flex:1 1 220px">
                        <select id="dist-partner" class="hc-select" wire:model="newPartner">
                            <option value="">{{ __('distributions.choose_partner') }}</option>
                            @foreach($available as $a)<option value="{{ $a->id }}">{{ $ar ? $a->name_ar : ($a->name_en ?: $a->name_ar) }} ({{ $a->program_code }})</option>@endforeach
                        </select>
                    </x-hc.field>
                    <x-hc.button type="submit" variant="secondary" icon="plus" wire:loading.attr="disabled">{{ __('distributions.add') }}</x-hc.button>
                </form>
                @elseif($canManage && $errors->has('partner_program_id'))<p class="hc-error" role="alert">{{ $errors->first('partner_program_id') }}</p>
                @endif
                @if($canManage && $byPartner && $missing->isNotEmpty())<div style="margin-block-start:12px"><x-hc.button variant="secondary" size="sm" icon="plus" wire:click="addMissing" wire:loading.attr="disabled">{{ __('distributions.add_missing', ['count' => $missing->count()]) }}</x-hc.button></div>@endif
                @if($canManage && $byPartner && $available->isEmpty() && $editing->partners->isEmpty())<p class="hc-hint">{{ __('distributions.no_available_partners') }}</p>@endif
                @if($canPartners && $byPartner)<div class="distribution-form-actions"><x-hc.button variant="secondary" icon="layers" :href="route('partners.index', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('distributions.manage_partners') }}</x-hc.button></div>@endif
            </section>
            @if($chosen)@include('livewire.distributions.setup.targets')@endif
        @else
            <p class="distribution-next-step hc-hint">{{ __('distributions.save_before_partners') }}</p>
        @endif

        <footer class="distribution-editor-footer">
            <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;width:100%">
                @if($canManage && $editing && !$locked)
                    <x-hc.button icon="trash" variant="danger" wire:click="delete({{ $editing->id }})" wire:confirm="{{ __('distributions.confirm_delete') }}" wire:loading.attr="disabled">{{ __('distributions.delete') }}</x-hc.button>
                @endif
            </div>
        </footer>
    @endif
    <livewire:attachments.panel />
</div>
