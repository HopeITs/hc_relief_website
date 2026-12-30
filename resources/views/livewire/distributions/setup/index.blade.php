{{-- R17 (T15): distributions and the setup of one. Desktop Distribution_Form: name, program, date, then a payout scale (cash) or items (in kind), partners and slots. --}}
@php($ar = app()->getLocale() === 'ar')
@php($name = fn ($row, $a = 'name_ar', $e = 'name_en') => $ar ? $row->{$a} : ($row->{$e} ?: $row->{$a}))
@php($isCash = ($form['kind'] ?? 'cash') === 'cash')
@php($locked = (bool) ($editing->locked ?? false))
@php($onLists = $editing && $stage === 'lists')
@php($noBudgetYet = $open && !$editing && !filled($form['budget_id'] ?? null))
<div class="dist-screen">
    <header class="hc-page-head">
        <div>
            @if($open)<nav class="dist-back" aria-label="{{ __('distributions.navigation') }}"><x-hc.button variant="secondary" size="sm" wire:click="close">{{ __('distributions.back_to_all') }}</x-hc.button></nav>@endif
            <h1>{{ $open ? ($editing ? $editing->name : __('distributions.new_title')) : __('distributions.title') }}</h1><p>{{ __($open ? ($editing ? ($onLists ? 'distributions.lists_stage_intro' : 'distributions.editing_intro') : 'distributions.editor_intro') : 'distributions.intro') }}</p>
        </div>
        <div class="dist-actions">
            @if($open && $editing)<livewire:desk.follow :record="'d:'.$editing->id" :center="$centerId" :key="'follow-d-'.$editing->id"/>@endif
            @if($editing && $editing->kind === 'in_kind')<x-hc.button variant="secondary" icon="clipboard" :href="route('distributions.needs', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $editing->id])">{{ __('distributions.needs') }}</x-hc.button>@endif
            @if($canManage && !$open)<x-hc.button wire:click="create" icon="plus" wire:loading.attr="disabled">{{ __('distributions.new_title') }}</x-hc.button>@endif
        </div>
    </header>
    @if($open && $editing)<x-distributions.steps :steps="$steps[(int) $editing->id]"/>
    <x-distributions.next class="dist-next-bar" :next="$steps[(int) $editing->id]['next']" :button="$steps[(int) $editing->id]['next']['key'] !== 'setup' && ! $onLists" :does="$canManage"/>
    <div class="hc-stage-tabs" role="group" aria-label="{{ __('distributions.navigation') }}">
        @foreach(['setup', 'lists'] as $tab)<button type="button" class="hc-btn hc-btn-sm {{ ($onLists ? 'lists' : 'setup') === $tab ? 'hc-btn-primary' : 'hc-btn-secondary' }}" aria-pressed="{{ ($onLists ? 'lists' : 'setup') === $tab ? 'true' : 'false' }}" wire:click="show('{{ $tab }}')">{{ __('distributions.tab_'.$tab) }}</button>@endforeach
    </div>@endif
    @if(session('distributions_status') && !$open)<div class="dist-notice"><x-hc.alert type="success">{{ session('distributions_status') }}</x-hc.alert></div>@endif
    @error('record')<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror

    @if(!$open)
    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown" search="search" :placeholder="__('distributions.search_hint')" :max="60"/>
    @if($centers->count() > 1)
    <div class="hc-field dist-center"><label class="hc-label" for="dist-center">{{ __('distributions.center') }}</label>
        <select id="dist-center" class="hc-select" wire:model.live="centerId">
            @foreach($centers as $center)<option value="{{ $center->id }}">{{ $ar ? $center->name_ar : $center->name_en }}</option>@endforeach
        </select></div>
    @endif
    @php($funder = fn ($row) => $row->program_code ? ($ar ? $row->program_ar : ($row->program_en ?: $row->program_ar)) : '—')
    @php($month = fn ($row) => $row->distributed_on ? substr($row->distributed_on, 0, 7) : '—')
    @php($page = fn ($row) => route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $row->id]))
    <div class="dist-sections">
    <section aria-labelledby="dist-running">
        <header class="dist-head"><h2 id="dist-running">{{ __('distributions.running') }} ({{ number_format($rows->total()) }})</h2><p class="hc-hint">{{ __('distributions.running_hint') }}</p></header>
        <div class="dist-cards">
        @forelse($rows as $row)
            <article class="hc-card dist-card" wire:key="dist-{{ $row->id }}">
                <header>
                    <div><h3><a class="row-link" dir="auto" href="{{ $page($row) }}">{{ $row->name }}</a></h3>
                        <p class="hc-hint"><span class="ltr">{{ $month($row) }}</span> · {{ __('distributions.kinds.'.$row->kind) }} · <bdi>{{ $funder($row) }}</bdi> · {{ __('distributions.audiences.'.$row->audience) }}</p>
                        <p class="hc-hint">{{ __('distributions.basis') }}: @if($row->kind === 'cash')<bdi>{{ $row->scale_name ?: '—' }}</bdi>@if($row->exchange_rate) · <span class="ltr">{{ rtrim(rtrim($row->exchange_rate, '0'), '.') }}</span>@endif @else{{ trans_choice('distributions.items_count', $row->items_count, ['count' => $row->items_count]) }}@endif · {{ __('distributions.partners') }}: {{ number_format($row->partners_count) }}</p></div>
                    <x-attachments.button owner="distribution" :id="$row->id" :center="$centerId" :count="$attachmentCounts[$row->id] ?? 0" :name="$row->name" />
                </header>
                <x-distributions.stages :steps="$steps[(int) $row->id]"/>
                <x-distributions.next :next="$steps[(int) $row->id]['next']" :does="$canManage"><span class="sr-only">: {{ $row->name }}</span></x-distributions.next>
            </article>
        @empty
            <x-hc.card><x-hc.empty :title="__($finished->total() ? 'distributions.no_running' : 'distributions.empty')" icon="wallet">@if(! $finished->total()){{ __('distributions.empty_hint') }}@endif</x-hc.empty></x-hc.card>
        @endforelse
        </div>
        @if($rows->hasPages())<div class="dist-pages">{{ $rows->links() }}</div>@endif
    </section>

    @if($finished->total())
    <x-hc.card flush :title="__('distributions.finished').' ('.number_format($finished->total()).')'" :subtitle="__('distributions.finished_hint')">
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('distributions.finished') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('distributions.fields.name') }}</th><th scope="col">{{ __('distributions.fields.distributed_on') }}</th>
                    <th scope="col">{{ __('distributions.fields.kind') }}</th><th scope="col">{{ __('distributions.fields.program_id') }}</th>
                    <th scope="col">{{ __('distributions.basis') }}</th><th scope="col">{{ __('distributions.partners') }}</th>
                    <th scope="col">{{ __('distributions.received_of') }}</th><th scope="col">{{ __('distributions.missed') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('distributions.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @foreach($finished as $row)
                    @php($next = $steps[(int) $row->id]['next'])
                    <tr wire:key="done-{{ $row->id }}">
                        <td data-label="{{ __('distributions.fields.name') }}"><a class="row-link" dir="auto" href="{{ $page($row) }}">{{ $row->name }}</a>
                            @if($row->audience !== 'program_partners')<div class="hc-hint">{{ __('distributions.audiences.'.$row->audience) }}</div>@endif</td>
                        <td data-label="{{ __('distributions.fields.distributed_on') }}" class="ltr dist-nowrap">{{ $month($row) }}</td>
                        <td data-label="{{ __('distributions.fields.kind') }}">{{ __('distributions.kinds.'.$row->kind) }}</td>
                        <td data-label="{{ __('distributions.fields.program_id') }}">{{ $funder($row) }}</td>
                        <td data-label="{{ __('distributions.basis') }}">@if($row->kind === 'cash')<bdi>{{ $row->scale_name ?: '—' }}</bdi>@if($row->exchange_rate) <span class="muted ltr">· {{ rtrim(rtrim($row->exchange_rate, '0'), '.') }}</span>@endif
                            @else{{ trans_choice('distributions.items_count', $row->items_count, ['count' => $row->items_count]) }}@endif</td>
                        <td data-label="{{ __('distributions.partners') }}">{{ number_format($row->partners_count) }}</td>
                        <td data-label="{{ __('distributions.received_of') }}"><bdi class="dist-nowrap" dir="ltr">{{ number_format($next['received']) }} / {{ number_format($next['rows']) }}</bdi></td>
                        <td data-label="{{ __('distributions.missed') }}">@if($next['pending'])<x-hc.button variant="secondary" size="sm" icon="users" wire:click="openMissed({{ $row->id }})" :aria-label="__('distributions.missed_open', ['name' => $row->name]).' ('.number_format($next['pending']).')'">{{ number_format($next['pending']) }}</x-hc.button>@else 0 @endif</td>
                        <td class="full"><x-attachments.button owner="distribution" :id="$row->id" :center="$centerId" :count="$attachmentCounts[$row->id] ?? 0" :name="$row->name" /></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($finished->hasPages())<div class="dist-pages">{{ $finished->links() }}</div>@endif
    </x-hc.card>
    @endif
    </div>
    @if($missed)
    <x-hc.drawer id="missed-window" close="closeMissed" :title="__('distributions.missed_title', ['name' => $missedName])">
        <ul class="dist-missed">@forelse($missed as $m)
            <li wire:key="missed-{{ $m->id }}">
                <div><strong dir="auto">{{ $m->receiver ?: '—' }}</strong> @if($m->family_id && $canFamilies)<a class="ltr" href="{{ route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $m->family_id]) }}">{{ $m->code }}</a>@else<span class="ltr">{{ $m->code }}</span>@endif</div>
                <span class="hc-hint">{{ __('distributions.members') }}: {{ $m->members_count }} · <a href="{{ route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $m->list_id]) }}"><bdi>{{ $ar ? $m->list_ar : $m->list_en }}</bdi></a></span>
            </li>
        @empty<li>{{ __('distributions.missed_none') }}</li>@endforelse</ul>
        @if($missed->hasPages())<div class="dist-pages">{{ $missed->links() }}</div>@endif
    </x-hc.drawer>
    @endif
    @endif

    @if($editing && $laterMonths->isNotEmpty())<div class="dist-notice"><x-hc.alert type="warning">{{ __('distributions.later_month') }}
            <ul class="dist-later">@foreach($laterMonths as $later)<li><bdi>{{ $later->name }}</bdi> (<bdi dir="ltr">{{ $later->month }}</bdi>): {{ implode($ar ? '، ' : ', ', $ar ? $later->partners_ar : $later->partners_en) }}</li>@endforeach</ul></x-hc.alert></div>@endif
    @if($onLists)
    @if(session('distributions_status'))<div class="dist-notice"><x-hc.alert type="success">{{ session('distributions_status') }}</x-hc.alert></div>@endif
    @if($editing->audience !== 'open_event')<livewire:distributions.month-review :center="$centerId" :distribution="(int) $editing->id" :key="'review-'.$editing->id"/>@endif
    <livewire:distributions.list-board :center="$centerId" :distribution="(int) $editing->id" :key="'board-'.$editing->id"/>
    @elseif($open)
    <section class="hc-card dist-panel" aria-labelledby="distribution-settings-title">
        <div class="dist-panel-head">
            <div><h2 id="distribution-settings-title">{{ __('distributions.settings_title') }}</h2><p class="hc-hint">{{ __('distributions.settings_hint') }}</p></div>
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="editor-dist-center">{{ __('distributions.center') }}</label><select id="editor-dist-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $center)<option value="{{ $center->id }}">{{ $name($center) }}</option>@endforeach</select></div>@endif
            @if($editing)<x-attachments.button owner="distribution" :id="$editing->id" :center="$centerId" :count="$attachmentCounts[$editing->id] ?? 0" :name="$editing->name"/>@endif
        </div>
        @if(session('distributions_status'))<div class="dist-notice"><x-hc.alert type="success">{{ session('distributions_status') }}</x-hc.alert></div>@endif
        @error('locked')<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
        @error('record')<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
        @if($locked)<div class="dist-notice"><x-hc.alert type="warning">{{ __('distributions.locked_note') }}</x-hc.alert></div>@endif
        @if(!$editing && $budgets->isEmpty())
        <x-hc.empty :title="__('distributions.need_budget')" icon="wallet">{{ __($canBudget ? 'distributions.need_budget_hint' : 'distributions.need_budget_ask') }}</x-hc.empty>
        @if($canBudget)<div class="dist-empty-actions"><x-hc.button icon="plus" :href="route('budgets.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'new' => 1])">{{ __('budgets.new') }}</x-hc.button></div>@endif
        @else
        <form wire:submit="save" id="dist-form" class="dist-form">
            @php($budget = $budgets->firstWhere('id', (int) ($form['budget_id'] ?? 0)))
            @if($canBudget)
            <section class="dist-part" aria-labelledby="dist-part-1"><h3 id="dist-part-1">{{ __('distributions.part_budget') }}</h3>
            <x-hc.field :label="__('distributions.fields.budget_id')" for="dist-budget" :error="$errors->first('budget_id')" :hint="$editing ? null : __('distributions.budget_first')" :required="!$editing">
                <select id="dist-budget" class="hc-select" wire:model.live="form.budget_id" @disabled(!$canManage)>
                    @if(!($editing->budget_id ?? null))<option value="">{{ __($editing ? 'distributions.no_budget' : 'distributions.choose_budget') }}</option>@endif
                    @foreach($budgets as $b)<option value="{{ $b->id }}">{{ $b->name }} — {{ __('budgets.currencies.'.$b->currency) }}</option>@endforeach
                </select>
            </x-hc.field>
            @if($budgetLeft !== null && $budget)<p class="hc-hint">{{ __('distributions.budget_left', ['amount' => "\u{200E}".number_format($budgetLeft / 100, $budgetLeft % 100 === 0 ? 0 : 2), 'currency' => __('budgets.currencies.'.$budget->currency)]) }}</p>@endif
            </section>
            @endif
            @unless($noBudgetYet)
            <section class="dist-part" aria-labelledby="dist-part-2"><h3 id="dist-part-2">{{ __('distributions.part_basics') }}</h3>
            <x-hc.field :label="__('distributions.fields.name')" for="dist-name" :error="$errors->first('name')" required>
                <input id="dist-name" class="hc-input" dir="auto" wire:model="form.name" maxlength="60" required @disabled(!$canManage) aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
            </x-hc.field>
            <div class="dist-grid">
                <x-hc.field :label="__('distributions.fields.kind')" for="dist-form-kind" :error="$errors->first('kind')" required>
                    <select id="dist-form-kind" class="hc-select" wire:model.live="form.kind" @disabled(!$canManage || $locked || $editing || ($budget->kind ?? null))>
                        @foreach(['cash', 'in_kind'] as $k)<option value="{{ $k }}">{{ __('distributions.kinds.'.$k) }}</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('distributions.fields.program_id')" for="dist-form-program" :error="$errors->first('program_id')">
                    <select id="dist-form-program" class="hc-select" wire:model.live="form.program_id" @disabled(!$canManage || $locked || ($budget->program_id ?? null))>
                        <option value="">{{ __('distributions.no_program') }}</option>
                        @foreach($programs as $p)@if($p->is_active || (string) $p->id === (string) ($form['program_id'] ?? ''))<option value="{{ $p->id }}">{{ $name($p) }}</option>@endif @endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('distributions.fields.distributed_on')" for="dist-date" :error="$errors->first('distributed_on')" :required="!$editing">
                    <input id="dist-date" type="month" class="hc-input ltr" wire:model.live.blur="form.distributed_on" min="2000-01" max="2100-12" placeholder="YYYY-MM" @disabled(!$canManage)>
                </x-hc.field>
            </div>

            @if(!$editing && $laterMonths->isNotEmpty())<x-hc.alert type="warning">{{ __('distributions.later_month') }}
            <ul class="dist-later">@foreach($laterMonths as $later)<li><bdi>{{ $later->name }}</bdi> (<bdi dir="ltr">{{ $later->month }}</bdi>): {{ implode($ar ? '، ' : ', ', $ar ? $later->partners_ar : $later->partners_en) }}</li>@endforeach</ul></x-hc.alert>@endif
            </section>
            @php($audience = $form['audience'] ?? 'program_partners')
            @php($foreign = $budget && $budget->currency !== 'SYP')
            <section class="dist-part" aria-labelledby="dist-part-3"><h3 id="dist-part-3">{{ __('distributions.part_who') }}</h3>
            <div class="dist-grid">
                <x-hc.field :label="__('distributions.fields.audience')" for="dist-audience" :error="$errors->first('audience')" :hint="__('distributions.audience_hints.'.$audience)" required>
                    <select id="dist-audience" class="hc-select" wire:model.live="form.audience" @disabled(!$canManage || $locked)>
                        @foreach(\App\Services\Distributions\Setup\DistributionSetup::AUDIENCES as $a)<option value="{{ $a }}">{{ __('distributions.audiences.'.$a) }}</option>@endforeach
                    </select>
                </x-hc.field>
            </div>
            @if($editing && $audience !== $editing->audience)<x-hc.alert type="warning">{{ __('distributions.audience_change') }}</x-hc.alert>@endif
            @if(!$editing && in_array($audience, \App\Services\Distributions\Setup\DistributionSetup::PARTNER_AUDIENCES, true))
            <fieldset class="dist-choice">
                <legend class="hc-label">{{ __('distributions.choose_links') }}</legend>
                <div class="dist-checks">
                    @forelse($linkOptions as $l)
                    <label class="hc-check" wire:key="link-{{ $l->id }}">
                        <input type="checkbox" wire:model="form.links" value="{{ $l->id }}">
                        <span><span dir="auto">{{ $ar ? $l->name_ar : ($l->name_en ?: $l->name_ar) }}</span> <span class="muted">({{ __('distributions.link_families', ['count' => number_format($l->families)]) }})</span></span>
                    </label>
                    @empty
                    <p class="hc-hint">{{ __((int) ($form['program_id'] ?? 0) > 0 ? 'distributions.no_links' : 'distributions.choose_program_first') }}</p>
                    @endforelse
                </div>
            </fieldset>
            @endif
            </section>

            <section class="dist-part" aria-labelledby="dist-part-4"><h3 id="dist-part-4">{{ __('distributions.part_what') }}</h3>
            @if($isCash)
            <div class="dist-grid">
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
            @include('livewire.distributions.setup.contents')
            @if($canBudget && $budget)<div class="dist-grid">
                @if($canBudget)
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
            </div>@endif
            @endif
            </section>
            <section class="dist-part" aria-labelledby="dist-part-5"><h3 id="dist-part-5">{{ __('distributions.part_where') }}</h3>

            <div class="dist-grid">
                <x-hc.field :label="__('distributions.fields.city_id')" for="dist-city" :error="$errors->first('city_id')"><select id="dist-city" class="hc-select" wire:model="form.city_id" @disabled(!$canManage)>@foreach(DB::table('cities')->where('is_active', true)->orderBy('id')->get() as $city)<option value="{{ $city->id }}">{{ app()->getLocale() === 'ar' ? $city->name_ar : ($city->name_en ?: $city->name_ar) }}</option>@endforeach</select></x-hc.field>
                <x-hc.field :label="__('distributions.fields.location')" for="dist-location" :error="$errors->first('location')"><input id="dist-location" class="hc-input" dir="auto" maxlength="150" wire:model="form.location" @disabled(!$canManage)></x-hc.field>
            </div>
            <x-hc.field :label="__('distributions.fields.notes')" for="dist-notes" :error="$errors->first('notes')">
                <textarea id="dist-notes" class="hc-input hc-textarea" rows="3" dir="auto" wire:model="form.notes" maxlength="5000" @disabled(!$canManage)></textarea>
            </x-hc.field>
            </section>
            @endunless
        </form>
        @endif
        <div class="dist-actions dist-panel-foot">
            @if($canManage && !$noBudgetYet)<x-hc.button icon="check" type="submit" form="dist-form" wire:loading.attr="disabled">{{ __($editing ? 'distributions.save' : 'distributions.save_continue') }}</x-hc.button>@endif
            <x-hc.button variant="secondary" icon="x" wire:click="close">{{ __($canManage ? 'distributions.cancel' : 'distributions.close') }}</x-hc.button>
        </div>
    </section>

        @if($editing)
            <section class="hc-card dist-panel" id="distribution-partners" aria-labelledby="dist-partners-title">
                <h2 id="dist-partners-title">{{ __($byPartner ? 'distributions.partners_lists' : 'distributions.lists_section') }}</h2>
                <p class="hc-hint dist-lead">{{ __($byPartner ? 'distributions.partners_hint' : ($editing->audience === 'open_event' ? 'distributions.open_event_hint' : 'distributions.lists_hint')) }}</p>
                @error('partner')<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
                <ul class="dist-partners">
                    @forelse($editing->partners as $p)
                    <li wire:key="dp-{{ $p->id }}">
                        <div class="dist-partner">
                            <div><strong dir="auto">{{ $ar ? $p->name_ar : ($p->name_en ?: $p->name_ar) }}</strong> <span class="muted ltr">{{ $p->program_code }}</span>
                                @if($p->list_items)<div class="hc-hint">{{ __('distributions.list_started', ['count' => $p->list_items]) }}</div>@endif</div>
                            <div class="dist-actions">
                                <x-hc.badge :tone="$p->list_approved ? 'ok' : 'warn'">{{ __('payouts.state_'.($p->receipt_approved ? 'receipt_approved' : ($p->list_approved ? 'approved' : 'draft'))) }}</x-hc.badge>
                                <x-hc.button size="sm" icon="clipboard" :href="route('payouts.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $p->id])">{{ __('distributions.open_list') }}</x-hc.button>
                                <x-attachments.button owner="distribution" :id="$editing->id" :center="$centerId" :partner="$p->id" :name="$ar ? $p->name_ar : ($p->name_en ?: $p->name_ar)" />
                                @if($canManage && $p->removable && $editing->audience !== 'open_event')<x-hc.button icon="trash" variant="danger" size="sm" wire:click="removePartner({{ $p->id }})" wire:confirm="{{ $p->list_items ? __('distributions.confirm_remove_draft', ['count' => $p->list_items]) : __('distributions.confirm_remove_partner') }}" wire:loading.attr="disabled">{{ __('distributions.remove') }}</x-hc.button>@endif
                            </div>
                        </div>
                        <details class="dist-slots" open><summary>{{ __('distributions.appointments_count', ['count' => $p->slots->count()]) }}</summary>
                        <ul>
                            @foreach($p->slots as $slot)
                            <li wire:key="slot-{{ $slot->id }}">
                                <span><span class="ltr">{{ $slot->slot_date ? substr($slot->slot_date, 0, 10) : '' }}</span> {{ $slot->slot_time }}@if($slot->cancelled_at) <x-hc.badge tone="warn">{{ __('calendar.cancelled') }}</x-hc.badge>@endif</span>
                                @if($canManage)<x-hc.button icon="trash" variant="secondary" size="sm" wire:click="removeSlot({{ $p->id }}, {{ $slot->id }})" wire:confirm="{{ __('distributions.confirm_remove_slot') }}">{{ __('distributions.remove') }}</x-hc.button>@endif
                            </li>
                            @endforeach
                        </ul>
                        @if($canManage)
                        <div class="dist-line">
                            <x-hc.field :label="__('distributions.slot_date')" :for="'slot_date_'.$p->id" :error="$errors->first('slot_date')">
                                <input id="slot_date_{{ $p->id }}" type="date" class="hc-input ltr" wire:model="slotInputs.{{ $p->id }}.slot_date" min="2000-01-01" max="2100-12-31">
                            </x-hc.field>
                            <x-hc.field :label="__('distributions.slot_time')" :for="'slot_time_'.$p->id" :error="$errors->first('slot_time')">
                                <input id="slot_time_{{ $p->id }}" class="hc-input" dir="auto" wire:model="slotInputs.{{ $p->id }}.slot_time" maxlength="100" placeholder="{{ __('distributions.slot_time_hint') }}">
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
                <form wire:submit="addPartner" class="dist-line">
                    <x-hc.field :label="__('distributions.add_partner')" for="dist-partner" :error="$errors->first('partner_program_id')">
                        <select id="dist-partner" class="hc-select" wire:model="newPartner">
                            <option value="">{{ __('distributions.choose_partner') }}</option>
                            @foreach($available as $a)<option value="{{ $a->id }}">{{ $ar ? $a->name_ar : ($a->name_en ?: $a->name_ar) }} ({{ $a->program_code }})</option>@endforeach
                        </select>
                    </x-hc.field>
                    <x-hc.button type="submit" variant="secondary" icon="plus" wire:loading.attr="disabled">{{ __('distributions.add') }}</x-hc.button>
                </form>
                @elseif($canManage && $errors->has('partner_program_id'))<p class="hc-error" role="alert">{{ $errors->first('partner_program_id') }}</p>
                @endif
                @if($canManage && $byPartner && $missing->isNotEmpty())<div class="dist-line"><x-hc.button variant="secondary" size="sm" icon="plus" wire:click="addMissing" wire:loading.attr="disabled">{{ __('distributions.add_missing', ['count' => $missing->count()]) }}</x-hc.button></div>@endif
                @if($canManage && $byPartner && $available->isEmpty() && $editing->partners->isEmpty())<p class="hc-hint">{{ __('distributions.no_available_partners') }}</p>@endif
                @if($canPartners && $byPartner)<div class="dist-actions dist-panel-foot"><x-hc.button variant="secondary" icon="layers" :href="route('partners.index', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('distributions.manage_partners') }}</x-hc.button></div>@endif
            </section>
            @if($chosen)@include('livewire.distributions.setup.targets')@endif
        @else
            @unless($noBudgetYet)<p class="dist-after hc-hint">{{ __('distributions.save_before_partners') }}</p>@endunless
        @endif

        <footer class="dist-end">
                @if($canManage && $editing && !$locked)
                    <x-hc.button icon="trash" variant="danger" wire:click="delete({{ $editing->id }})" wire:confirm="{{ __('distributions.confirm_delete') }}" wire:loading.attr="disabled">{{ __('distributions.delete') }}</x-hc.button>
                @endif
        </footer>
    @endif
    <livewire:attachments.panel />
</div>
