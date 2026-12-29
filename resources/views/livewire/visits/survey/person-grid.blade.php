@php($columns = \App\Services\Visits\PersonSurvey::GRIDS[$grid][1])
@php($rowSlots = \App\Services\Visits\PersonSurvey::ROW_SLOTS[$grid] ?? [])
<div class="survey-grid visit-wide">
    <h3>{{ __('survey.person.grids.'.$grid) }}</h3>
    @forelse($form['grids'][$grid] as $i => $row)
    <div class="survey-row" wire:key="sp-{{ $root }}-{{ $grid }}-{{ $row['id'] ?: 'n'.$i }}">
        <div class="visit-grid survey-3">
        @foreach($columns as $column => $kind)
            @php($path = "grids.$grid.$i.$column")
            @php($fieldLabel = __('survey.person.fields.'.$column))
            @if(str_starts_with($kind, 'list:'))
                @include('livewire.visits.survey.select', ['path' => $path, 'label' => $fieldLabel, 'options' => $opts(substr($kind, 5), $row[$column]), 'compare' => $compare, 'editable' => $editable])
            @elseif($kind === 'severity')
                @include('livewire.visits.survey.select', ['path' => $path, 'label' => $fieldLabel, 'options' => __('survey.person.severity'), 'compare' => $compare, 'editable' => $editable])
            @elseif($kind === 'bool')
                @include('livewire.visits.survey.yesno', ['path' => $path, 'label' => $fieldLabel, 'compare' => $compare, 'editable' => $editable])
            @else
                @include('livewire.visits.survey.input', ['path' => $path, 'label' => $fieldLabel, 'compare' => $compare, 'editable' => $editable, 'wide' => $column === 'note' && $grid === 'work',
                    'type' => match (true) { $kind === 'money' => 'decimal', $kind === 'year' => 'number', $column === 'note' && $grid === 'work' => 'textarea', default => 'text' }, 'max' => $kind === 'year' ? 4 : (int) (explode(':', $kind)[1] ?? 18)])
            @endif
        @endforeach
        @if($rowSlots)
            <h3 class="visit-wide survey-sub">{{ __($grid === 'work' ? 'survey.person.row_costs' : 'survey.person.row_aids') }}</h3>
            @foreach($rowSlots as $key => [, , $fields])
                @include('livewire.visits.survey.slot', ['base' => "grids.$grid.$i.x.$key", 'fields' => $fields, 'title' => __('survey.person.slots.'.$key), 'opts' => $opts, 'compare' => $compare, 'editable' => $editable])
            @endforeach
        @endif
        </div>
        @if($editable)<div class="visit-footer"><button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="removeRow('{{ $grid }}', {{ $i }}{{ $root === 'form' ? '' : ", '".$root."'" }})">{{ __('survey.remove_row') }}</button></div>@endif
    </div>
    @empty
    <p class="visit-small">{{ __('survey.no_rows') }}</p>
    @endforelse
    @if($editable)<button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" wire:click="addRow('{{ $grid }}'{{ $root === 'form' ? '' : ", '".$root."'" }})"><x-hc.icon name="plus" :size="16"/> {{ __('survey.add_row') }}</button>@endif
</div>
