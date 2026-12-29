{{-- R13: one new member: what is required in view, the rest on demand. --}}
@php
    $m = "members.$i";
    $input = fn (string $path, string $list, string $label, bool $required = false) => ['model' => "$m.$path", 'options' => $personLists[$list] ?? [], 'id' => "m$i-".str_replace('.', '-', $path), 'required' => $required,
        'label' => __('people.fields.'.$label), 'error' => $err("$m.$path"), 'hint' => $note("$m.$path")];
    $educated = (string) $member['identity']['is_educated'] === '1';
@endphp
<x-hc.card :id="'member-'.$i" class="entry-member" wire:key="member-{{ $i }}" :title="trim($member['identity']['first_name'].' '.$member['identity']['last_name']) ?: __('entry.member_n', ['n' => $i + 1])">
    <x-slot:actions><x-hc.button size="sm" variant="secondary" icon="x" wire:click="removeMember({{ $i }})" wire:confirm="{{ __('entry.remove_member_confirm') }}">{{ __('entry.remove_member') }}</x-hc.button></x-slot:actions>
    <div class="entry-grid">
        @foreach(['first_name', 'father_name', 'last_name'] as $f)
        <x-hc.field :label="__('people.fields.'.$f)" :for="'m'.$i.'-'.$f" :error="$err($m.'.identity.'.$f)" required><input id="m{{ $i }}-{{ $f }}" class="hc-input" maxlength="60" required wire:model.live.blur="{{ $m }}.identity.{{ $f }}" aria-invalid="{{ $err($m.'.identity.'.$f) ? 'true' : 'false' }}"></x-hc.field>
        @endforeach
        <x-hc.field :label="__('people.fields.sex')" :for="'m'.$i.'-sex'" :error="$err($m.'.identity.sex')" required><select id="m{{ $i }}-sex" class="hc-select" wire:model.live="{{ $m }}.identity.sex"><option value="">—</option><option value="male">{{ __('people.sex.male') }}</option><option value="female">{{ __('people.sex.female') }}</option></select></x-hc.field>
        <x-hc.field :label="__('people.fields.birth_date')" :for="'m'.$i.'-birth'" :error="$err($m.'.identity.birth_date')" required><input id="m{{ $i }}-birth" type="date" class="hc-input ltr" min="1900-01-01" max="{{ now()->toDateString() }}" wire:model.live.blur="{{ $m }}.identity.birth_date"></x-hc.field>
        @include('livewire.people.select', $input('identity.nationality_id', 'nationalities', 'nationality_id', true))
        @if($contacts)<x-hc.field :label="__('people.fields.national_number')" :for="'m'.$i.'-nn'" :error="$err($m.'.identity.national_number')" :hint="$note($m.'.identity.national_number')"><input id="m{{ $i }}-nn" class="hc-input ltr" inputmode="numeric" maxlength="20" wire:model.live.blur="{{ $m }}.identity.national_number"></x-hc.field>@endif
        @include('livewire.people.select', $input('membership.relation_id', 'relations', 'relation_id', ! $member['membership']['is_receiver']))
        @include('livewire.people.select', $input('status.person_status_id', 'person_statuses', 'person_status_id', true))
        @include('livewire.people.select', $input('marital.marital_status_id', 'marital_statuses', 'marital_status_id', true))
        <x-hc.field :label="__('people.fields.is_educated')" :for="'m'.$i.'-educated'" :error="$err($m.'.identity.is_educated')" required><select id="m{{ $i }}-educated" class="hc-select" wire:model.live="{{ $m }}.identity.is_educated"><option value="">—</option><option value="1">{{ __('people.yes') }}</option><option value="0">{{ __('people.no') }}</option></select></x-hc.field>
        @if($educated)
        @include('livewire.people.select', $input('educations.1.education_level_id', 'education_levels', 'education_level_id', true))
        @include('livewire.people.select', $input('educations.1.education_type_id', 'education_types', 'education_type_id', true))
        @endif
        <label class="hc-check entry-all"><input type="checkbox" wire:model.live="{{ $m }}.membership.is_receiver"><span>{{ __('people.fields.is_receiver') }}</span></label>
        @if($familyId !== null && $member['membership']['is_receiver'] && $current = collect($registered)->firstWhere('is_receiver', true))<p class="hc-hint entry-all">{{ __('people.receiver_hint', ['name' => $current['name']]) }}</p>@endif
    </div>
    <x-entry.more :part="'m'.$i.'-more'" :open="$isOpen('m'.$i.'-more')" :label="__('entry.more')">
        <div class="entry-grid">
            @foreach(['first_name_en', 'father_name_en', 'last_name_en'] as $f)<x-hc.field :label="__('people.fields.'.$f)" :for="'m'.$i.'-'.$f" :error="$err($m.'.identity.'.$f)"><input id="m{{ $i }}-{{ $f }}" class="hc-input ltr" dir="ltr" maxlength="60" wire:model.live.blur="{{ $m }}.identity.{{ $f }}"></x-hc.field>@endforeach
            @if($educated)
            @include('livewire.people.select', $input('educations.1.education_field_id', 'education_fields', 'education_field_id'))
            <x-hc.field class="entry-2" :label="__('people.fields.education_note')" :for="'m'.$i.'-e1-note'" :error="$err($m.'.educations.1.note')"><input id="m{{ $i }}-e1-note" class="hc-input" maxlength="100" wire:model.live.blur="{{ $m }}.educations.1.note"></x-hc.field>
            <p class="entry-sub entry-all">{{ __('people.education_n', ['n' => 2]) }}</p>
            @include('livewire.people.select', $input('educations.2.education_level_id', 'education_levels', 'education_level_id'))
            @include('livewire.people.select', $input('educations.2.education_type_id', 'education_types', 'education_type_id'))
            @include('livewire.people.select', $input('educations.2.education_field_id', 'education_fields', 'education_field_id'))
            <x-hc.field class="entry-all" :label="__('people.fields.education_note')" :for="'m'.$i.'-e2-note'" :error="$err($m.'.educations.2.note')"><input id="m{{ $i }}-e2-note" class="hc-input" maxlength="100" wire:model.live.blur="{{ $m }}.educations.2.note"></x-hc.field>
            @endif
            <x-hc.field :label="__('people.fields.status_year')" :for="'m'.$i.'-year'" :error="$err($m.'.status.status_year')"><input id="m{{ $i }}-year" type="number" class="hc-input ltr" min="1900" max="{{ now()->year + 1 }}" wire:model.live.blur="{{ $m }}.status.status_year"></x-hc.field>
            @include('livewire.people.select', $input('status.residence_id', 'residences', 'residence_id'))
            <x-hc.field :label="__('people.fields.address_text')" :for="'m'.$i.'-address'" :error="$err($m.'.status.address_text')"><input id="m{{ $i }}-address" class="hc-input" maxlength="200" wire:model.live.blur="{{ $m }}.status.address_text"></x-hc.field>
            <label class="hc-check entry-all"><input type="checkbox" wire:model.live="{{ $m }}.givesSupport"><span>{{ __('people.support_question') }}</span></label>
            @if($member['givesSupport'])
            <x-hc.field :label="__('people.fields.support_amount')" :for="'m'.$i.'-amount'" :error="$err($m.'.status.support_amount')"><input id="m{{ $i }}-amount" type="number" min="0" step="0.01" class="hc-input ltr" wire:model.live.blur="{{ $m }}.status.support_amount"></x-hc.field>
            @include('livewire.people.select', $input('status.support_period_id', 'aid_periods', 'support_period_id'))
            <x-hc.field :label="__('people.fields.support_note')" :for="'m'.$i.'-support-note'" :error="$err($m.'.status.support_note')"><input id="m{{ $i }}-support-note" class="hc-input" maxlength="255" wire:model.live.blur="{{ $m }}.status.support_note"></x-hc.field>
            @endif
            <x-hc.field class="entry-all" :label="__('people.fields.notes')" :for="'m'.$i.'-notes'" :error="$err($m.'.identity.notes')"><textarea id="m{{ $i }}-notes" class="hc-textarea" rows="3" dir="auto" wire:model.live.blur="{{ $m }}.identity.notes"></textarea></x-hc.field>
        </div>
    </x-entry.more>
    @if($recording)
    <x-entry.more :part="'m'.$i.'-survey'" :open="$isOpen('m'.$i.'-survey')" :label="__('entry.health_work')">
        <div class="visit-screen">@include('livewire.visits.survey.person', ['form' => $member['survey'], 'root' => $m.'.survey', 'idp' => 'm'.$i, 'who' => 'm'.$i, 'sex' => $member['identity']['sex'], 'rail' => false, 'editable' => true, 'compare' => null])</div>
    </x-entry.more>
    @endif
</x-hc.card>
