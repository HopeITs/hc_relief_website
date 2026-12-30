{{-- R16 (schema v8): budgets. A list, one budget with its distributions, or the form. --}}
@php($ar = app()->getLocale() === 'ar')
@php($money = fn (int $cents) => number_format($cents / 100, $cents % 100 === 0 ? 0 : 2))
@php($currencyName = fn (string $c) => __('budgets.currencies.'.$c))
<div class="budget-screen">
    <header class="hc-page-head">
        <div>
            @if($budget || $editing)<nav class="budget-back" aria-label="{{ __('distributions.navigation') }}"><x-hc.button variant="secondary" size="sm" :href="route('budgets.index', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('budgets.back') }}</x-hc.button></nav>@endif
            @if(! $budget && ! $editing)<p class="hc-eyebrow">{{ __('hc.group_finance') }}</p>@endif
            <h1 dir="auto">{{ $budget ? $budget->name : __($editing ? 'budgets.new' : 'budgets.title') }}</h1>
            <p>@if($budget)<span dir="auto">{{ $budget->funder }}</span> @if($budget->kind)· {{ __('distributions.kinds.'.$budget->kind) }} @endif· {{ $currencyName($budget->currency) }} · <bdi dir="ltr" class="budget-period">{{ substr($budget->starts_on, 0, 10) }}{{ $budget->ends_on ? ' — '.substr($budget->ends_on, 0, 10) : '' }}</bdi>@else{{ __('budgets.intro') }}@endif</p>
        </div>
        <div class="budget-actions">
            @if($budget && !$editing)
                <livewire:desk.follow :record="'b:'.$budget->id" :center="$centerId" :key="'follow-b-'.$budget->id"/>
                @if($canManage)<x-hc.button icon="plus" :href="route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'new' => 1, 'budget' => $budget->id])">{{ __('distributions.new_title') }}</x-hc.button>@endif
                @if($canExport)
                    <x-hc.button variant="secondary" icon="download" :href="route('budgets.export', ['locale' => app()->getLocale(), 'center' => $centerId, 'budget' => $budget->id, 'format' => 'xlsx'])">{{ __('budgets.excel') }}</x-hc.button>
                    <x-hc.button variant="secondary" icon="printer" :href="route('budgets.export', ['locale' => app()->getLocale(), 'center' => $centerId, 'budget' => $budget->id, 'format' => 'pdf'])" target="_blank" rel="noopener">{{ __('budgets.print') }}</x-hc.button>
                @endif
                @if($canManage)<x-hc.button variant="secondary" wire:click="edit" icon="edit">{{ __('budgets.edit') }}</x-hc.button>@endif
            @elseif(!$editing && $canManage)
                <x-hc.button wire:click="create" icon="plus">{{ __('budgets.new') }}</x-hc.button>
            @endif
        </div>
    </header>
    @if(session('budgets_status'))<div class="budget-notice"><x-hc.alert type="success">{{ session('budgets_status') }}</x-hc.alert></div>@endif
    @foreach(['record', 'distribution'] as $key)
        @error($key)<div class="budget-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
    @endforeach

    @if($editing)
    <x-hc.card>
        <form wire:submit="save" class="budget-form">
            <x-entry.clashes :rows="$clashRows" :by="$clashBy"/>
            <x-hc.field :label="__('budgets.fields.name')" for="budget-name" :error="$errors->first('name')" required>
                <input id="budget-name" class="hc-input" dir="auto" wire:model="form.name" maxlength="100" required>
            </x-hc.field>
            <div class="budget-grid">
                <x-hc.field :label="__('budgets.fields.funder')" for="budget-program" :error="$errors->first('program_id')" required>
                    <select id="budget-program" class="hc-select" wire:model.live="form.program_id">
                        @foreach($programs as $p)@if($p->is_active || (string) $p->id === (string) ($form['program_id'] ?? ''))<option value="{{ $p->id }}">{{ $p->code }} — {{ $ar ? $p->name_ar : ($p->name_en ?: $p->name_ar) }}</option>@endif @endforeach
                        <option value="">{{ __('budgets.other_funder') }}</option>
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('budgets.fields.kind')" for="budget-kind" :error="$errors->first('kind')" required>
                    <select id="budget-kind" class="hc-select" wire:model.live="form.kind" required>
                        @if(blank($form['kind'] ?? null))<option value="">{{ __('budgets.choose_kind') }}</option>@endif
                        @foreach(\App\Services\Budgets\Budgets::KINDS as $k)<option value="{{ $k }}">{{ __('distributions.kinds.'.$k) }}</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('distributions.fields.city_id')" for="budget-city" :error="$errors->first('city_id')">
                    <select id="budget-city" class="hc-select" wire:model="form.city_id"><option value="">{{ __('budgets.all_cities') }}</option>@foreach(\App\Support\Cities::options() as $id => $city)<option value="{{ $id }}">{{ $city }}</option>@endforeach</select>
                </x-hc.field>
                @if(($form['kind'] ?? '') === 'cash')
                <x-hc.field :label="__('budgets.fields.payout_scale_id')" for="budget-scale" :error="$errors->first('payout_scale_id')" :hint="__('budgets.default_hint')">
                    <select id="budget-scale" class="hc-select" wire:model="form.payout_scale_id"><option value="">{{ __('budgets.no_default') }}</option>@foreach($scales as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                </x-hc.field>
                @elseif(($form['kind'] ?? '') === 'in_kind')
                <x-hc.field :label="__('budgets.fields.kit_id')" for="budget-kit" :error="$errors->first('kit_id')" :hint="__('budgets.default_hint')">
                    <select id="budget-kit" class="hc-select" wire:model="form.kit_id"><option value="">{{ __('budgets.no_default') }}</option>@foreach($kits as $k)<option value="{{ $k->id }}">{{ $k->name }}</option>@endforeach</select>
                </x-hc.field>
                @endif
            </div>
            @if(blank($form['program_id'] ?? null))
            <div class="budget-grid">
                <x-hc.field :label="__('budgets.fields.funder_partner')" for="budget-partner" :error="$errors->first('funder_partner_id')">
                    <select id="budget-partner" class="hc-select" wire:model="form.funder_partner_id">
                        <option value="">{{ __('budgets.no_partner') }}</option>
                        @foreach($funders as $f)<option value="{{ $f->id }}">{{ $ar ? $f->name_ar : ($f->name_en ?: $f->name_ar) }}</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('budgets.fields.funder_name')" for="budget-funder" :error="$errors->first('funder_name')" :hint="__('budgets.funder_hint')">
                    <input id="budget-funder" class="hc-input" dir="auto" wire:model="form.funder_name" maxlength="150">
                </x-hc.field>
            </div>
            @endif
            <div class="budget-grid">
                <x-hc.field :label="__('budgets.fields.amount')" for="budget-amount" :error="$errors->first('amount')" required>
                    <input id="budget-amount" class="hc-input ltr" inputmode="decimal" wire:model="form.amount" maxlength="18" required>
                </x-hc.field>
                <x-hc.field :label="__('budgets.fields.currency')" for="budget-currency" :error="$errors->first('currency')" required>
                    <select id="budget-currency" class="hc-select" wire:model="form.currency">
                        @foreach(\App\Services\Budgets\Budgets::CURRENCIES as $c)<option value="{{ $c }}">{{ $currencyName($c) }}</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('budgets.fields.starts_on')" for="budget-from" :error="$errors->first('starts_on')" required>
                    <input id="budget-from" type="date" class="hc-input ltr" wire:model="form.starts_on" required>
                </x-hc.field>
                <x-hc.field :label="__('budgets.fields.ends_on')" for="budget-to" :error="$errors->first('ends_on')">
                    <input id="budget-to" type="date" class="hc-input ltr" wire:model="form.ends_on">
                </x-hc.field>
            </div>
            <x-hc.field :label="__('budgets.fields.notes')" for="budget-notes" :error="$errors->first('notes')">
                <textarea id="budget-notes" class="hc-input" rows="3" dir="auto" wire:model="form.notes" maxlength="5000"></textarea>
            </x-hc.field>
            <div class="budget-actions">
                <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('budgets.save') }}</x-hc.button>
                <x-hc.button type="button" variant="secondary" icon="x" wire:click="cancel">{{ __('budgets.cancel') }}</x-hc.button>
            </div>
        </form>
    </x-hc.card>
    @elseif($budget)
    @if($budget->unallocated < 0)<div class="budget-notice"><x-hc.alert type="warning">{{ __('budgets.over', ['amount' => $money(-$budget->unallocated), 'currency' => $currencyName($budget->currency)]) }}</x-hc.alert></div>@endif
    @if($budget->issues)<div class="budget-notice"><x-hc.alert type="warning">{{ __('budgets.incomplete', ['count' => $budget->issues]) }}</x-hc.alert></div>@endif
    <div class="budget-sections">
    <x-hc.figures class="budget-figures">
        <x-hc.stat :label="__('budgets.fields.amount')" :value="$money($budget->amount_cents)" />
        <x-hc.stat :label="__('budgets.planned')" :value="$money($budget->planned)" :note="$budget->draft ? __('budgets.draft_note', ['amount' => $money($budget->draft)]) : null" />
        <x-hc.stat :label="__('budgets.delivered')" :value="$money($budget->delivered)" />
        <x-hc.stat :label="__('budgets.admin')" :value="$money($budget->admin)" />
        <x-hc.stat :label="__('budgets.remaining')" :value="$money($budget->remaining)" />
        <x-hc.stat :label="__('budgets.unallocated')" :value="$money($budget->unallocated)" />
    </x-hc.figures>
    <div class="budget-hints">
    <p class="hc-hint">{{ __('budgets.figures_hint') }}</p>
    @if($budget->city_id || $budget->scale_name || $budget->kit_name)<p>{{ __('distributions.fields.city_id') }}: {{ $budget->city_id ? ($ar ? $budget->city_ar : ($budget->city_en ?: $budget->city_ar)) : __('budgets.all_cities') }}@if($budget->scale_name) · {{ __('budgets.fields.payout_scale_id') }}: <bdi>{{ $budget->scale_name }}</bdi>@endif @if($budget->kit_name) · {{ __('budgets.fields.kit_id') }}: <bdi>{{ $budget->kit_name }}</bdi>@endif</p>@else<p>{{ __('distributions.fields.city_id') }}: {{ __('budgets.all_cities') }}</p>@endif
    @if($budget->limited)<p class="hc-hint">{{ __('scope.budget_left') }}</p>@endif
    @if($budget->notes)<p dir="auto" class="budget-notes">{{ $budget->notes }}</p>@endif
    </div>
    <x-hc.card flush :title="__('budgets.distributions')">
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('budgets.distributions') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('budgets.distribution') }}</th><th scope="col">{{ __('budgets.date') }}</th><th scope="col">{{ __('budgets.families') }}</th>
                    <th scope="col">{{ __('budgets.planned') }}</th><th scope="col">{{ __('budgets.delivered') }}</th><th scope="col">{{ __('budgets.admin') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('distributions.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($budget->distributions as $d)
                    <tr wire:key="bd-{{ $d->id }}">
                        <td data-label="{{ __('budgets.distribution') }}">
                            <a class="row-link" dir="auto" href="{{ route('distributions.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'distribution' => $d->id]) }}">{{ $d->name }}</a>
                            <div class="hc-hint">{{ __('distributions.audiences.'.$d->audience) }} · {{ __('distributions.kinds.'.$d->kind) }}</div>
                            @if($d->issue || $d->outside_period)<div class="budget-badges">@if($d->issue)<x-hc.badge tone="warn">{{ __('budgets.issues.'.$d->issue) }}</x-hc.badge>@endif @if($d->outside_period)<x-hc.badge tone="warn">{{ __('budgets.outside_period') }}</x-hc.badge>@endif</div>@endif
                        </td>
                        <td data-label="{{ __('budgets.date') }}" class="ltr budget-period">{{ $d->distributed_on ? substr($d->distributed_on, 0, 7) : '—' }}</td>
                        <td data-label="{{ __('budgets.families') }}">{{ number_format($d->families) }} <span class="hc-hint">{{ __('budgets.received_short', ['count' => number_format($d->received)]) }}</span></td>
                        <td data-label="{{ __('budgets.planned') }}" class="ltr">{{ $money($d->planned) }}</td>
                        <td data-label="{{ __('budgets.delivered') }}" class="ltr">{{ $money($d->delivered) }}</td>
                        <td data-label="{{ __('budgets.admin') }}" class="ltr">{{ $money($d->admin) }}</td>
                        <td class="full">@if($canManage)<x-hc.button variant="secondary" size="sm" icon="x" wire:click="unlink({{ $d->id }})" wire:confirm="{{ __('budgets.confirm_unlink') }}">{{ __('budgets.unlink') }}</x-hc.button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="full"><x-hc.empty :title="__('budgets.no_distributions')" icon="wallet">{{ __('budgets.no_distributions_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-hc.card>
    @if($canManage)
    <x-hc.card>
    <form wire:submit="link" class="budget-link">
        <x-hc.field :label="__('budgets.link_label')" for="budget-link">
            <select id="budget-link" class="hc-select" wire:model="distribution" required>
                <option value="">{{ __('budgets.choose_distribution') }}</option>
                @foreach($unlinked as $d)<option value="{{ $d->id }}">{{ $d->name }}{{ $d->distributed_on ? ' — '.substr($d->distributed_on, 0, 7) : '' }}</option>@endforeach
            </select>
        </x-hc.field>
        <x-hc.button type="submit" variant="secondary" icon="plus" wire:loading.attr="disabled">{{ __('budgets.link') }}</x-hc.button>
    </form>
    </x-hc.card>
    <div class="budget-end"><x-hc.button variant="danger" icon="trash" wire:click="delete" wire:confirm="{{ __('budgets.confirm_delete') }}">{{ __('budgets.delete') }}</x-hc.button></div>
    @endif
    </div>
    @else
    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown"/>
    @if($limited)<div class="budget-notice"><x-hc.alert type="info">{{ __('scope.budget_left') }}</x-hc.alert></div>@endif
    <x-hc.card flush>
            @if($centers->count() > 1)
        <div class="hc-toolbar">
            <div class="hc-field"><label class="hc-label" for="budget-center">{{ __('distributions.center') }}</label>
                <select id="budget-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $center)<option value="{{ $center->id }}">{{ $ar ? $center->name_ar : $center->name_en }}</option>@endforeach</select></div>
        </div>
            @endif
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('budgets.title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('budgets.fields.name') }}</th><th scope="col">{{ __('budgets.fields.funder') }}</th><th scope="col">{{ __('budgets.fields.period') }}</th>
                    <th scope="col">{{ __('budgets.fields.amount') }}</th><th scope="col">{{ __('budgets.planned') }}</th><th scope="col">{{ __('budgets.delivered') }}</th><th scope="col">{{ __('budgets.remaining') }}</th>
                </tr></thead>
                <tbody>
                @forelse($rows as $b)
                    <tr wire:key="b-{{ $b->id }}">
                        <td data-label="{{ __('budgets.fields.name') }}"><a class="row-link" dir="auto" href="{{ route('budgets.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'budget' => $b->id]) }}">{{ $b->name }}</a>
                            @if($b->unallocated < 0 || $b->issues)<div class="budget-badges">@if($b->unallocated < 0)<x-hc.badge tone="warn">{{ __('budgets.over_badge') }}</x-hc.badge>@endif @if($b->issues)<x-hc.badge tone="warn">{{ __('budgets.incomplete_badge') }}</x-hc.badge>@endif</div>@endif</td>
                        <td data-label="{{ __('budgets.fields.funder') }}"><span dir="auto">{{ $b->funder }}</span>@if($b->kind)<div class="hc-hint">{{ __('distributions.kinds.'.$b->kind) }}</div>@endif @if($b->city_id)<div class="hc-hint">{{ $ar ? $b->city_ar : ($b->city_en ?: $b->city_ar) }}</div>@endif</td>
                        <td data-label="{{ __('budgets.fields.period') }}" class="ltr"><span class="budget-period">{{ substr($b->starts_on, 0, 10) }}{{ $b->ends_on ? ' —' : '' }}</span> @if($b->ends_on)<span class="budget-period">{{ substr($b->ends_on, 0, 10) }}</span>@endif</td>
                        <td data-label="{{ __('budgets.fields.amount') }}"><span class="ltr">{{ $money($b->amount_cents) }}</span> <span class="hc-hint">{{ $currencyName($b->currency) }}</span></td>
                        <td data-label="{{ __('budgets.planned') }}" class="ltr">{{ $money($b->planned) }}</td>
                        <td data-label="{{ __('budgets.delivered') }}" class="ltr">{{ $money($b->delivered) }}</td>
                        <td data-label="{{ __('budgets.remaining') }}"><x-budgets.left :amount="$b->amount_cents" :remaining="$b->remaining"/></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="full"><x-hc.empty :title="__('budgets.empty')" icon="coins">{{ __('budgets.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-hc.card>
    @endif
</div>
