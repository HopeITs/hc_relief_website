{{-- One aid or expense question: $base (form path), $fields, $title, $opts, plus compare/editable. --}}
<div class="survey-slot visit-wide"><h3>{{ $title }}</h3><div class="visit-grid survey-3">
@foreach($fields as $field)
    @php($p = $base.'.'.$field)
    @switch($field)
    @case('is_received') @case('is_used')
        @include('livewire.visits.survey.yesno', ['path' => $p, 'label' => __($field === 'is_used' ? 'survey.person.fields.is_used' : 'survey.fields.is_received'), 'wide' => true, 'compare' => $compare, 'editable' => $editable])
        @break
    @case('aid_source_id') @case('aid_period_id')
        @include('livewire.visits.survey.select', ['path' => $p, 'label' => __('survey.fields.'.$field), 'options' => $opts($field === 'aid_source_id' ? 'aid_sources' : 'aid_periods', data_get($this->form, $p)), 'compare' => $compare, 'editable' => $editable])
        @break
    @case('frequency')
        @include('livewire.visits.survey.select', ['path' => $p, 'label' => __('survey.fields.frequency'), 'options' => __('survey.options.frequency'), 'compare' => $compare, 'editable' => $editable])
        @break
    @default
        @include('livewire.visits.survey.input', ['path' => $p, 'label' => __($field === 'quantity' ? 'survey.person.fields.quantity' : 'survey.fields.'.$field), 'type' => 'decimal', 'max' => 18, 'compare' => $compare, 'editable' => $editable])
    @endswitch
@endforeach
</div></div>
