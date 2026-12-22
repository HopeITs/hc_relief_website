<div class="visit-survey" x-data x-on:beforeunload.window="if ($wire.dirty) { $event.preventDefault(); $event.returnValue = '' }">
@php
    use App\Services\Visits\FamilySurvey as S;
    $ar = app()->getLocale() === 'ar';
    $label = fn ($r) => $r === null ? '—' : ($ar ? $r['name_ar'] : ($r['name_en'] ?: $r['name_ar']));
    $opts = function (string $table, $current) use ($lists, $label) {
        $out = [];
        foreach ($lists[$table] as $id => $r) {
            if ($r['is_active'] || (string) $id === (string) $current) {
                $out[$id] = $label($r).($r['is_active'] ? '' : ' · '.__('survey.inactive'));
            }
        }
        return $out;
    };
    $h = $data['household'] ?? [];
    $yn = fn ($v) => $v === null ? null : ($v ? __('survey.yes') : __('survey.no'));
    $retiredH = function (string $section) use ($h, $lists, $label, $yn) {
        $out = [];
        foreach (S::RETIRED[$section] ?? [] as $col => $kind) {
            $v = $h[$col] ?? null;
            if ($v === null || $v === '') { continue; }
            $out[__('survey.fields.'.$col)] = match (true) {
                $kind === 'bool' => $yn($v),
                str_starts_with($kind, 'list:') => $label($lists[substr($kind, 5)][$v] ?? null),
                $col === 'food_level' || $col === 'savings_status' => __('survey.options.'.$col.'.'.$v),
                default => $v,
            };
        }
        return $out;
    };
    $retiredSlots = function (string $section) use ($data, $lists, $label, $yn) {
        $out = [];
        foreach (S::SLOTS as $key => [, , , , $sec, $fields, $retired]) {
            if (! $retired || $sec !== $section || empty($data['slots'][$key])) { continue; }
            $s = $data['slots'][$key];
            $parts = array_filter([
                isset($s['is_received']) ? $yn($s['is_received']) : null,
                isset($s['aid_source_id']) ? $label($lists['aid_sources'][$s['aid_source_id']] ?? null) : null,
                isset($s['amount']) ? number_format((float) $s['amount']) : null,
                isset($s['aid_period_id']) ? $label($lists['aid_periods'][$s['aid_period_id']] ?? null) : null,
                $s['note'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');
            $out[__('survey.slots.'.$key)] = implode(' · ', $parts) ?: '—';
        }
        return $out;
    };
    $sections = array_values(array_filter(S::SECTIONS, fn ($s) => match ($s) {
        'devices' => $data['devices'] !== [], 'building' => $data['building'] !== [], 'expenses' => $retiredH('expenses') !== [] || $retiredSlots('expenses') !== [],
        default => true,
    }));
    $filled = function (string $s) {
        $vals = array_intersect_key($this->form['h'], S::FIELDS[$s] ?? []);
        foreach (S::SLOTS as $key => [, , , , $sec, , $retired]) { if (! $retired && $sec === $s) { $vals = [...$vals, ...array_values($this->form['s'][$key])]; } }
        if ($s === 'assets') { $vals[] = count($this->form['grids']['assets']) + count($this->form['grids']['vehicles']) ? 'x' : ''; }
        if ($s === 'income') { $vals[] = count($this->form['grids']['incomes']) ? 'x' : ''; }
        return array_filter($vals, fn ($v) => $v !== '' && $v !== null) !== [];
    };
    $common = ['compare' => $compare, 'editable' => $editable];
    // home-type questions: asked when the type calls for them, and never hiding an answer that is already there
    $homeType = (string) ($this->form['h']['home_type_id'] ?? '');
    $answered = fn (array $values) => array_filter($values, fn ($v) => $v !== null && $v !== '') !== [];
    $renting = $rules === null || in_array($homeType, $rules['rent'], true);
    $rentShown = $renting || $answered([$this->form['h']['home_description'], $this->form['h']['home_denomination_id'],
        ...array_values($this->form['s']['exp_6_home2']), ...array_values($this->form['s']['exp_6_12_home']), ...array_values($this->form['s']['aid_5_3_home'])]);
    $heirsShown = $rules === null || in_array($homeType, $rules['heirs'], true) || $answered([$this->form['h']['heirs_count']]);
@endphp

    @if(session('survey_status'))<div class="visit-notice" role="status"><x-hc.alert type="success">{{ session('survey_status') }}</x-hc.alert></div>@endif
    @if(session('survey_error'))<div class="visit-notice"><x-hc.alert type="danger">{{ session('survey_error') }}</x-hc.alert></div>@endif
    @if($draftAt)<div class="visit-notice"><x-hc.alert type="info">{{ __('survey.draft_restored', ['time' => $draftAt]) }} <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="discardDraft">{{ __('survey.draft_discard') }}</button></x-hc.alert></div>@endif
    @if(! $editable)<p class="visit-small" style="margin-block-end:14px">{{ $data['visit']['state'] !== 'done' ? __('survey.not_done') : __('survey.read_only') }}</p>@endif
    @if($previous)
    <div class="visit-notice"><x-hc.alert type="info"><p style="margin:0 0 8px">{{ __('survey.copy_hint') }}</p>
        <x-hc.button icon="copy" size="sm" variant="secondary" wire:click="copyPrevious">{{ __('survey.copy', ['name' => $previous->name ?: ($previous->visited_on ?? $previous->scheduled_on)]) }}</x-hc.button></x-hc.alert></div>
    @endif

    <div class="hc-guided survey-layout">
    @include('livewire.visits.survey.rail', ['prefix' => 'survey', 'steps' => array_combine($sections, array_map(fn ($s) => [__('survey.sections.'.$s), $filled($s)], $sections))])

    <div class="visit-sections hc-guided-form">
    @foreach($sections as $s)
    <x-hc.card :title="__('survey.sections.'.$s)" id="survey-{{ $s }}" class="survey-section">
        <div class="visit-grid">
        @switch($s)
        @case('housing')
            @include('livewire.visits.survey.select', $common + ['path' => 'h.home_type_id', 'label' => __('survey.fields.home_type_id'), 'options' => $opts('home_types', $this->form['h']['home_type_id'])])
            @include('livewire.visits.survey.input', $common + ['path' => 'h.rooms_count', 'label' => __('survey.fields.rooms_count'), 'type' => 'number', 'max' => 3])
            @if($heirsShown)
            @include('livewire.visits.survey.input', $common + ['path' => 'h.heirs_count', 'label' => __('survey.fields.heirs_count'), 'type' => 'number', 'max' => 3])
            @endif
            @if($rentShown)
            @foreach(['exp_6_home2', 'exp_6_12_home'] as $slot)
            <div class="survey-slot visit-wide"><h3>{{ __('survey.slots.'.$slot) }}</h3><div class="visit-grid">
                @include('livewire.visits.survey.input', $common + ['path' => "s.$slot.amount", 'label' => __('survey.fields.amount'), 'type' => 'decimal', 'max' => 18])
                @include('livewire.visits.survey.select', $common + ['path' => "s.$slot.frequency", 'label' => __('survey.fields.frequency'), 'options' => __('survey.options.frequency')])
            </div></div>
            @endforeach
            @include('livewire.visits.survey.input', $common + ['path' => 'h.home_description', 'label' => __('survey.fields.home_description'), 'max' => 150])
            @include('livewire.visits.survey.select', $common + ['path' => 'h.home_denomination_id', 'label' => __('survey.fields.home_denomination_id'), 'options' => $opts('denominations', $this->form['h']['home_denomination_id'])])
            <div class="survey-slot visit-wide"><h3>{{ __('survey.slots.aid_5_3_home') }}</h3><div class="visit-grid survey-3">
                @include('livewire.visits.survey.select', $common + ['path' => 's.aid_5_3_home.aid_source_id', 'label' => __('survey.fields.aid_source_id'), 'options' => $opts('aid_sources', $this->form['s']['aid_5_3_home']['aid_source_id'])])
                @include('livewire.visits.survey.input', $common + ['path' => 's.aid_5_3_home.amount', 'label' => __('survey.fields.amount'), 'type' => 'decimal', 'max' => 18])
                @include('livewire.visits.survey.select', $common + ['path' => 's.aid_5_3_home.aid_period_id', 'label' => __('survey.fields.aid_period_id'), 'options' => $opts('aid_periods', $this->form['s']['aid_5_3_home']['aid_period_id'])])
            </div></div>
            @endif
            @break
        @case('devices')
            <dl class="visit-details visit-wide">@foreach(S::DEVICES as $d)@if(isset($data['devices'][$d]))<div><dt>{{ __('survey.options.devices.'.$d) }}</dt><dd>{{ __('survey.options.device_state.'.$data['devices'][$d]) }}</dd></div>@endif @endforeach</dl>
            @break
        @case('building')
            <dl class="visit-details visit-wide">@foreach($data['building'] as $b)<div><dt>{{ $ar ? $b['condition_ar'] : ($b['condition_en'] ?: $b['condition_ar']) }}</dt><dd>{{ $ar ? ($b['state_ar'] ?? $b['raw_value']) : ($b['state_en'] ?: ($b['state_ar'] ?? $b['raw_value'])) }}</dd></div>@endforeach</dl>
            @break
        @case('furniture')
            @include('livewire.visits.survey.select', $common + ['path' => 'h.living_room_status_id', 'label' => __('survey.fields.living_room_status_id'), 'options' => $opts('living_room_statuses', $this->form['h']['living_room_status_id'])])
            @include('livewire.visits.survey.select', $common + ['path' => 'h.bed_status_id', 'label' => __('survey.fields.bed_status_id'), 'options' => $opts('bed_statuses', $this->form['h']['bed_status_id'])])
            @break
        @case('energy')
            @include('livewire.visits.survey.yesno', $common + ['path' => 'h.has_generator_subscription', 'label' => __('survey.fields.has_generator_subscription'), 'wide' => true])
            @if($this->form['h']['has_generator_subscription'] === '1')
            @include('livewire.visits.survey.input', $common + ['path' => 'h.generator_amps', 'label' => __('survey.fields.generator_amps'), 'type' => 'decimal', 'max' => 8])
            @include('livewire.visits.survey.input', $common + ['path' => 's.exp_7_home.amount', 'label' => __('survey.slots.exp_7_home'), 'type' => 'decimal', 'max' => 18])
            @endif
            @include('livewire.visits.survey.yesno', $common + ['path' => 'h.has_solar', 'label' => __('survey.fields.has_solar'), 'wide' => true])
            @if($this->form['h']['has_solar'] === '1')
            @include('livewire.visits.survey.input', $common + ['path' => 'h.solar_amps', 'label' => __('survey.fields.solar_amps'), 'type' => 'decimal', 'max' => 8])
            @endif
            @foreach(['aid_4' => 'has_generator_subscription', 'aid_16' => 'has_solar'] as $slot => $flag)
            @if($this->form['h'][$flag] === '1')
            <div class="survey-slot visit-wide"><h3>{{ __('survey.slots.'.$slot) }}</h3><div class="visit-grid">
                @include('livewire.visits.survey.yesno', $common + ['path' => "s.$slot.is_received", 'label' => __('survey.fields.is_received'), 'wide' => true])
                @include('livewire.visits.survey.select', $common + ['path' => "s.$slot.aid_source_id", 'label' => __('survey.fields.aid_source_id'), 'options' => $opts('aid_sources', $this->form['s'][$slot]['aid_source_id'])])
                @include('livewire.visits.survey.input', $common + ['path' => "s.$slot.amount", 'label' => __('survey.fields.amount'), 'type' => 'decimal', 'max' => 18])
                @include('livewire.visits.survey.select', $common + ['path' => "s.$slot.aid_period_id", 'label' => __('survey.fields.aid_period_id'), 'options' => $opts('aid_periods', $this->form['s'][$slot]['aid_period_id'])])
            </div></div>
            @endif
            @endforeach
            @include('livewire.visits.survey.yesno', $common + ['path' => 'h.has_led_battery', 'label' => __('survey.fields.has_led_battery')])
            @include('livewire.visits.survey.yesno', $common + ['path' => 'h.has_lithium_battery', 'label' => __('survey.fields.has_lithium_battery')])
            @break
        @case('assets')
            @foreach(['assets' => 'has_other_assets', 'vehicles' => 'has_car'] as $grid => $flag)
            @include('livewire.visits.survey.yesno', $common + ['path' => 'h.'.$flag, 'label' => __('survey.fields.'.$flag), 'wide' => true])
            @if($this->form['h'][$flag] === '1' || $this->form['grids'][$grid])
            @include('livewire.visits.survey.grid', $common + ['grid' => $grid, 'opts' => $opts, 'rows' => $data['grids'][$grid], 'yn' => $yn, 'rules' => $rules])
            @endif
            @endforeach
            @break
        @case('expenses')
            @break
        @case('income')
            @include('livewire.visits.survey.yesno', $common + ['path' => 'h.has_fixed_income', 'label' => __('survey.fields.has_fixed_income'), 'wide' => true])
            @if($this->form['h']['has_fixed_income'] === '1' || $this->form['grids']['incomes'])
            @include('livewire.visits.survey.grid', $common + ['grid' => 'incomes', 'opts' => $opts, 'rows' => $data['grids']['incomes'], 'yn' => $yn])
            @endif
            <div>
            @include('livewire.visits.survey.input', $common + ['path' => 'h.working_members_count', 'label' => __('survey.fields.working_members_count'), 'type' => 'number', 'max' => 3])
            @if($editable && $working > 0 && (string) $working !== $this->form['h']['working_members_count'])<p class="visit-small">{{ __('survey.suggest', ['count' => $working]) }} <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="useWorkingMembers">{{ __('survey.use') }}</button></p>@endif
            </div>
            @break
        @case('aids')
            <div class="survey-slot visit-wide"><h3>{{ __('survey.relatives') }}</h3><div class="visit-grid">
            @include('livewire.visits.survey.yesno', $common + ['path' => 'h.has_relatives_support', 'label' => __('survey.fields.has_relatives_support'), 'wide' => true])
            @if($this->form['h']['has_relatives_support'] === '1')
            @include('livewire.visits.survey.select', $common + ['path' => 'h.relatives_support_relation_id', 'label' => __('survey.fields.relatives_support_relation_id'), 'options' => $opts('relations', $this->form['h']['relatives_support_relation_id'])])
            @include('livewire.visits.survey.input', $common + ['path' => 'h.relatives_support_residence', 'label' => __('survey.fields.relatives_support_residence'), 'max' => 100])
            @include('livewire.visits.survey.input', $common + ['path' => 'h.relatives_support_amount', 'label' => __('survey.fields.relatives_support_amount'), 'type' => 'decimal', 'max' => 18])
            @include('livewire.visits.survey.select', $common + ['path' => 'h.relatives_support_period_id', 'label' => __('survey.fields.relatives_support_period_id'), 'options' => $opts('aid_periods', $this->form['h']['relatives_support_period_id'])])
            @endif
            </div></div>
            @break
        @case('notes')
            @include('livewire.visits.survey.input', $common + ['path' => 'h.family_note', 'label' => __('survey.fields.family_note'), 'type' => 'textarea', 'wide' => true])
            @break
        @endswitch
        @php($old = [...$retiredH($s), ...$retiredSlots($s)])
        @if($old)
        <div class="survey-retired visit-wide"><p class="visit-small"><x-hc.icon name="clock" :size="14"/> {{ __('survey.retired') }}</p>
            <dl class="visit-details">@foreach($old as $k => $v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endforeach</dl></div>
        @endif
        </div>
    </x-hc.card>
    @endforeach
    </div>
    </div>
    @if($editable)<div class="visit-footer" style="margin-block-start:20px"><x-hc.button icon="check" type="button" wire:click="save" wire:loading.attr="disabled">{{ __('survey.save') }}</x-hc.button></div>@endif
</div>
