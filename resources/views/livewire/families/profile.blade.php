<div class="family-screen">
    @include('livewire.families.styles')
    @vite('resources/js/family-map.js')
    @php($family=$profile['family'])
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('family-ui.file') }}</p><h1 class="ltr">{{ $family['full_code'] ?? $family['code'] }}</h1><p>{{ $labels['area_id'] ?? __('family-ui.none') }}</p></div><div class="family-actions"><x-hc.button icon="back" variant="secondary" :href="route('families.index',['locale'=>app()->getLocale()])">{{ __('family-ui.back') }}</x-hc.button>@if($canCard)<x-hc.button icon="printer" variant="secondary" :href="route('families.card',['locale'=>app()->getLocale(),'center'=>$centerId,'family'=>$familyId])" target="_blank">{{ __('family-ui.qr_card') }}</x-hc.button>@endif
<x-hc.record-export type="family" :center="$centerId" :id="$familyId"/><x-attachments.button owner="family" :id="$familyId" :center="$centerId" :count="$attachmentCount" :name="$family['code']" size="" />@if($canManage)<x-hc.button icon="edit" :href="route('families.edit',['locale'=>app()->getLocale(),'center'=>$centerId,'family'=>$familyId])">{{ __('family-ui.edit') }}</x-hc.button>@endif</div></header>
    @if(session('family_saved'))<div class="family-notice"><x-hc.alert type="success">{{ session('family_saved') }}</x-hc.alert></div>@endif
    <nav class="family-tabs" role="tablist" aria-label="{{ __('family-ui.file') }}">@foreach($tabs as $key)<button type="button" class="family-tab" role="tab" id="family-tab-{{ $key }}" aria-controls="family-tab-content" aria-selected="{{ $tab===$key?'true':'false' }}" wire:click="selectTab('{{ $key }}')">{{ __('family-ui.'.$key) }}</button>@endforeach</nav>
    <div role="tabpanel" id="family-tab-content" aria-labelledby="family-tab-{{ $tab }}" class="family-sections">
    @if($tab==='overview')
        <x-hc.card :title="__('family-ui.basics')"><dl class="family-details">
        @foreach(['code','booklet_number','denomination_id','area_id','address','building_no','floor'] as $field)<div><dt>{{ __('families.fields.'.$field) }}</dt><dd>{{ $labels[$field] ?? ($family[$field] === null || $family[$field] === '' ? '—' : $family[$field]) }}</dd></div>@endforeach
        <div><dt>{{ __('families.fields.lives_with_other_family') }}</dt><dd>{{ $family['lives_with_other_family']?__('tables.yes'):__('tables.no') }}</dd></div>
        @if($profile['can_view_contacts'])@foreach(['mobile','mobile_2','landline'] as $field)<div><dt>{{ __('families.fields.'.$field) }}</dt><dd class="ltr">{{ $family[$field] ?: '—' }}</dd></div>@endforeach @endif
        @foreach(['notes','partner_notes'] as $field)<div class="family-wide"><dt>{{ __('families.fields.'.$field) }}</dt><dd>{{ $family[$field] ?: '—' }}</dd></div>@endforeach
        </dl></x-hc.card>
        @if($canSurveys)
        <x-hc.card :title="__('survey.latest')">
            <p class="hc-hint" style="margin-block-end:12px">@if($survey){{ __('survey.latest_on', ['date' => $survey['date']]) }}@else{{ __('survey.latest_none') }}@endif</p>
            @if($survey)@include('livewire.visits.survey.summary', ['sections' => $survey['sections'], 'grid' => 'family-details'])@endif
            <div class="family-actions" style="margin-block-start:14px">
                @if($canFill)<x-hc.button icon="edit" size="sm" wire:click="startSurvey" wire:loading.attr="disabled">{{ __('survey.fill_today') }}</x-hc.button>@endif
                @if($canAddMember)<x-hc.button icon="plus" size="sm" variant="secondary" :href="route('people.create', ['locale' => app()->getLocale(), 'family' => $familyId])">{{ __('survey.add_person') }}</x-hc.button>@endif
                @if($survey)<x-hc.button size="sm" variant="secondary" :href="route('visits.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'visit' => $survey['id']])">{{ __('survey.open_visit') }}</x-hc.button>@endif
            </div>
        </x-hc.card>
        @endif
        <x-hc.card :title="__('family-ui.location')"><dl class="family-details"><div><dt>{{ __('families.fields.latitude') }}</dt><dd class="ltr">{{ $family['latitude'] ?? '—' }}</dd></div><div><dt>{{ __('families.fields.longitude') }}</dt><dd class="ltr">{{ $family['longitude'] ?? '—' }}</dd></div></dl>
            @if($family['latitude']!==null && $family['longitude']!==null)@include('livewire.families.map',['latitude'=>$family['latitude'],'longitude'=>$family['longitude'],'editable'=>false])@endif
        </x-hc.card>
        <x-hc.card :title="__('family-ui.flags')"><p class="hc-hint" style="margin-block-end:16px">{{ __('family-ui.flag_note_hint') }}</p><div class="family-flags">
            @php($savedFlags=collect($profile['flags'])->keyBy('flag'))
            @foreach(\App\Services\Families\FamilyFlags::FLAGS as $flag)
            <div class="family-flag" wire:key="flag-{{ $flag }}">
                @if($canManage)<form wire:submit="saveFlag('{{ $flag }}')"><label class="family-check"><input type="checkbox" wire:model="flagStates.{{ $flag }}"><strong>{{ __('families.flags.'.$flag) }}</strong></label><x-hc.field :label="__('family-ui.note')" :for="'flag-note-'.$flag"><textarea id="flag-note-{{ $flag }}" class="hc-textarea" rows="2" wire:model="flagNotes.{{ $flag }}" maxlength="65535"></textarea></x-hc.field>@error('flag_'.$flag)<p class="hc-error" role="alert">{{ $message }}</p>@enderror<div class="family-footer"><x-hc.button icon="check" size="sm" type="submit" wire:loading.attr="disabled">{{ __('family-ui.flag_save') }}</x-hc.button></div></form>
                @else<strong>{{ __('families.flags.'.$flag) }}</strong><x-hc.badge :tone="($savedFlags[$flag]['is_on']??false)?'ok':'neutral'">{{ ($savedFlags[$flag]['is_on']??false)?__('family-ui.on'):__('family-ui.off') }}</x-hc.badge><p>{{ $savedFlags[$flag]['note']??'' }}</p>@endif
            </div>@endforeach
        </div></x-hc.card>
        <x-hc.card :title="__('family-ui.cohabitations')">
            @forelse($profile['cohabitations'] as $link)<div class="family-linked" wire:key="link-{{ $link['id'] }}"><div><a class="row-link ltr" href="{{ route('families.show',['locale'=>app()->getLocale(),'center'=>$centerId,'family'=>$link['family_id']]) }}">{{ $link['code'] }}</a><p>{{ $link['note'] }}</p></div>@if($canManage)<x-hc.button icon="x" variant="secondary" size="sm" wire:click="unlinkFamily({{ $link['family_id'] }})" wire:confirm="{{ __('family-ui.unlink_confirm') }}">{{ __('family-ui.unlink') }}</x-hc.button>@endif</div>@empty<p class="family-small">{{ __('family-ui.empty') }}</p>@endforelse
            @if($canManage)<form wire:submit="linkFamily" style="margin-block-start:18px"><div class="family-form-grid"><x-hc.field :label="__('family-ui.other_code')" for="other-family-code"><input id="other-family-code" type="search" class="hc-input" wire:model.live.debounce.300ms="relatedSearch" maxlength="10" autocomplete="off">@foreach($candidates as $candidate)<button type="button" class="family-candidate" aria-pressed="{{ $otherFamily===$candidate['id']?'true':'false' }}" wire:click="$set('otherFamily',{{ $candidate['id'] }})">{{ $candidate['code'] }}</button>@endforeach @error('otherFamily')<p class="hc-error" role="alert">{{ $message }}</p>@enderror @error('other_family_id')<p class="hc-error" role="alert">{{ $message }}</p>@enderror</x-hc.field><x-hc.field :label="__('family-ui.note')" for="cohabitation-note" :error="$errors->first('note')"><textarea id="cohabitation-note" class="hc-textarea" rows="2" wire:model="cohabitationNote" maxlength="65535"></textarea></x-hc.field></div><div class="family-footer"><x-hc.button icon="route" type="submit" wire:loading.attr="disabled">{{ __('family-ui.link') }}</x-hc.button></div></form>@endif
        </x-hc.card>
    @elseif($tab==='funding')
        <livewire:funding.panel :center-id="$centerId" :family-id="$familyId" :key="'funding-'.$centerId.'-'.$familyId"/>
    @elseif($tab==='forms')
        <livewire:forms.family-panel :center-id="$centerId" :family-id="$familyId" :key="'forms-'.$centerId.'-'.$familyId"/>
    @elseif($tab==='history')
        <x-hc.card :title="__('family-ui.history')" flush><div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>@foreach(['date','state','note','actor'] as $key)<th>{{ __('family-ui.'.$key) }}</th>@endforeach</tr></thead><tbody>@forelse($history as $event)<tr><td>{{ $event->occurred_at }}</td><td>{{ __('families.flags.'.$event->flag) }} · {{ $event->is_on?__('family-ui.on'):__('family-ui.off') }}</td><td>{{ $event->note }}</td><td>{{ $actors[$event->account_id]??__('family-ui.unknown_actor') }}</td></tr>@empty<tr><td colspan="4"><x-hc.empty :title="__('family-ui.empty')"/></td></tr>@endforelse</tbody></table></div><x-hc.live-pager :rows="$history"/></x-hc.card>
    @else
        @include('livewire.families.records')
    @endif
    </div>
    <livewire:attachments.panel />
</div>
