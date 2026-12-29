@php($columns = \App\Services\Visits\FamilySurvey::GRIDS[$grid][1])
@php($old = collect($rows)->keyBy('id'))
<div class="survey-grid visit-wide">
    <h3>{{ __('survey.grids.'.$grid) }}</h3>
    @forelse($form['grids'][$grid] as $i => $row)
    <div class="survey-row" wire:key="sv-{{ $grid }}-{{ $row['id'] ?: 'n'.$i }}">
        <div class="visit-grid survey-3">
        @foreach($columns as $column => $kind)
            @continue($column === 'sold_year' && $row['ownership_status'] !== 'sold')
            @continue($grid === 'assets' && ($rules ?? null) !== null && (string) $row[$column] === ''
                && ((in_array($column, ['rent_cost', 'installment_cost'], true) && ! in_array((string) $row['home_type_id'], $rules['rent'], true))
                    || ($column === 'heirs_count' && ! in_array((string) $row['home_type_id'], $rules['heirs'], true))))
            @php($path = "grids.$grid.$i.$column")
            @php($fieldLabel = __('survey.fields.'.$column))
            @if(str_starts_with($kind, 'list:'))
                @include('livewire.visits.survey.select', ['path' => $path, 'label' => $fieldLabel, 'options' => $opts(substr($kind, 5), $row[$column]), 'compare' => null, 'editable' => $editable])
            @elseif(in_array($kind, ['ownership', 'usage', 'frequency'], true))
                @include('livewire.visits.survey.select', ['path' => $path, 'label' => $fieldLabel, 'options' => __('survey.options.'.$kind), 'compare' => null, 'editable' => $editable])
            @else
                @include('livewire.visits.survey.input', ['path' => $path, 'label' => $fieldLabel, 'compare' => null, 'editable' => $editable,
                    'type' => match ($kind) { 'money' => 'decimal', 'int', 'year' => 'number', default => 'text' }, 'max' => $kind === 'year' ? 4 : ($kind === 'int' ? 3 : (int) (explode(':', $kind)[1] ?? 18))])
            @endif
        @endforeach
        @php($was = $row['id'] !== '' ? $old->get((int) $row['id']) : null)
        @if($was && ($was['was_lost'] ?? null) !== null)
            <div class="survey-retired visit-wide"><p class="visit-small"><x-hc.icon name="clock" :size="14"/> {{ __('survey.retired') }}</p>
            <dl class="visit-details"><div><dt>{{ __('survey.fields.was_lost') }}</dt><dd>{{ $yn($was['was_lost']) }}</dd></div>@if($was['loss_note'])<div><dt>{{ __('survey.fields.loss_note') }}</dt><dd>{{ $was['loss_note'] }}</dd></div>@endif</dl></div>
        @endif
        </div>
        @if($editable)<div class="visit-footer"><button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" wire:click="removeRow('{{ $grid }}', {{ $i }}{{ $root === 'form' ? '' : ", '".$root."'" }})">{{ __('survey.remove_row') }}</button></div>@endif
    </div>
    @empty
    <p class="visit-small">{{ __('survey.no_rows') }}</p>
    @endforelse
    @if($editable)<button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" wire:click="addRow('{{ $grid }}'{{ $root === 'form' ? '' : ", '".$root."'" }})"><x-hc.icon name="plus" :size="16"/> {{ __('survey.add_row') }}</button>@endif
</div>
