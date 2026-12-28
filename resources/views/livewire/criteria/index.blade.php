{{-- T21: eligibility criteria. Field templates are fixed in code; staff edit the operator and values. The check box explains one family's result. --}}
@php($ar = app()->getLocale() === 'ar')
@php($label = fn ($c) => $ar ? $c->name_ar : ($c->name_en ?: $c->name_ar))
@php($describe = function ($k) use ($fields) {
    $v = $k->value;
    $opts = $fields[$k->field]['options'] ?? [];
    $show = fn ($x) => $opts[(string) $x] ?? $x;
    $value = is_array($v) ? ($k->operator === 'between' ? $v[0].' – '.$v[1] : implode('، ', array_map($show, $v))) : ($v === null ? '' : $show($v));
    return __('eligibility.fields.'.$k->field).' '.__('eligibility.operators.'.$k->operator).($value === '' ? '' : ' '.$value);
})
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('eligibility.title') }}</h1><p>{{ __('eligibility.intro') }}</p></div>
        <div><x-hc.button icon="plus" wire:click="create">{{ __('eligibility.create') }}</x-hc.button></div>
    </header>
    @if(session('criteria_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('criteria_status') }}</x-hc.alert></div>@endif

    @if($open)
    <x-hc.card style="margin-block-end:16px">
        <h2 style="margin-block-end:12px">{{ $editing ? __('eligibility.edit') : __('eligibility.create') }}</h2>
        <form wire:submit="save">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:12px">
                <x-hc.field :label="__('eligibility.name_ar')" for="name_ar" :required="true"><input id="name_ar" class="hc-input" dir="auto" wire:model="form.name_ar" maxlength="255"></x-hc.field>
                <x-hc.field :label="__('eligibility.name_en')" for="name_en"><input id="name_en" class="hc-input" dir="ltr" wire:model="form.name_en" maxlength="255"></x-hc.field>
                <x-hc.field :label="__('eligibility.valid_from')" for="valid_from" :required="true"><input id="valid_from" class="hc-input" type="date" wire:model="form.valid_from"></x-hc.field>
                <x-hc.field :label="__('eligibility.valid_to')" for="valid_to" :required="true"><input id="valid_to" class="hc-input" type="date" wire:model="form.valid_to"></x-hc.field>
                <x-hc.field :label="__('eligibility.program')" for="program_id"><select id="program_id" class="hc-select" wire:model="form.program_id"><option value="">{{ __('eligibility.all_programs') }}</option>@foreach($programs as $p)<option value="{{ $p->id }}">{{ $p->code }} — {{ $ar ? $p->name_ar : ($p->name_en ?: $p->name_ar) }}</option>@endforeach</select></x-hc.field>
                <x-hc.field :label="__('eligibility.sort_order')" for="sort_order"><input id="sort_order" class="hc-input" type="number" wire:model="form.sort_order"></x-hc.field>
                <label style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding-block-start:24px"><input type="checkbox" wire:model="form.is_active"> {{ __('eligibility.active') }}</label>
            </div>

            <h3 style="margin-block:16px 8px">{{ __('eligibility.conditions') }}</h3>
            <p class="muted">{{ __('eligibility.conditions_hint') }}</p>
            @error('conditions')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
            @foreach($conditions as $i => $c)
            @php($f = $fields[$c['field']] ?? null)
            <div wire:key="cond-{{ $i }}" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;padding:12px;margin-block-end:8px;border:1px solid var(--line);border-radius:8px">
                <div class="hc-field"><label class="hc-label" for="f-{{ $i }}">{{ __('eligibility.field') }}</label>
                    <select id="f-{{ $i }}" class="hc-select" wire:model.live="conditions.{{ $i }}.field">@foreach($fields as $key => $_)<option value="{{ $key }}">{{ __('eligibility.fields.'.$key) }}</option>@endforeach</select></div>
                <div class="hc-field"><label class="hc-label" for="o-{{ $i }}">{{ __('eligibility.operator') }}</label>
                    <select id="o-{{ $i }}" class="hc-select" wire:model.live="conditions.{{ $i }}.operator">@foreach($f['operators'] ?? [] as $op)<option value="{{ $op }}">{{ __('eligibility.operators.'.$op) }}</option>@endforeach</select></div>
                @if(! in_array($c['operator'], ['is_true', 'is_false'], true))
                <div class="hc-field"><span class="hc-label">{{ __('eligibility.value') }}</span>
                    @if($c['operator'] === 'between')
                        <span style="display:flex;flex-wrap:wrap;gap:6px"><input class="hc-input" type="number" style="inline-size:90px" aria-label="{{ __('eligibility.from') }}" wire:model="conditions.{{ $i }}.value.0"><input class="hc-input" type="number" style="inline-size:90px" aria-label="{{ __('eligibility.to') }}" wire:model="conditions.{{ $i }}.value.1"></span>
                    @elseif(in_array($c['operator'], ['in', 'not_in'], true))
                        <span style="display:flex;flex-wrap:wrap;gap:10px">@foreach($f['options'] as $ov => $ol)<label style="display:flex;flex-wrap:wrap;gap:4px;align-items:center"><input type="checkbox" value="{{ $ov }}" wire:model="conditions.{{ $i }}.value"> {{ $ol }}</label>@endforeach</span>
                    @elseif(in_array($f['type'] ?? '', ['enum', 'lookup'], true))
                        <select class="hc-select" aria-label="{{ __('eligibility.value') }}" wire:model="conditions.{{ $i }}.value"><option value="">{{ __('eligibility.choose') }}</option>@foreach($f['options'] as $ov => $ol)<option value="{{ $ov }}">{{ $ol }}</option>@endforeach</select>
                    @else
                        <input class="hc-input" type="number" step="any" aria-label="{{ __('eligibility.value') }}" wire:model="conditions.{{ $i }}.value">
                    @endif
                </div>
                @endif
                <label style="display:flex;flex-wrap:wrap;gap:6px;align-items:center"><input type="checkbox" wire:model="conditions.{{ $i }}.is_exclusion"> {{ __('eligibility.exclusion') }}</label>
                <div class="hc-field" style="flex:1;min-inline-size:160px"><label class="hc-label" for="n-{{ $i }}">{{ __('eligibility.note') }}</label><input id="n-{{ $i }}" class="hc-input" dir="auto" maxlength="255" wire:model="conditions.{{ $i }}.note"></div>
                <x-hc.button variant="secondary" size="sm" icon="x" wire:click="removeCondition({{ $i }})" :aria-label="__('eligibility.remove_condition')">{{ __('eligibility.remove_condition') }}</x-hc.button>
                @error('conditions.'.$i.'.value')<p class="hc-error" role="alert" style="inline-size:100%">{{ $message }}</p>@enderror
            </div>
            @endforeach
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-block-start:12px">
                <x-hc.button variant="secondary" icon="plus" wire:click="addCondition">{{ __('eligibility.add_condition') }}</x-hc.button>
                <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('eligibility.save') }}</x-hc.button>
                <x-hc.button icon="x" variant="secondary" wire:click="cancel">{{ __('eligibility.cancel') }}</x-hc.button>
            </div>
        </form>
    </x-hc.card>
    @endif

    @if($currentYear !== null)
    <x-hc.card style="margin-block-end:16px">
        <h2 style="margin-block-end:4px">{{ __('eligibility.current', ['year' => $currentYear]) }}</h2>
        <p class="muted">{{ __('eligibility.current_hint') }}</p>
        <p style="margin-block:12px">@if($matches === null)<span class="muted" role="status" wire:init="countFamilies">{{ __('eligibility.counting') }}</span>@else<strong class="num" style="font-size:1.75rem">{{ number_format(array_sum($matches)) }}</strong> {{ __('eligibility.families_matching') }}@endif</p>
        @if($canFamilies && $matches !== null && array_sum($matches) > 0)<x-hc.button icon="eye" :href="route('families.index', ['locale' => app()->getLocale(), 'filters' => ['eligibility' => 'inside']])">{{ __('eligibility.show_families') }}</x-hc.button>@endif
    </x-hc.card>
    @endif

    @forelse($criteria->groupBy('year') as $year => $group)
    <h2 style="margin-block:16px 8px">{{ $year }}</h2>
    @foreach($group as $c)
    <x-hc.card style="margin-block-end:10px" wire:key="crit-{{ $c->id }}">
        <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:center">
            <div><strong dir="auto">{{ $label($c) }}</strong>
                <span class="muted num">{{ $c->valid_from }} → {{ $c->valid_to }}</span>
                @php($inUse = app(\App\Services\Eligibility\EligibilityEvaluator::class)->isInForce($c))
                <x-hc.badge :tone="$inUse ? 'ok' : null">{{ __($inUse ? 'eligibility.in_use' : ($c->is_active ? 'eligibility.older_year' : 'eligibility.inactive')) }}</x-hc.badge>
                @if($inUse && $canFamilies)<a class="row-link" href="{{ route('families.index', ['locale' => app()->getLocale(), 'filters' => ['eligibility' => 'c'.$c->id]]) }}">{{ $matches === null ? __('eligibility.show_families') : __('eligibility.families_count', ['count' => $matches[$c->id] ?? 0]) }}</a>@endif
                @if($c->program_code)<x-hc.badge>{{ $c->program_code }}</x-hc.badge>@endif</div>
            <div style="display:flex;flex-wrap:wrap;gap:6px">
                <x-hc.button variant="secondary" size="sm" icon="edit" wire:click="edit({{ $c->id }})">{{ __('eligibility.edit') }}</x-hc.button>
                <x-hc.button variant="secondary" size="sm" wire:click="toggle({{ $c->id }})">{{ __($c->is_active ? 'eligibility.deactivate' : 'eligibility.activate') }}</x-hc.button>
                <x-hc.button variant="secondary" size="sm" icon="x" wire:click="remove({{ $c->id }})" wire:confirm="{{ __('eligibility.delete_confirm') }}">{{ __('eligibility.delete') }}</x-hc.button>
            </div>
        </div>
        <ul style="margin-block-start:8px;padding-inline-start:20px">
            @foreach($c->conditions as $k)<li>{{ $describe($k) }}@if($k->is_exclusion) <x-hc.badge tone="danger">{{ __('eligibility.exclusion') }}</x-hc.badge>@endif @if($k->note)<span class="muted" dir="auto">— {{ $k->note }}</span>@endif</li>@endforeach
        </ul>
    </x-hc.card>
    @endforeach
    @empty
    <x-hc.card><x-hc.empty :title="__('eligibility.empty')" icon="shield">{{ __('eligibility.empty_hint') }}</x-hc.empty></x-hc.card>
    @endforelse

    <x-hc.card style="margin-block-start:16px">
        <h2 style="margin-block-end:8px">{{ __('eligibility.check_title') }}</h2>
        <p class="muted">{{ __('eligibility.check_hint') }}</p>
        <form wire:submit="runCheck" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="chk-center">{{ __('eligibility.center') }}</label><select id="chk-center" class="hc-select" wire:model="checkCenter">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : $c->name_en }}</option>@endforeach</select></div>@endif
            <x-hc.field :label="__('eligibility.family_code')" for="checkCode"><input id="checkCode" class="hc-input" wire:model="checkCode" maxlength="10" dir="ltr"></x-hc.field>
            <x-hc.button type="submit" icon="search">{{ __('eligibility.check') }}</x-hc.button>
        </form>
        @if($check)
        <div style="margin-block-start:12px">
            <x-hc.badge :tone="$check['eligible'] ? 'ok' : 'warn'">{{ __($check['eligible'] ? 'eligibility.inside' : 'eligibility.outside') }}</x-hc.badge>
            <strong>{{ $check['code'] }}</strong>
            @if($check['facts']['visit_id'] === null)<p class="muted">{{ __('eligibility.no_visit') }}</p>@endif
            @foreach($check['rows'] as $r)
            <p style="margin-block-start:8px"><strong dir="auto">{{ $label($r['criterion']) }}</strong> — {{ __($r['match']['ok'] ? 'eligibility.matches' : 'eligibility.no_match') }}</p>
            @if(! $r['match']['ok'])<ul style="padding-inline-start:20px">
                @foreach($r['match']['failed'] as $k)<li>{{ __('eligibility.failed') }}: {{ $describe($k) }}</li>@endforeach
                @foreach($r['match']['excluded'] as $k)<li>{{ __('eligibility.excluded_by') }}: {{ $describe($k) }}</li>@endforeach
            </ul>@endif
            @endforeach
        </div>
        @endif
    </x-hc.card>
</div>
