{{-- The questions of one member of an M&E visit, by section: $form the answers, $root where they are bound, $sex and $who the member; $rail false leaves the progress rail out. --}}
@php
    use App\Services\Visits\PersonSurvey as P;
    $ar = app()->getLocale() === 'ar';
    $label = fn ($r) => $r === null ? '—' : ($ar ? $r['name_ar'] : ($r['name_en'] ?: $r['name_ar']));
    $opts = function (string $table, $current) use ($lists, $label) {
        $out = [];
        foreach ($lists[$table] as $id => $r) {
            if ($r['is_active'] || (string) $id === (string) $current) { $out[$id] = $label($r).($r['is_active'] ? '' : ' · '.__('survey.inactive')); }
        }
        return $out;
    };
    $common = ['compare' => $compare, 'editable' => $editable];
    $f = $form;
    $filled = function (string $s) use ($f) {
        if ($f === []) { return false; }
        $vals = array_values(array_intersect_key($f['r'], P::FIELDS[$s] ?? []));
        foreach (P::SLOTS as $key => [, , $sec]) { if ($sec === $s) { $vals = [...$vals, ...array_values($f['s'][$key])]; } }
        if (isset(P::GRIDS[$s === 'health' ? 'diseases' : $s])) { $vals[] = count($f['grids'][$s === 'health' ? 'diseases' : $s]) ? 'x' : ''; }
        if ($s === 'needs') { $vals[] = in_array(true, $f['needs'], true) ? 'x' : ''; }
        return array_filter($vals, fn ($v) => $v !== '' && $v !== null) !== [];
    };
    // military service is asked of men only (as on the desktop); an answer already given stays visible
    $female = $sex === 'female';
    $sections = array_values(array_filter(P::SECTIONS, fn ($s) => $s !== 'military' || ! $female || $filled('military')));
@endphp
    <div @class(['hc-guided survey-layout' => $rail ?? true])>
    @includeWhen($rail ?? true, 'livewire.visits.survey.rail', ['prefix' => 'person', 'steps' => array_combine($sections, array_map(fn ($s) => [__('survey.person.sections.'.$s), $filled($s)], $sections))])

    <div class="visit-sections hc-guided-form" wire:key="person-form-{{ $who }}">
    @foreach($sections as $s)
    <x-hc.card :title="__('survey.person.sections.'.$s)" id="{{ $idp ?? 'person' }}-{{ $s }}" class="survey-section">
        <div class="visit-grid">
        @switch($s)
        @case('health')
            @include('livewire.visits.survey.yesno', $common + ['path' => 'r.has_disease', 'label' => __('survey.person.fields.has_disease'), 'wide' => true])
            @if($f['r']['has_disease'] === '1' || $f['grids']['diseases'])
                @include('livewire.visits.survey.person-grid', $common + ['grid' => 'diseases', 'opts' => $opts])
            @endif
            @include('livewire.visits.survey.yesno', $common + ['path' => 'r.has_chronic_medicine', 'label' => __('survey.person.fields.has_chronic_medicine'), 'wide' => true])
            <h3 class="visit-wide survey-sub">{{ __('survey.person.expenses') }}</h3>
            @foreach(['exp_9', 'exp_4', 'exp_5', 'exp_24'] as $k)
                @include('livewire.visits.survey.slot', $common + ['base' => 's.'.$k, 'fields' => P::SLOTS[$k][3], 'title' => __('survey.person.slots.'.$k), 'opts' => $opts])
            @endforeach
            <h3 class="visit-wide survey-sub">{{ __('survey.person.aids') }}</h3>
            @include('livewire.visits.survey.yesno', $common + ['path' => 'r.receives_medicine_aid', 'label' => __('survey.person.fields.receives_medicine_aid'), 'wide' => true])
            @if($f['r']['receives_medicine_aid'] === '1' || array_filter($f['s']['aid_21'], fn ($v) => $v !== '' && $v !== null))
                @include('livewire.visits.survey.slot', $common + ['base' => 's.aid_21', 'fields' => P::SLOTS['aid_21'][3], 'title' => __('survey.person.slots.aid_21'), 'opts' => $opts])
            @endif
            @foreach(['aid_1', 'aid_13', 'aid_6', 'aid_8'] as $k)
                @include('livewire.visits.survey.slot', $common + ['base' => 's.'.$k, 'fields' => P::SLOTS[$k][3], 'title' => __('survey.person.slots.'.$k), 'opts' => $opts])
            @endforeach
            <h3 class="visit-wide survey-sub">{{ __('survey.person.operation') }}</h3>
            @include('livewire.visits.survey.input', $common + ['path' => 'r.operation_name', 'label' => __('survey.person.fields.operation_name'), 'max' => 150])
            @include('livewire.visits.survey.input', $common + ['path' => 'r.operation_cost', 'label' => __('survey.person.fields.operation_cost'), 'type' => 'decimal', 'max' => 18])
            @include('livewire.visits.survey.input', $common + ['path' => 'r.operation_supplies', 'label' => __('survey.person.fields.operation_supplies'), 'max' => 150])
            @include('livewire.visits.survey.input', $common + ['path' => 'r.operation_supplies_cost', 'label' => __('survey.person.fields.operation_supplies_cost'), 'type' => 'decimal', 'max' => 18])
            @break
        @case('work')
            @include('livewire.visits.survey.yesno', $common + ['path' => 'r.has_work', 'label' => __('survey.person.fields.has_work'), 'wide' => true])
            @if($f['r']['has_work'] === '1' || $f['grids']['work'])
                @include('livewire.visits.survey.person-grid', $common + ['grid' => 'work', 'opts' => $opts])
            @endif
            @break
        @case('microprojects')
            @include('livewire.visits.survey.yesno', $common + ['path' => 'r.has_microproject', 'label' => __('survey.person.fields.has_microproject'), 'wide' => true])
            @if($f['r']['has_microproject'] === '1' || $f['grids']['microprojects'])
                @include('livewire.visits.survey.person-grid', $common + ['grid' => 'microprojects', 'opts' => $opts])
            @endif
            @break
        @case('military')
            @include('livewire.visits.survey.slot', $common + ['base' => 's.aid_10', 'fields' => P::SLOTS['aid_10'][3], 'title' => __('survey.person.slots.aid_10'), 'opts' => $opts])
            @break
        @case('education')
            @include('livewire.visits.survey.yesno', $common + ['path' => 'r.is_student', 'label' => __('survey.person.fields.is_student'), 'wide' => true])
            @if($f['r']['is_student'] === '1' || array_filter(array_merge($f['s']['exp_8'], $f['s']['exp_2'], $f['s']['aid_2'], $f['s']['aid_23']), fn ($v) => $v !== '' && $v !== null))
            @foreach(['exp_8', 'exp_2', 'aid_2', 'aid_23'] as $k)
                @include('livewire.visits.survey.slot', $common + ['base' => 's.'.$k, 'fields' => P::SLOTS[$k][3], 'title' => __('survey.person.slots.'.$k), 'opts' => $opts])
            @endforeach
            @endif
            @break
        @case('needs')
            <fieldset class="visit-wide visit-yesno"><legend class="hc-label">{{ __('survey.person.sections.needs') }}</legend>
            <div class="visit-states">
                @foreach($lists['need_types'] as $id => $n)
                @continue(! $n['is_active'] && ! ($f['needs'][(string) $id] ?? false))
                @php($changed = $compare !== null && (bool) ($compare['needs'][(string) $id] ?? false) !== (bool) ($f['needs'][(string) $id] ?? false))
                <label @class(['visit-state', 'is-changed' => $changed])><input type="checkbox" wire:model.live="{{ $root }}.needs.{{ $id }}" @disabled(! $editable)> {{ $label($n) }}@if($changed) <x-hc.badge tone="info">{{ __('survey.changed') }}</x-hc.badge>@endif</label>
                @endforeach
            </div></fieldset>
            @include('livewire.visits.survey.input', $common + ['path' => 'r.special_courses_note', 'label' => __('survey.person.fields.special_courses_note'), 'max' => 150])
            @include('livewire.visits.survey.input', $common + ['path' => 'r.other_needs_note', 'label' => __('survey.person.fields.other_needs_note'), 'max' => 100])
            @break
        @case('notes')
            @include('livewire.visits.survey.input', $common + ['path' => 'r.note', 'label' => __('survey.person.fields.note'), 'type' => 'textarea', 'wide' => true])
            @if(filled($data['record']['extra_note'] ?? null))
            <div class="survey-retired visit-wide"><dl class="visit-details"><div><dt>{{ __('survey.person.fields.extra_note') }}</dt><dd>{{ $data['record']['extra_note'] }}</dd></div></dl></div>
            @endif
            @break
        @endswitch
        </div>
    </x-hc.card>
    @endforeach
    </div>
    </div>
