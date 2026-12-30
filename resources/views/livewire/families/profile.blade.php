{{-- R10: the family file is one page: fixed information, the members, "from the visit" with its switcher, then every other section. --}}
<div class="family-screen">
    @include('livewire.families.styles')
    @vite('resources/js/family-map.js')
    @php
        $locale = app()->getLocale();
        $dash = fn ($v) => $v === null || $v === '' ? '—' : $v;
        $has = fn (string $section) => in_array($section, $sections, true);
        $flags = collect($profile['flags'])->keyBy('flag');
        $pick = fn ($ar, $en) => $locale === 'ar' ? $ar : ($en ?: $ar);
    @endphp
    <header class="hc-page-head">
        <div>
            <p class="hc-eyebrow">{{ __('family-ui.file') }}</p>
            <h1 class="ltr">{{ $family['full_code'] ?? $family['code'] }}</h1>
            <div class="file-facts">
                <span>{{ $labels['area_id'] ?? __('family-ui.none') }}</span>
                @if($membersCount !== null)<span class="muted">{{ __('record.members_count', ['count' => $membersCount]) }}</span>@endif
                @if($funding)<x-hc.badge tone="ok">{{ __('record.active_with', ['program' => $pick($funding->program_ar, $funding->program_en), 'partner' => $pick($funding->partner_ar, $funding->partner_en)]) }}</x-hc.badge>@else<x-hc.badge>{{ __('record.inactive') }}</x-hc.badge>@endif
            </div>
        </div>
        <div class="family-actions">
            <x-hc.button icon="back" variant="secondary" :href="route('families.index', ['locale' => $locale])">{{ __('family-ui.back') }}</x-hc.button>
            @if($can['card'])<x-hc.button icon="printer" variant="secondary" :href="route('families.card', ['locale' => $locale, 'center' => $centerId, 'family' => $familyId])" target="_blank">{{ __('family-ui.qr_card') }}</x-hc.button>@endif
            <livewire:desk.follow :record="'f:'.$familyId" :center="$centerId" :key="'follow-f-'.$familyId"/>
            <x-hc.record-export type="family" :center="$centerId" :id="$familyId"/>
            <x-attachments.button owner="family" :id="$familyId" :center="$centerId" :count="$attachmentCount" :name="$family['code']" size="" />
            @if($can['fill'])<x-hc.button icon="clipboard" wire:click="startSurvey" wire:loading.attr="disabled">{{ __('survey.fill_today') }}</x-hc.button>@endif
        </div>
    </header>
    @if(session('family_saved'))<div class="family-notice"><x-hc.alert type="success">{{ session('family_saved') }}</x-hc.alert></div>@endif

    <div class="file-sections" @if($tab !== 'overview' && $has($tab)) x-data x-init="$nextTick(() => document.getElementById(@js('family-'.$tab))?.scrollIntoView())" @endif>
        <x-hc.card id="family-overview" :title="__('record.fixed')" :subtitle="__('record.fixed_hint')">
            @if($can['manage'])<x-slot:actions><x-hc.button icon="edit" size="sm" variant="secondary" :href="route('families.edit', ['locale' => $locale, 'center' => $centerId, 'family' => $familyId])">{{ __('family-ui.edit') }}</x-hc.button></x-slot:actions> @endif
            <dl class="file-details">
                @foreach(['code', 'city_id', 'booklet_number', 'denomination_id', 'area_id', 'address', 'building_no', 'floor'] as $field)<div><dt>{{ __('families.fields.'.$field) }}</dt><dd>{{ $dash($labels[$field] ?? (str_ends_with($field, '_id') ? null : $family[$field])) }}</dd></div>@endforeach
                @if($profile['can_view_contacts'])@foreach(['mobile', 'mobile_2', 'landline'] as $field)<div><dt>{{ __('families.fields.'.$field) }}</dt><dd class="ltr">{{ $dash($family[$field]) }}</dd></div>@endforeach @endif
                <div><dt>{{ __('families.fields.visit_suitable') }}</dt><dd>{{ $family['visit_suitable'] === null ? '—' : __($family['visit_suitable'] ? 'tables.yes' : 'tables.no') }}</dd></div>
                <div><dt>{{ __('families.fields.lives_with_other_family') }}</dt><dd>{{ __($family['lives_with_other_family'] ? 'tables.yes' : 'tables.no') }}</dd></div>
                @foreach(['notes', 'partner_notes'] as $field)<div class="file-wide"><dt>{{ __('families.fields.'.$field) }}</dt><dd dir="auto">{{ $dash($family[$field]) }}</dd></div>@endforeach
            </dl>
            <h3 class="file-sub">{{ __('family-ui.location') }}</h3>
            <dl class="file-details">@foreach(['latitude', 'longitude'] as $field)<div><dt>{{ __('families.fields.'.$field) }}</dt><dd class="ltr">{{ $dash($family[$field]) }}</dd></div>@endforeach</dl>
            @if($family['latitude'] !== null && $family['longitude'] !== null)@include('livewire.families.map', ['latitude' => $family['latitude'], 'longitude' => $family['longitude'], 'editable' => false])@endif
        </x-hc.card>

        @if($has('people'))@include('livewire.families.records', ['section' => 'people'])@endif

        @if($has('visits'))<livewire:visits.from-visit :center-id="$centerId" :family-id="$familyId" :key="'from-visit-'.$familyId"/>@endif

        <section id="family-forms" aria-labelledby="family-forms-title"><h2 id="family-forms-title" class="file-section-title">{{ __('family-ui.forms') }}</h2><livewire:forms.family-panel :center-id="$centerId" :family-id="$familyId" :key="'forms-'.$centerId.'-'.$familyId"/></section>

        <section id="family-funding"><livewire:funding.panel :center-id="$centerId" :family-id="$familyId" :key="'funding-'.$centerId.'-'.$familyId"/></section>

        @foreach(['payouts', 'visits', 'complaints'] as $section)@if($has($section))@include('livewire.families.records', ['section' => $section])@endif @endforeach

        <x-hc.card id="family-history" :title="__('family-ui.flags')" :subtitle="__('family-ui.flag_note_hint')" flush>
            <div class="hc-card-body"><div class="file-flags">
                @foreach(\App\Services\Families\FamilyFlags::FLAGS as $flag)
                @php($saved = $flags[$flag] ?? null)
                <div class="file-flag" wire:key="flag-{{ $flag }}">
                    <div class="file-flag-head"><strong>{{ __('families.flags.'.$flag) }}</strong><x-hc.badge :tone="($saved['is_on'] ?? false) ? 'ok' : 'neutral'">{{ __(($saved['is_on'] ?? false) ? 'family-ui.on' : 'family-ui.off') }}</x-hc.badge></div>
                    @if($saved && $saved['set_on'])<span class="muted file-small"><span class="ltr">{{ substr($saved['set_on'], 0, 10) }}</span>@if($by = $actors[$saved['set_by_account_id']] ?? $saved['set_by_legacy_name']) · {{ $by }}@endif</span>@endif
                    <p dir="auto">{{ $saved['note'] ?? '' }}</p>
                    @if($can['manage'])<x-hc.button icon="edit" size="sm" variant="secondary" wire:click="editFlag('{{ $flag }}')" aria-label="{{ __('record.flag_edit_label', ['flag' => __('families.flags.'.$flag)]) }}">{{ __('record.flag_edit') }}</x-hc.button>@endif
                </div>
                @endforeach
            </div>
            <h3 class="file-sub">{{ __('family-ui.history') }}</h3></div>
            <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>@foreach(['date', 'state', 'note', 'actor'] as $key)<th scope="col">{{ __('family-ui.'.$key) }}</th>@endforeach</tr></thead><tbody>
                @forelse($history as $event)<tr wire:key="event-{{ $event->id }}"><td data-label="{{ __('family-ui.date') }}"><span class="ltr">{{ $event->occurred_at ? substr($event->occurred_at, 0, 16) : '—' }}</span></td><td data-label="{{ __('family-ui.state') }}">{{ __('families.flags.'.$event->flag) }} · {{ __($event->is_on ? 'family-ui.on' : 'family-ui.off') }}</td><td data-label="{{ __('family-ui.note') }}">{{ $dash($event->note) }}</td><td data-label="{{ __('family-ui.actor') }}">{{ $actors[$event->account_id] ?? __('family-ui.unknown_actor') }}</td></tr>
                @empty<tr><td colspan="4" class="full"><x-hc.empty :title="__('family-ui.empty')"/></td></tr>@endforelse
            </tbody></table></div>
            <x-hc.live-pager :rows="$history"/>
        </x-hc.card>

        <x-hc.card id="family-cohabitations" :title="__('family-ui.cohabitations')">
            @if($can['manage'])<x-slot:actions><x-hc.button icon="route" size="sm" variant="secondary" wire:click="openLink">{{ __('record.link_family') }}</x-hc.button></x-slot:actions> @endif
            @forelse($profile['cohabitations'] as $link)<div class="family-linked" wire:key="link-{{ $link['id'] }}"><div><a class="row-link ltr" href="{{ route('families.show', ['locale' => $locale, 'center' => $centerId, 'family' => $link['family_id']]) }}">{{ $link['code'] }}</a><p>{{ $link['note'] }}</p></div>@if($can['manage'])<x-hc.button icon="x" variant="secondary" size="sm" wire:click="unlinkFamily({{ $link['family_id'] }})" wire:confirm="{{ __('family-ui.unlink_confirm') }}">{{ __('family-ui.unlink') }}</x-hc.button>@endif</div>
            @empty<p class="file-none">{{ __('family-ui.empty') }}</p>@endforelse
        </x-hc.card>
    </div>

    @if($can['manage'] && in_array($window, \App\Services\Families\FamilyFlags::FLAGS, true))
    <x-hc.drawer id="family-flag-window" :title="__('families.flags.'.$window)">
        <form wire:submit="saveFlag('{{ $window }}')">
            <label class="family-check"><input type="checkbox" wire:model="flagStates.{{ $window }}"><strong>{{ __('family-ui.on') }}</strong></label>
            <x-hc.field :label="__('family-ui.note')" :for="'flag-note-'.$window" :error="$errors->first('flag_'.$window)"><textarea id="flag-note-{{ $window }}" class="hc-textarea" rows="4" wire:model="flagNotes.{{ $window }}" maxlength="65535"></textarea></x-hc.field>
            <div class="family-footer"><x-hc.button icon="x" variant="secondary" wire:click="close">{{ __('family-ui.cancel') }}</x-hc.button><x-hc.button icon="check" type="submit" wire:loading.attr="disabled">{{ __('family-ui.flag_save') }}</x-hc.button></div>
        </form>
    </x-hc.drawer>
    @elseif($can['manage'] && $window === 'link')
    <x-hc.drawer id="family-link-window" :title="__('record.link_family')">
        <form wire:submit="linkFamily">
            <x-hc.field :label="__('family-ui.other_code')" for="other-family-code" :error="$errors->first('otherFamily') ?: $errors->first('other_family_id')">
                <input id="other-family-code" type="search" class="hc-input" wire:model.live.debounce.300ms="relatedSearch" maxlength="10" autocomplete="off">
            </x-hc.field>
            <div role="group" aria-label="{{ __('family-ui.other_code') }}">@foreach($candidates as $candidate)<button type="button" class="family-candidate" wire:key="candidate-{{ $candidate['id'] }}" aria-pressed="{{ $otherFamily === $candidate['id'] ? 'true' : 'false' }}" wire:click="$set('otherFamily', {{ $candidate['id'] }})">{{ $candidate['code'] }}</button>@endforeach</div>
            <x-hc.field :label="__('family-ui.note')" for="cohabitation-note" :error="$errors->first('note')"><textarea id="cohabitation-note" class="hc-textarea" rows="2" wire:model="cohabitationNote" maxlength="65535"></textarea></x-hc.field>
            <div class="family-footer"><x-hc.button icon="x" variant="secondary" wire:click="close">{{ __('family-ui.cancel') }}</x-hc.button><x-hc.button icon="route" type="submit" wire:loading.attr="disabled">{{ __('family-ui.link') }}</x-hc.button></div>
        </form>
    </x-hc.drawer>
    @endif
    <livewire:attachments.panel />
</div>
