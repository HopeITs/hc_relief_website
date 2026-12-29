<div class="visit-screen">
    @php($v = $profile['visit'])
    @php($familyId = (int) $v['family_id'])
    @php($familyUrl = $fixed ? route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $familyId]) : null)
    <p class="visit-back"><a class="hc-btn hc-btn-ghost hc-btn-sm" href="{{ $familyUrl ?? route('visits.index', ['locale' => app()->getLocale()]) }}"><x-hc.icon name="arrow" :size="16" class="hc-back-icon"/>{{ $familyUrl ? __('visits.back_family') : __('visits.title') }}</a></p>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ $profile['type']['name'] ?? __('visits.visit') }}</p><h1>{{ $v['name'] ?: __('visits.visit') }}</h1>
            <p>@if(! $fixed)<span class="ltr">{{ $profile['family']['code'] ?? '' }}</span> @endif @include('livewire.visits.state', ['state' => $v['state']])</p></div>
        <div class="visit-actions">
            <x-attachments.button owner="visit" :id="$visitId" :center="$centerId" :count="$attachmentCount" :name="($profile['family']['code'] ?? '').' · '.($v['name'] ?? '')" size="" />
            @if($canManage)<x-hc.button icon="edit" :href="route('visits.edit', ['locale' => app()->getLocale(), 'center' => $centerId, 'visit' => $visitId])">{{ __('visits.edit') }}</x-hc.button>@endif
            @if($canDelete)<x-hc.button icon="trash" variant="secondary" wire:click="delete" wire:confirm="{{ __('visits.delete_confirm') }}">{{ __('visits.delete') }}</x-hc.button>@endif
        </div>
    </header>
    @if($fixed)<x-visits.fixed-line :title="$fixed['name'] ?? __('visits.fields.family')" :code="$fixed['code']" :code-href="$familyUrl" :facts="$fixed['facts']" :edit="$fixed['can_edit'] ? route('families.edit', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $familyId]) : null"/>@endif
    @if(session('visit_saved'))<div class="visit-notice"><x-hc.alert type="success">{{ session('visit_saved') }}</x-hc.alert></div>@endif
    @if($hasSurvey)
    <nav class="survey-tabs" role="tablist" aria-label="{{ __('visits.visit') }}">
        @foreach(['details' => __('survey.details_tab'), 'family' => __('survey.family_tab'), 'people' => __('survey.people_tab')] as $key => $text)
        <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class(['hc-btn', 'hc-btn-sm', $tab === $key ? 'hc-btn-primary' : 'hc-btn-secondary']) wire:click="$set('tab', '{{ $key }}')">{{ $text }}</button>
        @endforeach
    </nav>
    @endif
    @if($tab === 'family')
    <livewire:visits.family-survey-form :center="$centerId" :visit="$visitId" :key="'survey-'.$visitId" />
    @elseif($tab === 'people')
    <livewire:visits.person-survey-form :center="$centerId" :visit="$visitId" :key="'people-'.$visitId" />
    @else
    <div class="visit-sections">
        @if($answers !== [])<x-hc.card :title="__('survey.answers')">@include('livewire.visits.survey.summary', ['sections' => $answers, 'grid' => 'visit-details'])</x-hc.card>@endif
        <x-hc.card :title="__('visits.details')"><dl class="visit-details">
            <div><dt>{{ __('visits.fields.scheduled_on') }}</dt><dd>{{ $v['scheduled_on'] ?: '—' }}@if($v['scheduled_time']) <span class="ltr">· {{ $v['scheduled_time'] }}</span>@endif</dd></div>
            <div><dt>{{ __('visits.fields.visited_on') }}</dt><dd>{{ $v['visited_on'] ?: '—' }}</dd></div>
            @if($v['cancel_reason'] !== null || in_array($v['state'], ['cancelled', 'cancelled_final'], true))<div class="visit-wide"><dt>{{ __('visits.fields.cancel_reason') }}</dt><dd>{{ $v['cancel_reason'] ?: '—' }}</dd></div>@endif
            <div><dt>{{ __('visits.fields.team') }}</dt><dd>{{ collect($profile['visitors'])->pluck('name')->join('، ') ?: '—' }}</dd></div>
            <div><dt>{{ __('visits.fields.other_visitors') }}</dt><dd>{{ $v['other_visitors'] ?: '—' }}</dd></div>
            <div class="visit-wide"><dt>{{ __('visits.fields.links') }}</dt><dd>@if($profile['links'])<ul class="visit-links">@foreach($profile['links'] as $link)<li><a class="row-link ltr" href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">{{ $link['url'] }}</a></li>@endforeach</ul>@else—@endif</dd></div>
            <div class="visit-wide"><dt>{{ __('visits.fields.story') }}</dt><dd>{{ $v['story'] ?: '—' }}</dd></div>
            @if($profile['copied_from'])<div class="visit-wide"><dt>{{ __('visits.fields.copied_from') }}</dt><dd>{{ $profile['copied_from'] }}</dd></div>@endif
        </dl></x-hc.card>
        {{-- T14: archived desktop marks, read-only; renders nothing for visits without them. --}}
        <livewire:legacy-scoring.visit-score :center="$centerId" :visit="$visitId" :key="'legacy-score-'.$visitId" embedded />
    </div>
    @endif
    <livewire:attachments.panel />
</div>
