<div class="people-screen">
    @include('livewire.people.styles')
    @php
        $locale = app()->getLocale();
        $select = function (string $model, string $list, string $id, bool $required = false) use ($lists) {
            return ['model' => $model, 'options' => $lists[$list] ?? [], 'id' => $id, 'required' => $required];
        };
        $receiverName = $receiver ? trim(implode(' ', array_filter([$receiver->first_name, $receiver->father_name, $receiver->last_name]))) : null;
    @endphp
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('people.title') }}</p><h1>{{ $title }}</h1></div>
        @if($personId)<div class="people-actions"><x-hc.button icon="x" variant="secondary" :href="route('people.show', ['locale' => $locale, 'center' => $centerId, 'person' => $personId])">{{ __('people.cancel') }}</x-hc.button></div>@endif
    </header>

    @if($familyId === null && $personId === null)
        <x-hc.card :title="__('people.choose_family')">
            <x-hc.field :label="__('people.family_search')" for="pick-family">
                <input id="pick-family" type="search" class="hc-input ltr" wire:model.live.debounce.300ms="familySearch" maxlength="10" autocomplete="off" autofocus>
            </x-hc.field>
            <div class="people-picks" role="group" aria-label="{{ __('people.choose_family') }}">
                @forelse($candidates as $c)<button type="button" class="hc-chip ltr" wire:key="pick-{{ $c->id }}" wire:click="pickFamily({{ $c->id }})">{{ $c->code }}</button>@empty<p class="people-small">{{ __('people.no_records') }}</p>@endforelse
            </div>
        </x-hc.card>
    @else
    @php($err = fn (string $key) => $errors->first($key) ?: ($guide['shown'][$key] ?? ''))
    @php($note = fn (string $key) => $guide['issues']['warnings'][$key] ?? null)
    <div class="hc-guided" x-data="{ dirty: false }" x-on:input="dirty = true" x-on:change="dirty = true" x-on:submit="dirty = false" x-on:beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = ''; }" x-on:form-errors.window="dirty = true; setTimeout(() => $el.querySelector('.hc-error')?.closest('.hc-field, div')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 150)">
    <x-hc.guide-rail :guide="$guide"><x-hc.button icon="check" type="submit" form="person-form" wire:loading.attr="disabled" wire:target="save" style="margin-block-start:12px;inline-size:100%">{{ __('people.save') }}</x-hc.button></x-hc.guide-rail>
    <form id="person-form" wire:submit="save" class="people-sections hc-guided-form" autocomplete="off" novalidate>
        @if($errors->any())<x-hc.alert type="danger">{{ __('people.fix_errors') }}</x-hc.alert>@endif

        <x-hc.card id="step-person" :title="__('people.sections.person')">
            <div class="people-grid">
                @foreach(['first_name', 'father_name', 'last_name'] as $f)
                    <x-hc.field :label="__('people.fields.'.$f)" :for="'p-'.$f" :error="$err('person.'.$f)" :hint="$note('person.'.$f)" required>
                        <input id="p-{{ $f }}" class="hc-input" wire:model.live.blur="identity.{{ $f }}" maxlength="60" required aria-invalid="{{ $err('person.'.$f) ? 'true' : 'false' }}">
                    </x-hc.field>
                @endforeach
                @foreach(['first_name_en', 'father_name_en', 'last_name_en'] as $f)
                    <x-hc.field :label="__('people.fields.'.$f)" :for="'p-'.$f" :error="$err('person.'.$f)">
                        <input id="p-{{ $f }}" class="hc-input ltr" dir="ltr" wire:model.live.blur="identity.{{ $f }}" maxlength="60">
                    </x-hc.field>
                @endforeach
                <x-hc.field :label="__('people.fields.sex')" for="p-sex" :error="$err('person.sex')" :hint="$note('person.sex')" required>
                    <select id="p-sex" class="hc-select" wire:model.live="identity.sex"><option value="">—</option><option value="male">{{ __('people.sex.male') }}</option><option value="female">{{ __('people.sex.female') }}</option></select>
                </x-hc.field>
                <x-hc.field :label="__('people.fields.birth_date')" for="p-birth" :error="$err('person.birth_date')" :hint="$note('person.birth_date')" required>
                    <input id="p-birth" type="date" class="hc-input ltr" wire:model.live.blur="identity.birth_date" min="1900-01-01" max="{{ now()->toDateString() }}">
                </x-hc.field>
                @include('livewire.people.select', $select('identity.nationality_id', 'nationalities', 'p-nationality', true) + ['label' => __('people.fields.nationality_id'), 'error' => $err('person.nationality_id'), 'hint' => $note('person.nationality_id')])
                @if($contacts)
                <x-hc.field :label="__('people.fields.national_number')" for="p-nn" :error="$err('person.national_number')" :hint="$note('person.national_number')">
                    <input id="p-nn" class="hc-input ltr" dir="ltr" inputmode="numeric" wire:model.live.blur="identity.national_number" maxlength="20">
                </x-hc.field>
                @endif
            </div>
        </x-hc.card>

        <x-hc.card id="step-education" :title="__('people.sections.education')">
            <div class="people-grid">
                <div class="people-wide"><span class="hc-label">{{ __('people.fields.is_educated') }}<span class="req" aria-hidden="true">*</span></span>
                    <div class="people-radios" role="radiogroup" aria-label="{{ __('people.fields.is_educated') }}">
                        <label class="people-check"><input type="radio" wire:model.live="identity.is_educated" value="1">{{ __('people.yes') }}</label>
                        <label class="people-check"><input type="radio" wire:model.live="identity.is_educated" value="0">{{ __('people.no') }}</label>
                        <label class="people-check"><input type="radio" wire:model.live="identity.is_educated" value="">{{ __('people.unknown') }}</label>
                    </div>
                    @if($err('person.is_educated'))<p class="hc-error" role="alert">{{ $err('person.is_educated') }}</p>@elseif($note('person.is_educated'))<p class="hc-hint">{{ $note('person.is_educated') }}</p>@endif
                </div>
                @foreach([1, 2] as $n)
                    <p class="people-sub people-wide">{{ __('people.education_n', ['n' => $n]) }}</p>
                    @include('livewire.people.select', $select("educations.$n.education_level_id", 'education_levels', "e$n-level", $n === 1 && ($identity['is_educated'] ?? '') === '1') + ['label' => __('people.fields.education_level_id'), 'error' => $err("educations.$n.education_level_id"), 'hint' => $note("educations.$n.education_level_id")])
                    @include('livewire.people.select', $select("educations.$n.education_type_id", 'education_types', "e$n-type", $n === 1 && ($identity['is_educated'] ?? '') === '1') + ['label' => __('people.fields.education_type_id'), 'error' => $err("educations.$n.education_type_id"), 'hint' => $note("educations.$n.education_type_id")])
                    @include('livewire.people.select', $select("educations.$n.education_field_id", 'education_fields', "e$n-field") + ['label' => __('people.fields.education_field_id'), 'error' => $errors->first("educations.$n.education_field_id")])
                    <div class="people-wide"><x-hc.field :label="__('people.fields.education_note')" :for="'e'.$n.'-note'" :error="$errors->first('educations.'.$n.'.note')">
                        <input id="e{{ $n }}-note" class="hc-input" wire:model="educations.{{ $n }}.note" maxlength="100">
                    </x-hc.field></div>
                @endforeach
            </div>
        </x-hc.card>

        @if($familyId !== null)
        <x-hc.card id="step-family" :title="__('people.sections.family')">
            <div class="people-grid">
                <x-hc.field :label="__('people.fields.family_code')" for="m-family"><input id="m-family" class="hc-input ltr" value="{{ $family?->code }}" readonly></x-hc.field>
                @include('livewire.people.select', $select('membership.relation_id', 'relations', 'm-relation', ! ($membership['is_receiver'] ?? false)) + ['label' => __('people.fields.relation_id'), 'error' => $err('membership.relation_id'), 'hint' => $note('membership.relation_id')])
                <div><span class="hc-label">{{ __('people.fields.is_receiver') }}</span>
                    <label class="people-check"><input type="checkbox" wire:model.live="membership.is_receiver">{{ __('people.yes') }}</label>
                    <p class="hc-hint">{{ $receiverName ? __('people.receiver_hint', ['name' => $receiverName]) : __('people.receiver_hint_none') }}</p>
                </div>
                @include('livewire.people.select', $select('status.person_status_id', 'person_statuses', 's-status', true) + ['label' => __('people.fields.person_status_id'), 'error' => $err('status.person_status_id'), 'hint' => $note('status.person_status_id')])
                <x-hc.field :label="__('people.fields.status_year')" for="s-year" :error="$errors->first('status.status_year')">
                    <input id="s-year" type="number" class="hc-input ltr" wire:model="status.status_year" min="1900" max="{{ now()->year + 1 }}" step="1">
                </x-hc.field>
                @include('livewire.people.select', $select('status.residence_id', 'residences', 's-residence') + ['label' => __('people.fields.residence_id'), 'error' => $errors->first('status.residence_id')])
                <div class="people-wide"><x-hc.field :label="__('people.fields.address_text')" for="s-address" :error="$errors->first('status.address_text')">
                    <input id="s-address" class="hc-input" wire:model="status.address_text" maxlength="200">
                </x-hc.field></div>
                <div class="people-wide"><span class="hc-label">{{ __('people.support_question') }}</span>
                    <div class="people-radios"><label class="people-check"><input type="radio" wire:model.live="givesSupport" value="1">{{ __('people.yes') }}</label><label class="people-check"><input type="radio" wire:model.live="givesSupport" value="0">{{ __('people.no') }}</label></div>
                </div>
                @if($givesSupport)
                    @include('livewire.people.select', $select('status.support_source_id', 'aid_sources', 's-source') + ['label' => __('people.fields.support_source_id'), 'error' => $errors->first('status.support_source_id')])
                    <x-hc.field :label="__('people.fields.support_amount')" for="s-amount" :error="$errors->first('status.support_amount')">
                        <input id="s-amount" type="number" class="hc-input ltr" wire:model="status.support_amount" min="0" step="0.01">
                    </x-hc.field>
                    @include('livewire.people.select', $select('status.support_period_id', 'aid_periods', 's-period') + ['label' => __('people.fields.support_period_id'), 'error' => $errors->first('status.support_period_id')])
                    <div class="people-wide"><x-hc.field :label="__('people.fields.support_note')" for="s-note" :error="$errors->first('status.support_note')">
                        <input id="s-note" class="hc-input" wire:model="status.support_note" maxlength="255">
                    </x-hc.field></div>
                @endif
                <p class="hc-hint people-wide">{{ __('people.status_hint') }}</p>
                @include('livewire.people.select', $select('marital.marital_status_id', 'marital_statuses', 'mr-status', true) + ['label' => __('people.fields.marital_status_id'), 'error' => $err('marital.marital_status_id'), 'hint' => $note('marital.marital_status_id')])
            </div>
        </x-hc.card>
        @else
        <x-hc.card id="step-family" :title="__('people.sections.marital')">
            <x-hc.alert type="warning">{{ __('people.no_current_family') }}</x-hc.alert>
            <div class="people-grid" style="margin-block-start:14px">
            @include('livewire.people.select', $select('marital.marital_status_id', 'marital_statuses', 'mr-status', true) + ['label' => __('people.fields.marital_status_id'), 'error' => $err('marital.marital_status_id'), 'hint' => $note('marital.marital_status_id')])
            </div>
        </x-hc.card>
        @endif

        <x-hc.card id="step-notes" :title="__('people.sections.notes')">
            <x-hc.field :label="__('people.fields.notes')" for="p-notes" :error="$errors->first('person.notes')">
                <textarea id="p-notes" class="hc-input" rows="3" wire:model="identity.notes"></textarea>
            </x-hc.field>
        </x-hc.card>

        <div class="people-footer">
            @if($personId)<x-hc.button icon="x" variant="secondary" :href="route('people.show', ['locale' => $locale, 'center' => $centerId, 'person' => $personId])">{{ __('people.cancel') }}</x-hc.button>@endif
            <x-hc.button icon="check" type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('people.save') }}</x-hc.button>
        </div>
    </form>
    </div>
    @endif
</div>
