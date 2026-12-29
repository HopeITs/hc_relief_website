{{-- The forms of one family: what was filled, and filling or correcting one. --}}
<div class="family-sections form-panel">
    @if(session('form_saved'))<x-hc.alert type="success">{{ session('form_saved') }}</x-hc.alert>@endif
    @if($current)
    <x-hc.card :title="$current->name" :subtitle="$current->description">
        <form wire:submit="save" class="form-stack">
            <x-entry.clashes :rows="$clashRows" :by="$clashBy"/>
            @error('answers')<x-hc.alert type="danger">{{ $message }}</x-hc.alert>@enderror
            <div class="hc-form-grid">
                <x-hc.field :label="__('forms.filled_on')" for="fill-date" :error="$errors->first('filled_on')" required><input id="fill-date" type="date" class="hc-input ltr" max="{{ now()->toDateString() }}" wire:model="input.filled_on" required></x-hc.field>
                <x-hc.field :label="__('forms.filled_by')" for="fill-by" :error="$errors->first('filled_by_name')"><input id="fill-by" class="hc-input" dir="auto" maxlength="100" wire:model="input.filled_by_name"></x-hc.field>
                @if($current->target === 'person' && $personId === null)
                <x-hc.field :label="__('forms.person')" for="fill-person" :error="$errors->first('person_id')" required><select id="fill-person" class="hc-select" wire:model="input.person_id" required><option value="">{{ __('forms.choose') }}</option>@foreach($members as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select></x-hc.field>
                @endif
                @if($distributions->isNotEmpty())
                <x-hc.field :label="__('forms.distribution')" for="fill-distribution" :error="$errors->first('distribution_id')"><select id="fill-distribution" class="hc-select" wire:model="input.distribution_id"><option value="">{{ __('forms.no_distribution') }}</option>@foreach($distributions as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></x-hc.field>
                @endif
            </div>
            <hr class="form-rule">
            @foreach($current->questions as $q)
            @continue(! in_array((int) $q->id, $visible, true))
            @php($model = 'input.answers.'.$q->id)
            @php($fid = 'answer-'.$q->id)
            @php($bind = in_array((int) $q->id, $leads, true) ? 'wire:model.live' : 'wire:model')
            @php($error = $errors->first('answers.'.$q->id))
            @php($value = $input['answers'][$q->id] ?? null)
            <div wire:key="answer-{{ $q->id }}">
            @if($q->type === 'multiple')
                <fieldset class="form-plain" @if($error) aria-describedby="{{ $fid }}-error" @endif><legend class="hc-label">{{ $q->label }}@if($q->is_required)<span class="req" aria-hidden="true">*</span>@endif</legend>
                    <div class="form-choices">@foreach(array_unique([...$q->options, ...array_filter((array) $value)]) as $o)<label class="hc-check"><input type="checkbox" value="{{ $o }}" {{ $bind }}="{{ $model }}"><span dir="auto">{{ $o }}</span></label>@endforeach</div>
                    @if($error)<p class="hc-error" id="{{ $fid }}-error" role="alert">{{ $error }}</p>@elseif($q->hint)<p class="hc-hint">{{ $q->hint }}</p>@endif
                </fieldset>
            @else
                <x-hc.field :label="$q->label" :for="$fid" :error="$error" :hint="$q->hint" :required="(bool) $q->is_required">
                @if($q->type === 'single' || $q->type === 'yes_no')
                    <select id="{{ $fid }}" class="hc-select" {{ $bind }}="{{ $model }}"><option value="">{{ __('forms.choose') }}</option>@foreach(array_unique([...\App\Services\Forms\Forms::choices($q->type, $q->options), ...array_filter((array) $value)]) as $o)<option value="{{ $o }}">{{ \App\Services\Forms\FamilyForms::text($q->type, $o) }}</option>@endforeach</select>
                @elseif($q->type === 'long_text')
                    <textarea id="{{ $fid }}" class="hc-textarea" rows="3" dir="auto" maxlength="5000" wire:model="{{ $model }}"></textarea>
                @elseif($q->type === 'date')
                    <input id="{{ $fid }}" type="date" class="hc-input ltr" wire:model="{{ $model }}">
                @elseif($q->type === 'number')
                    <input id="{{ $fid }}" class="hc-input ltr" inputmode="decimal" maxlength="16" wire:model="{{ $model }}">
                @else
                    <input id="{{ $fid }}" class="hc-input" dir="auto" maxlength="500" wire:model="{{ $model }}">
                @endif
                </x-hc.field>
            @endif
            </div>
            @endforeach
            <div class="form-actions">
                <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('forms.save') }}</x-hc.button>
                <x-hc.button variant="secondary" icon="x" wire:click="cancel">{{ __('forms.cancel') }}</x-hc.button>
            </div>
        </form>
    </x-hc.card>
    @else
    @if($canFill && $available->isNotEmpty())
    <x-hc.card>
        <form wire:submit="start" class="form-start">
            <x-hc.field :label="__('forms.choose_form')" for="choose-form" :error="$errors->first('choose')">
                <select id="choose-form" class="hc-select" wire:model="choose" aria-invalid="{{ $errors->has('choose') ? 'true' : 'false' }}"><option value="">{{ __('forms.choose') }}</option>
                    @foreach($available->groupBy('kind') as $kind => $group)<optgroup label="{{ __('forms.kinds.'.$kind) }}">@foreach($group as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</optgroup>@endforeach
                </select>
            </x-hc.field>
            <x-hc.button type="submit" icon="plus" wire:loading.attr="disabled">{{ __('forms.fill') }}</x-hc.button>
        </form>
    </x-hc.card>
    @endif
    @forelse($filled as $row)
    <x-hc.card wire:key="filled-{{ $row->id }}" :title="$row->form_name" :subtitle="__('forms.kinds.'.$row->kind).' · '.substr($row->filled_on, 0, 10)">
        <dl class="file-details">
            @if($row->person_name && $personId === null)<div><dt>{{ __('forms.person') }}</dt><dd dir="auto">{{ $row->person_name }}</dd></div>@endif
            @if($row->filled_by_name ?: $row->account_name)<div><dt>{{ __('forms.filled_by') }}</dt><dd dir="auto">{{ $row->filled_by_name ?: $row->account_name }}</dd></div>@endif
            @if($row->distribution_name)<div><dt>{{ __('forms.distribution') }}</dt><dd dir="auto">{{ $row->distribution_name }}</dd></div>@endif
            @foreach($row->answers as $a)<div @class(['file-wide' => $a->type === 'long_text'])><dt><bdi>{{ $a->question }}</bdi></dt><dd dir="auto">{{ implode('، ', array_map(fn ($v) => \App\Services\Forms\FamilyForms::text($a->type, $v), $a->values)) }}</dd></div>@endforeach
        </dl>
        @if($canFill && ($row->here ?? true))<div class="form-actions form-actions-end">
            <x-hc.button size="sm" variant="secondary" icon="edit" wire:click="edit({{ $row->id }})" wire:loading.attr="disabled">{{ __('forms.edit') }}</x-hc.button>
            <x-hc.button size="sm" variant="danger" icon="trash" wire:click="delete({{ $row->id }})" wire:confirm="{{ __('forms.answers_delete_confirm') }}" wire:loading.attr="disabled">{{ __('forms.answers_delete') }}</x-hc.button>
        </div>@endif
    </x-hc.card>
    @empty
    <x-hc.card><x-hc.empty :title="__($personId === null ? 'forms.none' : 'forms.none_person')" icon="clipboard">{{ __($canFill && $available->isNotEmpty() ? 'forms.none_hint' : ($personId === null ? 'forms.family_intro' : 'forms.person_intro')) }}</x-hc.empty></x-hc.card>
    @endforelse
    @endif
</div>
