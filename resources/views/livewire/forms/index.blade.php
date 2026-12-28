{{-- The forms of a center, and the page that builds one. --}}
@php($ar = app()->getLocale() === 'ar')
<div class="distribution-screen">
    @include('livewire.distributions.setup.styles')
    <style>
        .form-question{display:grid;gap:14px;padding:18px;border:1px solid var(--line);border-radius:var(--radius);background:var(--surface)}
        .form-question-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px}
        .form-question-head>div{display:flex;flex-wrap:wrap;gap:8px}
    </style>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_families') }}</p><h1 dir="auto">{{ $editing ? ($formId ? $form['name'] : __('forms.new')) : __('forms.title') }}</h1>@unless($editing)<p>{{ __('forms.intro') }}</p>@endunless</div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            @if($editing)<x-hc.button variant="secondary" icon="back" wire:click="back">{{ __('forms.back') }}</x-hc.button>
            @elseif($canManage)<x-hc.button icon="plus" wire:click="create" wire:loading.attr="disabled">{{ __('forms.new') }}</x-hc.button>@endif
        </div>
    </header>
    @if(session('forms_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('forms_status') }}</x-hc.alert></div>@endif
    @error('record')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror

    @if($editing)
    <form wire:submit="save" style="display:grid;gap:16px">
        <fieldset @disabled(! $canManage) style="border:0;padding:0;margin:0;display:grid;gap:16px;min-width:0">
        <section class="distribution-editor" style="margin:0;display:grid;gap:16px">
            <div class="hc-form-grid">
                <x-hc.field :label="__('forms.name')" for="form-name" :error="$errors->first('name')" required><input id="form-name" class="hc-input" dir="auto" maxlength="100" wire:model="form.name" required></x-hc.field>
                <x-hc.field :label="__('forms.kind')" for="form-kind" :error="$errors->first('kind')" required><select id="form-kind" class="hc-select" wire:model="form.kind">@foreach(\App\Services\Forms\Forms::KINDS as $k)<option value="{{ $k }}">{{ __('forms.kinds.'.$k) }}</option>@endforeach</select></x-hc.field>
                <x-hc.field :label="__('forms.target')" for="form-target" :error="$errors->first('target')" required><select id="form-target" class="hc-select" wire:model="form.target">@foreach(\App\Services\Forms\Forms::TARGETS as $t)<option value="{{ $t }}">{{ __('forms.targets.'.$t) }}</option>@endforeach</select></x-hc.field>
            </div>
            <x-hc.field :label="__('forms.description')" for="form-description" :error="$errors->first('description')"><input id="form-description" class="hc-input" dir="auto" maxlength="500" wire:model="form.description"></x-hc.field>
            <label class="hc-check"><input type="checkbox" wire:model="form.is_active"><span>{{ __('forms.active') }}</span></label>
        </section>
        <h2 style="font-size:1.125rem;font-weight:700">{{ __('forms.questions') }}</h2>
        @error('questions')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
        @php($earlier = [])
        @foreach($form['questions'] as $i => $q)
        <section class="form-question" wire:key="question-{{ $q['uid'] }}" aria-labelledby="question-title-{{ $i }}">
            <div class="form-question-head"><h3 id="question-title-{{ $i }}" style="font-weight:700">{{ __('forms.question_n', ['n' => $i + 1]) }}</h3>
                @if($canManage)<div>
                    @if($i > 0)<x-hc.button variant="secondary" size="sm" wire:click="move({{ $i }}, -1)">{{ __('forms.up') }}</x-hc.button>@endif
                    @if($i < count($form['questions']) - 1)<x-hc.button variant="secondary" size="sm" wire:click="move({{ $i }}, 1)">{{ __('forms.down') }}</x-hc.button>@endif
                    <x-hc.button variant="danger" size="sm" icon="trash" wire:click="removeQuestion({{ $i }})" :wire:confirm="$q['id'] ? __('forms.remove_confirm') : null">{{ __('forms.remove') }}</x-hc.button>
                </div>@endif
            </div>
            <div class="hc-form-grid">
                <x-hc.field :label="__('forms.question')" :for="'q-label-'.$i" :error="$errors->first('questions.'.$i.'.label')" required><input id="q-label-{{ $i }}" class="hc-input" dir="auto" maxlength="200" wire:model.blur="form.questions.{{ $i }}.label" required></x-hc.field>
                <x-hc.field :label="__('forms.type')" :for="'q-type-'.$i" :error="$errors->first('questions.'.$i.'.type')" required><select id="q-type-{{ $i }}" class="hc-select" wire:model.live="form.questions.{{ $i }}.type">@foreach(\App\Services\Forms\Forms::TYPES as $t)<option value="{{ $t }}">{{ __('forms.types.'.$t) }}</option>@endforeach</select></x-hc.field>
            </div>
            @if(in_array($q['type'], \App\Services\Forms\Forms::WITH_OPTIONS, true))
            <x-hc.field :label="__('forms.options')" :for="'q-options-'.$i" :error="$errors->first('questions.'.$i.'.options')" :hint="__('forms.options_hint')" required><textarea id="q-options-{{ $i }}" class="hc-textarea" rows="4" dir="auto" wire:model.blur="form.questions.{{ $i }}.options"></textarea></x-hc.field>
            @endif
            <div class="hc-form-grid">
                <x-hc.field :label="__('forms.hint')" :for="'q-hint-'.$i" :error="$errors->first('questions.'.$i.'.hint')"><input id="q-hint-{{ $i }}" class="hc-input" dir="auto" maxlength="300" wire:model="form.questions.{{ $i }}.hint"></x-hc.field>
                @if($earlier !== [])
                <x-hc.field :label="__('forms.show_if')" :for="'q-if-'.$i" :error="$errors->first('questions.'.$i.'.show_if')"><select id="q-if-{{ $i }}" class="hc-select" wire:model.live="form.questions.{{ $i }}.show_if"><option value="">{{ __('forms.show_always') }}</option>@foreach($earlier as $uid => $lead)<option value="{{ $uid }}">{{ __('forms.show_after', ['label' => $lead['label'] ?: __('forms.question_n', ['n' => $lead['n']])]) }}</option>@endforeach</select></x-hc.field>
                @if(isset($earlier[$q['show_if'] ?? '']))
                <x-hc.field :label="__('forms.show_if_value')" :for="'q-if-value-'.$i" :error="$errors->first('questions.'.$i.'.show_if_value')" required><select id="q-if-value-{{ $i }}" class="hc-select" wire:model="form.questions.{{ $i }}.show_if_value"><option value="">{{ __('forms.choose') }}</option>@foreach($earlier[$q['show_if']]['choices'] as $c)<option value="{{ $c }}">{{ \App\Services\Forms\FamilyForms::text($earlier[$q['show_if']]['type'], $c) }}</option>@endforeach</select></x-hc.field>
                @endif
                @elseif($errors->has('questions.'.$i.'.show_if'))<p class="hc-error" role="alert">{{ $errors->first('questions.'.$i.'.show_if') }}</p>
                @endif
            </div>
            <label class="hc-check"><input type="checkbox" wire:model="form.questions.{{ $i }}.is_required"><span>{{ __('forms.required') }}</span></label>
        </section>
        @if(in_array($q['type'], \App\Services\Forms\Forms::CAN_LEAD, true))@php($earlier[$q['uid']] = ['n' => $i + 1, 'label' => $q['label'], 'type' => $q['type'], 'choices' => \App\Services\Forms\Forms::choices($q['type'], \App\Services\Forms\Forms::lines($q['options']))])@endif
        @endforeach
        </fieldset>
        @if($canManage)
        <div><x-hc.button variant="secondary" icon="plus" wire:click="addQuestion" wire:loading.attr="disabled">{{ __('forms.add_question') }}</x-hc.button></div>
        <div class="distribution-form-actions">
            <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('forms.save') }}</x-hc.button>
            <x-hc.button variant="secondary" wire:click="back">{{ __('forms.cancel') }}</x-hc.button>
            @if($formId)<x-hc.button variant="danger" icon="trash" wire:click="delete" wire:confirm="{{ __('forms.delete_confirm') }}">{{ __('forms.delete') }}</x-hc.button>@endif
        </div>
        @endif
    </form>
    @else
    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown" search="search"/>
    <x-hc.card flush>
        @if($centers->count() > 1)<div class="hc-toolbar"><div class="hc-field"><label class="hc-label" for="forms-center">{{ __('forms.center') }}</label><select id="forms-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : ($c->name_en ?: $c->name_ar) }}</option>@endforeach</select></div></div>@endif
        <div class="hc-table-wrap"><table class="hc-table stack">
            <caption class="sr-only">{{ __('forms.title') }}</caption>
            <thead><tr>@foreach(['name', 'kind', 'target', 'questions', 'filled', 'status'] as $h)<th scope="col">{{ __('forms.'.$h) }}</th>@endforeach<th scope="col"><span class="sr-only">{{ __('forms.actions') }}</span></th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr wire:key="form-{{ $row->id }}">
                    <td data-label="{{ __('forms.name') }}" dir="auto"><strong>{{ $row->name }}</strong>@if($row->description)<div class="hc-hint">{{ $row->description }}</div>@endif</td>
                    <td data-label="{{ __('forms.kind') }}">{{ __('forms.kinds.'.$row->kind) }}</td>
                    <td data-label="{{ __('forms.target') }}">{{ __('forms.targets.'.$row->target) }}</td>
                    <td data-label="{{ __('forms.questions') }}" class="ltr">{{ $row->questions }}</td>
                    <td data-label="{{ __('forms.filled') }}" class="ltr">{{ number_format($row->filled) }}</td>
                    <td data-label="{{ __('forms.status') }}"><x-hc.badge :tone="$row->is_active ? 'ok' : 'warn'">{{ __($row->is_active ? 'forms.active' : 'forms.inactive') }}</x-hc.badge></td>
                    <td class="full"><div style="display:flex;flex-wrap:wrap;gap:8px">
                        <x-hc.button variant="secondary" size="sm" :icon="$canManage ? 'edit' : 'eye'" wire:click="edit({{ $row->id }})" wire:loading.attr="disabled">{{ __($canManage ? 'forms.edit' : 'forms.open') }}</x-hc.button>
                        @if($canManage)<x-hc.button variant="secondary" size="sm" icon="plus" wire:click="edit({{ $row->id }}, true)" wire:loading.attr="disabled">{{ __('forms.copy') }}</x-hc.button>@endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-hc.empty :title="__('forms.empty')" icon="clipboard">{{ __('forms.empty_hint') }}</x-hc.empty></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-hc.card>
    @endif
</div>
