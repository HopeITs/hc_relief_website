{{-- R16: the funders, each with its budgets and partners. --}}
@php($ar = app()->getLocale() === 'ar')
@php($here = ['locale' => app()->getLocale(), 'center' => $centerId])
@php($name = fn ($r) => $ar ? $r->name_ar : ($r->name_en ?: $r->name_ar))
@php($money = fn (int $cents) => number_format($cents / 100, $cents % 100 === 0 ? 0 : 2))
<div class="budget-screen">
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_finance') }}</p><h1>{{ __('funders.title') }}</h1><p>{{ __('funders.intro') }}</p></div>
        <div class="budget-actions">
            @if($canManage)<x-hc.button icon="plus" wire:click="create" wire:loading.attr="disabled">{{ __('funders.new') }}</x-hc.button>@endif
        </div>
    </header>
    <ol class="funder-flow" aria-label="{{ __('funders.flow') }}">@foreach(__('funders.flow_steps') as $step)<li>{{ $step }}</li>@endforeach</ol>
    @if(session('funders_status') && ! $editing)<div class="budget-notice"><x-hc.alert type="success">{{ session('funders_status') }}</x-hc.alert></div>@endif
    @if($centers->count() > 1)
    <div class="hc-field budget-center"><label class="hc-label" for="funder-center">{{ __('distributions.center') }}</label>
        <select id="funder-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $center)<option value="{{ $center->id }}">{{ $name($center) }}</option>@endforeach</select></div>
    @endif

    <div class="budget-sections">
    @forelse($funders as $f)
    <section class="hc-card funder" wire:key="funder-{{ $f->id }}" aria-labelledby="funder-{{ $f->id }}">
        <header class="funder-head">
            @if($logo = \App\Services\Attachments\AttachmentStore::logoUrl('program', $f->id, $f->logo_path))<img src="{{ $logo }}" alt="" width="56" height="56" loading="lazy">@endif
            <div><h2 id="funder-{{ $f->id }}">{{ $f->code }} — <bdi>{{ $name($f) }}</bdi> @if(! $f->is_active)<x-hc.badge tone="warn">{{ __('funders.inactive') }}</x-hc.badge>@endif</h2>
                @if($f->funder_name && ! in_array($f->funder_name, [$name($f), $f->code], true))<p class="hc-hint"><bdi>{{ $f->funder_name }}</bdi></p>@endif</div>
            @if($canManage)<div class="budget-actions">
                <x-hc.button size="sm" variant="secondary" icon="edit" wire:click="edit({{ $f->id }})" wire:loading.attr="disabled">{{ __('funders.edit') }}<span class="sr-only">: {{ $f->code }}</span></x-hc.button>
                <x-attachments.button owner="program" :id="$f->id" :center="$centerId" :count="$f->files" :name="$f->code"/>
            </div>@endif
        </header>
        <div class="funder-body">
            @if($f->budgets !== null)
            <div>
                <h3>{{ __('funders.budgets') }}</h3>
                @if($f->current->isEmpty())<p class="muted">{{ __('funders.no_budgets') }}</p>@endif
                @if($f->current->count() > 1)
                <div class="funder-totals">@foreach($f->totals as $currency => $t)
                    <dl wire:key="ft-{{ $f->id }}-{{ $currency }}">@foreach(['amount' => __('budgets.fields.amount').' ('.__('budgets.currencies.'.$currency).')', 'delivered' => __('budgets.delivered'), 'remaining' => __('budgets.remaining')] as $key => $label)<div><dt>{{ $label }}</dt><dd><bdi dir="ltr">{{ $money($t[$key]) }}</bdi></dd></div>@endforeach</dl>
                @endforeach</div>
                @endif
                <ul class="funder-budgets">@foreach($f->current as $b)
                    <li wire:key="fb-{{ $b->id }}">
                        <div><a class="row-link" dir="auto" href="{{ route('budgets.index', $here + ['budget' => $b->id]) }}">{{ $b->name }}</a>
                            <p class="hc-hint">@if($b->kind){{ __('distributions.kinds.'.$b->kind) }} · @endif{{ $b->city_id ? ($ar ? $b->city_ar : ($b->city_en ?: $b->city_ar)) : __('budgets.all_cities') }} · {{ __('funders.of', ['amount' => $money($b->amount_cents)]) }}</p></div>
                        <x-budgets.left :amount="$b->amount_cents" :remaining="$b->remaining" :currency="$b->currency"/>
                    </li>
                @endforeach</ul>
                <div class="budget-actions">
                    @if($f->budgets->isNotEmpty())<x-hc.button size="sm" variant="secondary" icon="coins" :href="route('budgets.index', $here + ['program' => [$f->id]])">{{ __('funders.all_budgets', ['count' => $f->budgets->count()]) }}</x-hc.button>@endif
                    @if($canBudget && $f->is_active)<x-hc.button size="sm" variant="secondary" icon="plus" :href="route('budgets.index', $here + ['program' => [$f->id], 'new' => 1])">{{ __('funders.new_budget') }}</x-hc.button>@endif
                </div>
            </div>
            @endif
            @if($f->partners !== null)
            <div>
                <h3>{{ __('funders.partners', ['count' => $f->partners->count()]) }}</h3>
                @if($f->partners->isEmpty())<p class="muted">{{ __('funders.no_partners') }}</p>
                @else
                @if($many = $f->partners->count() > 8)<details class="funder-partners"><summary>{{ __('funders.show_partners') }} <x-hc.icon name="chevron" :size="16"/></summary>@else<div class="funder-partners">@endif
                    <ul>@foreach($f->partners as $p)<li><bdi>{{ $name($p) }}</bdi></li>@endforeach</ul>
                @if($many)</details>@else</div>@endif
                @endif
                <div class="budget-actions"><x-hc.button size="sm" variant="secondary" icon="users" :href="route('partners.index', $here + ['program' => [$f->id]])">{{ __('funders.open_partners') }}</x-hc.button></div>
            </div>
            @endif
        </div>
    </section>
    @empty
    <x-hc.card><x-hc.empty :title="__('funders.empty')" icon="layers">{{ __('funders.empty_hint') }}</x-hc.empty></x-hc.card>
    @endforelse
    @if($others->isNotEmpty())
    <x-hc.card :title="__('funders.others')" :subtitle="__('funders.others_hint')">
        <ul class="funder-budgets">@foreach($others as $b)
            <li wire:key="fo-{{ $b->id }}">
                <div><a class="row-link" dir="auto" href="{{ route('budgets.index', $here + ['budget' => $b->id]) }}">{{ $b->name }}</a><p class="hc-hint"><bdi>{{ $b->funder }}</bdi> · {{ __('funders.of', ['amount' => $money($b->amount_cents)]) }}</p></div>
                <x-budgets.left :amount="$b->amount_cents" :remaining="$b->remaining" :currency="$b->currency"/>
            </li>
        @endforeach</ul>
    </x-hc.card>
    @endif
    </div>

    @if($editing)
    <x-hc.drawer id="funder-window" :title="__($editingId ? 'funders.edit_title' : 'funders.new')">
        @if(session('funders_status'))<div class="budget-notice"><x-hc.alert type="success">{{ session('funders_status') }}</x-hc.alert></div>@endif
        @error('record')<div class="budget-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
        <form wire:submit="save" id="funder-form" class="budget-form">
            <x-hc.field :label="__('lookups.fields.code')" for="funder-code" :error="$errors->first('code')" :hint="__('funders.code_hint')" required><input id="funder-code" class="hc-input" dir="ltr" maxlength="20" wire:model="form.code" required></x-hc.field>
            <x-hc.field :label="__('lookups.fields.name_ar')" for="funder-ar" :error="$errors->first('name_ar')" required><input id="funder-ar" class="hc-input" dir="rtl" maxlength="150" wire:model="form.name_ar" required></x-hc.field>
            <x-hc.field :label="__('lookups.fields.name_en')" for="funder-en" :error="$errors->first('name_en')"><input id="funder-en" class="hc-input" dir="ltr" maxlength="150" wire:model="form.name_en"></x-hc.field>
            <x-hc.field :label="__('lookups.fields.funder_name')" for="funder-full" :error="$errors->first('funder_name')"><input id="funder-full" class="hc-input" dir="auto" maxlength="150" wire:model="form.funder_name"></x-hc.field>
            <x-hc.field :label="__('lookups.fields.sort_order')" for="funder-order" :error="$errors->first('sort_order')"><input id="funder-order" type="number" min="0" step="1" class="hc-input ltr" wire:model="form.sort_order"></x-hc.field>
            <label class="hc-check"><input type="checkbox" wire:model="form.is_active"><span>{{ __('funders.active_label') }}</span></label>
        </form>
        <div class="funder-logo">
            @if($editingId)<livewire:attachments.logo owner="program" :owner-id="$editingId" :center-id="$centerId" :key="'funder-logo-'.$editingId"/>
            @else<p class="hc-hint">{{ __('funders.logo_after') }}</p>@endif
        </div>
        <x-slot:footer><div class="setup-foot">
            <div class="budget-actions"><x-hc.button type="submit" form="funder-form" icon="check" wire:loading.attr="disabled">{{ __('funders.save') }}</x-hc.button><x-hc.button variant="secondary" icon="x" wire:click="close">{{ __('funders.cancel') }}</x-hc.button></div>
            @if($editingId)<x-hc.button variant="danger" icon="trash" wire:click="delete" wire:confirm="{{ __('funders.confirm_delete') }}">{{ __('funders.delete') }}</x-hc.button>@endif
        </div></x-slot:footer>
    </x-hc.drawer>
    @endif
    <livewire:attachments.panel/>
</div>
