{{-- The answered questions of a family questionnaire, readable without opening the form. --}}
@foreach($sections as $section => $rows)
    <h3 style="margin:14px 0 8px;font-size:1rem">{{ __('survey.sections.'.$section) }}</h3>
    <dl class="{{ $grid }}">@foreach($rows as $label => $value)<div><dt>{{ $label }}</dt><dd dir="auto">{{ $value }}</dd></div>@endforeach</dl>
@endforeach
