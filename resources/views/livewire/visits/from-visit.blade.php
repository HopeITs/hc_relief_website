{{-- R10, R11: one visit at a time inside a family or person file. Changing the visit never leaves the page. --}}
<section class="hc-card file-visit" id="{{ $personId === null ? 'family' : 'person' }}-from-visit" aria-labelledby="from-visit-title">
    @php($day = fn ($v) => $v->happens_on ? substr((string) $v->happens_on, 0, 10) : __('record.no_date'))
    <header class="hc-card-head"><div><h2 id="from-visit-title">{{ __('record.from_visit') }}</h2><p class="muted file-small">{{ __('record.from_visit_hint') }}</p></div></header>
    <div class="hc-card-body">
    @if($current === null)
        <x-hc.empty :title="__($personId === null ? 'record.no_visits' : 'record.no_visits_person')"/>
    @else
        @php($v = $profile['visit'])
        <div class="file-switch">
            {{-- aria-disabled, not disabled: the focus stays on the button when it reaches the first or last visit. --}}
            <button type="button" class="hc-btn hc-btn-secondary" @if($older) wire:click="show({{ $older->id }})" @else aria-disabled="true" @endif><x-hc.icon name="chevron" :size="18" class="file-older"/>{{ __('record.older') }}</button>
            <div class="file-choose">
                <label class="hc-label" for="file-visit-choice">{{ __('record.choose') }} <span class="muted">({{ __('record.place', ['n' => $visits->count() - $visits->search($current, true), 'total' => $visits->count()]) }})</span></label>
                <select id="file-visit-choice" class="hc-select" wire:change="show($event.target.value)">
                    @foreach($visits as $o)<option value="{{ $o->id }}" wire:key="visit-{{ $o->id }}-{{ $o === $current ? 1 : 0 }}" @selected($o === $current)>{{ $day($o) }} · {{ $o->title }} · {{ __('visits.states.'.$o->state) }}@if($o === $latest) ({{ __('record.latest') }})@endif</option>@endforeach
                </select>
            </div>
            <button type="button" class="hc-btn hc-btn-secondary" @if($newer) wire:click="show({{ $newer->id }})" @else aria-disabled="true" @endif>{{ __('record.newer') }}<x-hc.icon name="chevron" :size="18" class="file-newer"/></button>
        </div>

        <div wire:loading.class="is-loading" wire:target="show" class="file-visit-body" aria-live="polite">
            <div class="file-visit-title"><h3>{{ $current->title }} · <span class="ltr">{{ $day($current) }}</span></h3>@include('livewire.visits.state', ['state' => $current->state])</div>
            @if($current !== $latest)
            <div class="file-note" role="note"><x-hc.icon name="info" :size="18"/><span>{{ __(match(true) { $current->state === 'scheduled' => 'record.scheduled_note', str_starts_with($current->state, 'cancelled') => 'record.cancelled_note', default => 'record.old_note' }) }}</span>
                <x-hc.button size="sm" variant="secondary" wire:click="show({{ $latest->id }})">{{ __('record.show_latest') }}</x-hc.button></div>
            @elseif($current->state === 'scheduled')
            <div class="file-note" role="note"><x-hc.icon name="info" :size="18"/><span>{{ __('record.scheduled_note') }}</span></div>
            @elseif($scheduled)
            <div class="file-note" role="note"><x-hc.icon name="calendar" :size="18"/><span>{{ __('record.next_scheduled', ['date' => $day($scheduled)]) }}</span>
                <x-hc.button size="sm" variant="secondary" wire:click="show({{ $scheduled->id }})">{{ __('record.show_it') }}</x-hc.button></div>
            @endif

            <dl class="file-details">
                <div><dt>{{ __('visits.fields.visit_type_id') }}</dt><dd>{{ $profile['type']['name'] ?? '—' }}@if($v['name'] && $v['name'] !== ($profile['type']['name'] ?? null)) · {{ $v['name'] }}@endif</dd></div>
                <div><dt>{{ __('visits.fields.scheduled_on') }}</dt><dd><span class="ltr">{{ $v['scheduled_on'] ?: '—' }}</span>@if($v['scheduled_time']) · <span class="ltr">{{ $v['scheduled_time'] }}</span>@endif</dd></div>
                <div><dt>{{ __('visits.fields.visited_on') }}</dt><dd class="ltr">{{ $v['visited_on'] ?: '—' }}</dd></div>
                <div><dt>{{ __('visits.fields.team') }}</dt><dd>{{ collect($profile['visitors'])->pluck('name')->join('، ') ?: '—' }}</dd></div>
                @if($v['other_visitors'])<div><dt>{{ __('visits.fields.other_visitors') }}</dt><dd>{{ $v['other_visitors'] }}</dd></div>@endif
                @if($v['cancel_reason'] !== null || str_starts_with($v['state'], 'cancelled'))<div class="file-wide"><dt>{{ __('visits.fields.cancel_reason') }}</dt><dd>{{ $v['cancel_reason'] ?: '—' }}</dd></div>@endif
                @if($profile['links'])<div class="file-wide"><dt>{{ __('visits.fields.links') }}</dt><dd>@foreach($profile['links'] as $link)<a class="row-link ltr" href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">{{ $link['url'] }}</a> @endforeach</dd></div>@endif
                @if($v['story'])<div class="file-wide"><dt>{{ __('visits.fields.story') }}</dt><dd dir="auto">{{ $v['story'] }}</dd></div>@endif
                @if($profile['copied_from'])<div class="file-wide"><dt>{{ __('visits.fields.copied_from') }}</dt><dd>{{ $profile['copied_from'] }}</dd></div>@endif
            </dl>
            @if($otherFamily && $profile['family'])<p class="hc-hint">{{ __('record.other_family', ['code' => $profile['family']['code']]) }}</p>@endif

            <div class="file-actions">
                <x-hc.button size="sm" variant="secondary" icon="eye" :href="route('visits.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'visit' => $current->id])">{{ __('record.open_visit') }}</x-hc.button>
                @if($canFill && ($personId === null || $canPeople))<x-hc.button size="sm" variant="secondary" icon="edit" :href="route('visits.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'visit' => $current->id] + ($personId === null ? ['tab' => 'family'] : ['tab' => 'people', 'person' => $personId]))">{{ __('record.edit_answers') }}</x-hc.button>@endif
                <x-attachments.button owner="visit" :id="$current->id" :center="$centerId" :count="$attachmentCount" :name="$current->title.' · '.$day($current)" wire:key="files-{{ $current->id }}"/>
            </div>

            @foreach($answers as $section => $rows)
            <section class="file-answers" wire:key="answers-{{ $current->id }}-{{ $section }}">
                <h4>{{ __($personId === null ? 'survey.sections.'.$section : 'survey.person.sections.'.$section) }}</h4>
                <dl class="file-details">@foreach($rows as $label => $answer)<div @class(['file-changed' => $answer['was'] !== null, 'file-wide' => mb_strlen($answer['value']) > 90])><dt>{{ $label }}</dt><dd dir="auto">{{ $answer['value'] }}</dd>@if($answer['was'] !== null)<dd class="file-was" dir="auto">{{ __('record.was', ['value' => $answer['was']]) }}</dd>@endif</div>@endforeach</dl>
            </section>
            @endforeach
            @if($answers === [] && $current->state === 'done')<p class="file-none">{{ __($personId === null ? 'record.no_answers' : 'record.no_answers_person') }}</p>@endif

            @if($members !== [])
            <section class="file-answers"><h4>{{ __('record.members_visit') }}</h4>
                <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr><th scope="col">{{ __('family-ui.person') }}</th><th scope="col">{{ __('family-ui.relation') }}</th><th scope="col">{{ __('record.work') }}</th><th scope="col">{{ __('record.illness') }}</th></tr></thead><tbody>
                @foreach($members as $m)<tr wire:key="m-{{ $current->id }}-{{ $m['id'] }}">
                    <td data-label="{{ __('family-ui.person') }}"><a class="row-link" href="{{ route('people.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'person' => $m['id'], 'visit' => $current->id]) }}">{{ $m['name'] ?: '—' }}</a></td>
                    <td data-label="{{ __('family-ui.relation') }}">{{ $m['relation'] ?: '—' }}</td>
                    @foreach(['work', 'illness'] as $what)<td data-label="{{ __('record.'.$what) }}">{{ $m[$what] ?? '—' }}@if($m[$what.'_before'] !== null && $m[$what.'_before'] !== $m[$what])<div class="file-was">{{ __('record.was', ['value' => $m[$what.'_before']]) }}</div>@endif</td>@endforeach
                </tr>@endforeach
                </tbody></table></div>
            </section>
            @endif
        </div>
    @endif
    </div>
</section>
