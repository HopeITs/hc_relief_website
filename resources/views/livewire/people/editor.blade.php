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
        @if($personId)<div class="people-actions"><x-hc.button variant="secondary" :href="route('people.show', ['locale' => $locale, 'center' => $centerId, 'person' => $personId])">{{ __('people.cancel') }}</x-hc.button></div>@endif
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
    <form wire:submit="save" class="people-sections" autocomplete="off" novalidate>
        @if($errors->any())<x-hc.alert type="danger">{{ __('people.fix_errors') }}</x-hc.alert>@endif

        <x-hc.card :title="__('people.sections.person')">
            <div class="people-grid">
                @foreach(['first_name' => true, 'father_name' => false, 'last_name' => true] as $f => $req)
                    <x-hc.field :label="__('people.fields.'.$f)" :for="'p-'.$f" :error="$errors->first('person.'.$f)" :required="$req">
                        <input id="p-{{ $f }}" class="hc-input" wire:model="identity.{{ $f }}" maxlength="60" @required($req) aria-invalid="{{ $errors->has('person.'.$f) ? 'true' : 'false' }}">
                    </x-hc.field>
                @endforeach
                @foreach(['first_name_en', 'father_name_en', 'last_name_en'] as $f)
                    <x-hc.field :label="__('people.fields.'.$f)" :for="'p-'.$f" :error="$errors->first('person.'.$f)">
                        <input id="p-{{ $f }}" class="hc-input ltr" dir="ltr" wire:model="identity.{{ $f }}" maxlength="60">
                    </x-hc.field>
                @endforeach
                <x-hc.field :label="__('people.fields.sex')" for="p-sex" :error="$errors->first('person.sex')">
                    <select id="p-sex" class="hc-select" wire:model="identity.sex"><option value="">—</option><option value="male">{{ __('people.sex.male') }}</option><option value="female">{{ __('people.sex.female') }}</option></select>
                </x-hc.field>
                <x-hc.field :label="__('people.fields.birth_date')" for="p-birth" :error="$errors->first('person.birth_date')">
                    <input id="p-birth" type="date" class="hc-input ltr" wire:model="identity.birth_date" min="1900-01-01" max="{{ now()->toDateString() }}">
                </x-hc.field>
                @include('livewire.people.select', $select('person.nationality_id', 'nationalities', 'p-nationality') + ['label' => __('people.fields.nationality_id'), 'error' => $errors->first('person.nationality_id')])
                @if($contacts)
                <x-hc.field :label="__('people.fields.national_number')" for="p-nn" :error="$errors->first('person.national_number')">
                    <input id="p-nn" class="hc-input ltr" dir="ltr" inputmode="numeric" wire:model="identity.national_number" maxlength="20">
                </x-hc.field>
                @endif
            </div>
        </x-hc.card>

        <x-hc.card :title="__('people.sections.education')">
            <div class="people-grid">
                <div class="people-wide"><span class="hc-label">{{ __('people.fields.is_educated') }}</span>
                    <div class="people-radios" role="radiogroup" aria-label="{{ __('people.fields.is_educated') }}">
                        <label class="people-check"><input type="radio" wire:model="identity.is_educated" value="1">{{ __('people.yes') }}</label>
                        <label class="people-check"><input type="radio" wire:model="identity.is_educated" value="0">{{ __('people.no') }}</label>
                        <label class="people-check"><input type="radio" wire:model="identity.is_educated" value="">{{ __('people.unknown') }}</label>
                    </div>
                </div>
                @foreach([1, 2] as $n)
                    <p class="people-sub people-wide">{{ __('people.education_n', ['n' => $n]) }}</p>
                    @include('livewire.people.select', $select("educations.$n.education_level_id", 'education_levels', "e$n-level") + ['label' => __('people.fields.education_level_id'), 'error' => $errors->first("educations.$n.education_level_id")])
                    @include('livewire.people.select', $select("educations.$n.education_type_id", 'education_types', "e$n-type") + ['label' => __('people.fields.education_type_id'), 'error' => $errors->first("educations.$n.education_type_id")])
                    @include('livewire.people.select', $select("educations.$n.education_field_id", 'education_fields', "e$n-field") + ['label' => __('people.fields.education_field_id'), 'error' => $errors->first("educations.$n.education_field_id")])
                    <div class="people-wide"><x-hc.field :label="__('people.fields.education_note')" :for="'e'.$n.'-note'" :error="$errors->first('educations.'.$n.'.note')">
                        <input id="e{{ $n }}-note" class="hc-input" wire:model="educations.{{ $n }}.note" maxlength="100">
                    </x-hc.field></div>
                @endforeach
            </div>
        </x-hc.card>

        @if($familyId !== null)
        <x-hc.card :title="__('people.sections.family')">
            <div class="people-grid">
                <x-hc.field :label="__('people.fields.family_code')" for="m-family"><input id="m-family" class="hc-input ltr" value="{{ $family?->code }}" readonly></x-hc.field>
                @include('livewire.people.select', $select('membership.relation_id', 'relations', 'm-relation') + ['label' => __('people.fields.relation_id'), 'error' => $errors->first('membership.relation_id')])
                <div><span class="hc-label">{{ __('people.fields.is_receiver') }}</span>
                    <label class="people-check"><input type="checkbox" wire:model="membership.is_receiver">{{ __('people.yes') }}</label>
                    <p class="hc-hint">{{ $receiverName ? __('people.receiver_hint', ['name' => $receiverName]) : __('people.receiver_hint_none') }}</p>
                </div>
                @include('livewire.people.select', $select('status.person_status_id', 'person_statuses', 's-status', true) + ['label' => __('people.fields.person_status_id'), 'error' => $errors->first('status.person_status_id')])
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
                @include('livewire.people.select', $select('marital.marital_status_id', 'marital_statuses', 'mr-status') + ['label' => __('people.fields.marital_status_id'), 'error' => $errors->first('marital.marital_status_id')])
            </div>
        </x-hc.card>
        @else
        <x-hc.card :title="__('people.sections.marital')">
            <x-hc.alert type="warning">{{ __('people.no_current_family') }}</x-hc.alert>
            <div class="people-grid" style="margin-block-start:14px">
            @include('livewire.people.select', $select('marital.marital_status_id', 'marital_statuses', 'mr-status') + ['label' => __('people.fields.marital_status_id'), 'error' => $errors->first('marital.marital_status_id')])
            </div>
        </x-hc.card>
        @endif

        <x-hc.card :title="__('people.sections.notes')">
            <x-hc.field :label="__('people.fields.notes')" for="p-notes" :error="$errors->first('person.notes')">
                <textarea id="p-notes" class="hc-input" rows="3" wire:model="identity.notes"></textarea>
            </x-hc.field>
        </x-hc.card>

        <div class="people-footer">
            @if($personId)<x-hc.button variant="secondary" :href="route('people.show', ['locale' => $locale, 'center' => $centerId, 'person' => $personId])">{{ __('people.cancel') }}</x-hc.button>@endif
            <x-hc.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('people.save') }}</x-hc.button>
        </div>
    </form>
    @endif
</div>
