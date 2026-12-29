{{-- R11: the person file is one page like the family file: fixed information, "from the visit" with its switcher, the histories, the rest of the family. --}}
<div class="people-screen">
    @include('livewire.people.styles')
    @php
        $p = $profile['person']; $can = $profile['can']; $locale = app()->getLocale();
        $dash = fn ($v) => $v === null || $v === '' ? '—' : $v;
        $current = collect($profile['memberships'])->firstWhere('current', true);
        $status = collect($profile['statuses'])->first(fn ($s) => $s['is_current'] && $s['family_id'] === $profile['family_id']);
        $marital = collect($profile['marital'])->firstWhere('is_current', true);
        $familyUrl = fn ($id) => \Illuminate\Support\Facades\Route::has('families.show') && $can['families'] ? route('families.show', ['locale' => $locale, 'center' => $profile['center'], 'family' => $id]) : null;
    @endphp
    <header class="hc-page-head">
        <div>
            <p class="hc-eyebrow">{{ __('people.title') }}@if($current) · <span class="ltr">{{ $current['code'] }}</span>@endif</p>
            <h1>{{ $profile['name'] ?: '#'.$p['id'] }}</h1>
            @if($profile['name_en'])<p class="ltr" dir="ltr">{{ $profile['name_en'] }}</p>@endif
        </div>
        <div class="people-actions">
            <x-hc.record-export type="person" :center="$centerId" :id="$personId"/>
            <x-attachments.button owner="person" :id="$personId" :center="$centerId" :count="$attachmentCount" :name="$profile['name']" size="" />
            @if($current && $familyUrl($current['family_id']))<x-hc.button variant="secondary" :href="$familyUrl($current['family_id'])" icon="home-heart">{{ __('people.open_family') }}</x-hc.button>@endif
            @if($can['manage'])
                <x-hc.button wire:click="openMove" variant="secondary" icon="route">{{ __('people.move') }}</x-hc.button>
            @endif
        </div>
    </header>
    @if(session('people_saved'))<div class="people-notice"><x-hc.alert type="success">{{ session('people_saved') }}</x-hc.alert></div>@endif

    <div class="file-sections">
        <x-hc.card id="person-fixed" :title="__('record.fixed')" :subtitle="__('record.fixed_hint')">
            @if($can['manage'])<x-slot:actions><x-hc.button icon="edit" size="sm" variant="secondary" :href="route('people.edit', ['locale' => $locale, 'center' => $profile['center'], 'person' => $p['id']])">{{ __('record.edit_fixed') }}</x-hc.button></x-slot:actions> @endif
            <dl class="file-details">
                @foreach(['first_name', 'father_name', 'last_name'] as $f)<div><dt>{{ __('people.fields.'.$f) }}</dt><dd>{{ $dash($p[$f]) }}</dd></div>@endforeach
                @foreach(['first_name_en', 'father_name_en', 'last_name_en'] as $f)<div><dt>{{ __('people.fields.'.$f) }}</dt><dd class="ltr" dir="ltr">{{ $dash($p[$f]) }}</dd></div>@endforeach
                <div><dt>{{ __('people.fields.sex') }}</dt><dd>{{ $p['sex'] ? __('people.sex.'.$p['sex']) : '—' }}</dd></div>
                <div><dt>{{ __('people.fields.birth_date') }}</dt><dd>{{ \App\Services\People\PersonLabels::birth($p['birth_date']) }}@if($profile['age'] !== null) ({{ $profile['age'] }})@endif</dd></div>
                <div><dt>{{ __('people.fields.nationality_id') }}</dt><dd>{{ $dash($profile['nationality']) }}</dd></div>
                @if($can['view_contacts'])<div><dt>{{ __('people.fields.national_number') }}</dt><dd class="ltr">{{ $dash($p['national_number']) }}</dd></div>@endif
                <div><dt>{{ __('people.fields.is_educated') }}</dt><dd>{{ $p['is_educated'] === null ? '—' : ($p['is_educated'] ? __('people.yes') : __('people.no')) }}</dd></div>
                <div class="file-wide"><dt>{{ __('people.fields.notes') }}</dt><dd>{{ $dash($p['notes']) }}</dd></div>
            </dl>
            <h3 class="file-sub">{{ __('people.sections.education') }}</h3>
            @forelse($profile['educations'] as $position => $e)
                <p class="file-small">{{ __('people.education_n', ['n' => $position]) }}</p>
                <dl class="file-details">
                    <div><dt>{{ __('people.fields.education_level_id') }}</dt><dd>{{ $dash($e['level']) }}</dd></div>
                    <div><dt>{{ __('people.fields.education_type_id') }}</dt><dd>{{ $dash($e['type']) }}</dd></div>
                    <div><dt>{{ __('people.fields.education_field_id') }}</dt><dd>{{ $dash($e['field']) }}</dd></div>
                    <div class="file-wide"><dt>{{ __('people.fields.education_note') }}</dt><dd>{{ $dash($e['note']) }}</dd></div>
                </dl>
            @empty<p class="file-none">{{ __('people.no_records') }}</p>@endforelse
            <h3 class="file-sub">{{ __('people.sections.family') }}</h3>
            @if($current)
            <dl class="file-details">
                <div><dt>{{ __('people.fields.family_code') }}</dt><dd>@if($familyUrl($current['family_id']))<a class="row-link ltr" href="{{ $familyUrl($current['family_id']) }}">{{ $current['code'] }}</a>@else<span class="ltr">{{ $current['code'] }}</span>@endif</dd></div>
                <div><dt>{{ __('people.fields.relation_id') }}</dt><dd>{{ $dash($current['relation']) }}</dd></div>
                <div><dt>{{ __('people.fields.is_receiver') }}</dt><dd>@if($current['is_receiver'])<x-hc.badge tone="ok">{{ __('people.yes') }}</x-hc.badge>@else{{ __('people.no') }}@endif</dd></div>
                <div><dt>{{ __('people.fields.person_status_id') }}</dt><dd>{{ $dash($status['status'] ?? null) }}</dd></div>
                <div><dt>{{ __('people.fields.status_year') }}</dt><dd>{{ $dash($status['year'] ?? null) }}</dd></div>
                <div><dt>{{ __('people.fields.residence_id') }}</dt><dd>{{ $dash($status['residence'] ?? null) }}</dd></div>
                <div class="file-wide"><dt>{{ __('people.fields.address_text') }}</dt><dd>{{ $dash($status['address_text'] ?? null) }}</dd></div>
                @if(($status['support_source'] ?? null) || ($status['support_amount'] ?? null) || ($status['support_note'] ?? null))
                    <div><dt>{{ __('people.fields.support_amount') }}</dt><dd class="ltr">{{ $status['support_amount'] === null ? '—' : number_format((float) $status['support_amount'], 2) }}</dd></div>
                    <div><dt>{{ __('people.fields.support_period_id') }}</dt><dd>{{ $dash($status['support_period']) }}</dd></div>
                    <div class="file-wide"><dt>{{ __('people.fields.support_note') }}</dt><dd>{{ $dash($status['support_note']) }}</dd></div>
                @endif
                <div><dt>{{ __('people.fields.marital_status_id') }}</dt><dd>{{ $dash($marital['status'] ?? null) }}</dd></div>
            </dl>
            @else<x-hc.alert type="warning">{{ __('people.no_current_family') }}</x-hc.alert>@endif
        </x-hc.card>

        @if($can['visits'])<livewire:visits.from-visit :center-id="$centerId" :person-id="$personId" :key="'from-visit-'.$personId.'-'.$profile['family_id']"/>@endif

        @if($profile['family_id'] !== null && $can['families'])<section id="person-forms" aria-labelledby="person-forms-title"><h2 id="person-forms-title" class="file-section-title">{{ __('family-ui.forms') }}</h2><livewire:forms.family-panel :center-id="$centerId" :family-id="$profile['family_id']" :person-id="$personId" :key="'forms-'.$personId.'-'.$profile['family_id']"/></section>@endif

        <x-hc.card id="person-families" :title="__('people.sections.memberships')" flush>
            <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>
                @foreach(['family_code', 'relation_id', 'is_receiver', 'joined_on', 'left_on'] as $f)<th scope="col">{{ __('people.fields.'.$f) }}</th>@endforeach
            </tr></thead><tbody>
            @foreach($profile['memberships'] as $m)
                <tr wire:key="m-{{ $m['id'] }}">
                    <td data-label="{{ __('people.fields.family_code') }}"><span class="ltr">{{ $m['code'] }}</span> @if($m['current'])<x-hc.badge tone="ok">{{ __('people.current') }}</x-hc.badge>@elseif($m['archived'])<x-hc.badge>{{ __('people.archived_family') }}</x-hc.badge>@endif</td>
                    <td data-label="{{ __('people.fields.relation_id') }}">{{ $dash($m['relation']) }}</td>
                    <td data-label="{{ __('people.fields.is_receiver') }}">{{ $m['is_receiver'] ? __('people.yes') : __('people.no') }}</td>
                    <td data-label="{{ __('people.fields.joined_on') }}" class="ltr">{{ $dash($m['joined_on']) }}</td>
                    <td data-label="{{ __('people.fields.left_on') }}" class="ltr">{{ $dash($m['left_on']) }}</td>
                </tr>
            @endforeach
            </tbody></table></div>
        </x-hc.card>

        <x-hc.card id="person-statuses" :title="__('people.sections.status_history')" flush>
            <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>
                @foreach(['recorded_on', 'family_code', 'person_status_id', 'status_year', 'residence_id', 'support_amount', 'note'] as $f)<th scope="col">{{ __('people.fields.'.$f) }}</th>@endforeach
            </tr></thead><tbody>
            @forelse($profile['statuses'] as $s)
                <tr wire:key="s-{{ $s['id'] }}">
                    <td data-label="{{ __('people.fields.recorded_on') }}" class="ltr">{{ $dash($s['recorded_on']) }}</td>
                    <td data-label="{{ __('people.fields.family_code') }}"><span class="ltr">{{ $s['code'] }}</span></td>
                    <td data-label="{{ __('people.fields.person_status_id') }}">{{ $dash($s['status']) }} @if($s['is_current'])<x-hc.badge tone="ok">{{ __('people.current') }}</x-hc.badge>@endif</td>
                    <td data-label="{{ __('people.fields.status_year') }}">{{ $dash($s['year']) }}</td>
                    <td data-label="{{ __('people.fields.residence_id') }}">{{ $dash($s['residence']) }}@if($s['address_text']) · {{ $s['address_text'] }}@endif</td>
                    <td data-label="{{ __('people.fields.support_amount') }}" class="num">{{ $s['support_amount'] === null ? '—' : number_format((float) $s['support_amount'], 2) }}</td>
                    <td data-label="{{ __('people.fields.note') }}">{{ $dash($s['note']) }}</td>
                </tr>
            @empty<tr><td colspan="7" class="full"><x-hc.empty :title="__('people.no_records')"/></td></tr>@endforelse
            </tbody></table></div>
        </x-hc.card>

        <x-hc.card id="person-marital" :title="__('people.sections.marital_history')" flush>
            <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr><th scope="col">{{ __('people.fields.recorded_on') }}</th><th scope="col">{{ __('people.fields.marital_status_id') }}</th></tr></thead><tbody>
            @forelse($profile['marital'] as $h)
                <tr wire:key="h-{{ $h['id'] }}"><td data-label="{{ __('people.fields.recorded_on') }}" class="ltr">{{ $dash($h['recorded_on']) }}</td><td data-label="{{ __('people.fields.marital_status_id') }}">{{ $dash($h['status']) }} @if($h['is_current'])<x-hc.badge tone="ok">{{ __('people.current') }}</x-hc.badge>@endif</td></tr>
            @empty<tr><td colspan="2" class="full"><x-hc.empty :title="__('people.no_records')"/></td></tr>@endforelse
            </tbody></table></div>
        </x-hc.card>

        <x-hc.card id="person-work" :title="__('people.sections.work')" :subtitle="__('people.history_from_visits')" flush>
            <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>
                @foreach(['visited_on', 'kind', 'position', 'place', 'wage', 'business'] as $f)<th scope="col">{{ __('people.fields.'.$f) }}</th>@endforeach
            </tr></thead><tbody>
            @forelse($profile['work'] as $w)
                <tr><td data-label="{{ __('people.fields.visited_on') }}" class="ltr">{{ $dash($w['visited_on']) }}</td><td data-label="{{ __('people.fields.kind') }}">{{ $dash($w['kind']) }}</td><td data-label="{{ __('people.fields.position') }}">{{ $dash($w['position']) }}</td><td data-label="{{ __('people.fields.place') }}">{{ $dash($w['place']) }}</td><td data-label="{{ __('people.fields.wage') }}" class="num">{{ $w['wage'] === null ? '—' : number_format((float) $w['wage'], 2) }}</td><td data-label="{{ __('people.fields.business') }}">{{ $dash($w['business']) }}</td></tr>
            @empty<tr><td colspan="6" class="full"><x-hc.empty :title="__('people.no_records')"/></td></tr>@endforelse
            </tbody></table></div>
        </x-hc.card>

        <x-hc.card id="person-health" :title="__('people.sections.health')" :subtitle="__('people.history_from_visits')" flush>
            <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>
                @foreach(['visited_on', 'disease', 'category', 'degree', 'recovered', 'note'] as $f)<th scope="col">{{ __('people.fields.'.$f) }}</th>@endforeach
            </tr></thead><tbody>
            @forelse($profile['health'] as $h)
                <tr><td data-label="{{ __('people.fields.visited_on') }}" class="ltr">{{ $dash($h['visited_on']) }}</td><td data-label="{{ __('people.fields.disease') }}">{{ $dash($h['disease']) }}</td><td data-label="{{ __('people.fields.category') }}">{{ $dash($h['category']) }}</td><td data-label="{{ __('people.fields.degree') }}">{{ $dash($h['degree']) }}</td><td data-label="{{ __('people.fields.recovered') }}">{{ $h['recovered'] === null ? '—' : ($h['recovered'] ? __('people.yes') : __('people.no')) }}</td><td data-label="{{ __('people.fields.note') }}">{{ $dash($h['note']) }}</td></tr>
            @empty<tr><td colspan="6" class="full"><x-hc.empty :title="__('people.no_records')"/></td></tr>@endforelse
            </tbody></table></div>
        </x-hc.card>

        @if($profile['family_id'] !== null)
        <x-hc.card id="person-rest" :title="__('record.rest')" flush>
            <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>
                @foreach(['family-ui.person', 'family-ui.relation', 'record.age', 'record.birth', 'family-ui.state'] as $f)<th scope="col">{{ __($f) }}</th>@endforeach
            </tr></thead><tbody>
            @forelse($rest as $m)
                <tr wire:key="rest-{{ $m['id'] }}">
                    <td data-label="{{ __('family-ui.person') }}"><a class="row-link" href="{{ route('people.show', ['locale' => $locale, 'center' => $centerId, 'person' => $m['id']]) }}">{{ $m['name'] ?: '—' }}</a></td>
                    <td data-label="{{ __('family-ui.relation') }}">{{ $m['relation'] ?: ($m['is_receiver'] ? '' : '—') }}@if($m['is_receiver']) <x-hc.badge tone="ok">{{ __('family-ui.receiver') }}</x-hc.badge>@endif</td>
                    <td data-label="{{ __('record.age') }}">{{ $dash($m['age']) }}</td>
                    <td data-label="{{ __('record.birth') }}">{{ \App\Services\People\PersonLabels::birth($m['birth_date']) }}</td>
                    <td data-label="{{ __('family-ui.state') }}">{{ $dash($m['status']) }}</td>
                </tr>
            @empty<tr><td colspan="5" class="full"><x-hc.empty :title="__('record.rest_none')"/></td></tr>@endforelse
            </tbody></table></div>
        </x-hc.card>
        @endif

        @if($can['delete'])
        <x-hc.card id="person-archive" :title="__('record.archive_title')" :subtitle="__('record.archive_hint')" flush>
            <x-slot:actions><x-hc.button icon="trash" size="sm" variant="danger" wire:click="archive" wire:confirm="{{ __('people.delete_confirm', ['name' => $profile['name']]) }}">{{ __('people.delete') }}</x-hc.button></x-slot:actions>
        </x-hc.card>
        @endif
    </div>

    @if($moving)
    <x-hc.drawer id="people-move" :title="__('people.move_title', ['name' => $profile['name']])">
        <form wire:submit="move">
            @if($current)<p class="hc-hint">{{ __('people.move_hint', ['code' => $current['code']]) }}</p>@endif
            <x-hc.field :label="__('people.family_search')" for="move-family" :error="$errors->first('family_id')">
                <input id="move-family" type="search" class="hc-input ltr" wire:model.live.debounce.300ms="familySearch" maxlength="10" autocomplete="off">
            </x-hc.field>
            <div class="people-picks" role="group" aria-label="{{ __('people.choose_family') }}">
                @forelse($candidates as $c)<button type="button" class="hc-chip ltr" wire:key="mv-{{ $c->id }}" wire:click="chooseFamily({{ $c->id }})" aria-pressed="{{ $toFamilyId === $c->id ? 'true' : 'false' }}">{{ $c->code }}</button>@empty<p class="people-small">{{ __('people.no_records') }}</p>@endforelse
            </div>
            <x-hc.field :label="__('people.move_status')" for="move-status" :error="$errors->first('status.person_status_id')" required>
                <select id="move-status" class="hc-select" wire:model="moveStatusId" required><option value="">—</option>@foreach($lists['person_statuses'] ?? [] as $o)<option value="{{ $o['id'] }}">{{ $o['label'] }}</option>@endforeach</select>
            </x-hc.field>
            <x-hc.field :label="__('people.fields.relation_id')" for="move-relation" :error="$errors->first('membership.relation_id')">
                <select id="move-relation" class="hc-select" wire:model="moveRelationId"><option value="">—</option>@foreach($lists['relations'] ?? [] as $o)<option value="{{ $o['id'] }}">{{ $o['label'] }}</option>@endforeach</select>
            </x-hc.field>
            <div class="people-footer"><x-hc.button icon="x" variant="secondary" wire:click="close">{{ __('people.cancel') }}</x-hc.button><x-hc.button icon="route" type="submit" :disabled="$toFamilyId === null" wire:loading.attr="disabled">{{ __('people.move_confirm') }}</x-hc.button></div>
        </form>
    </x-hc.drawer>
    @endif
    <livewire:attachments.panel />
</div>
