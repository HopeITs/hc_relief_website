{{-- T25: event log + archive of the desktop log. Read only; the archive is never edited. --}}
@php
    $ar = app()->getLocale() === 'ar';
    $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
    $legacy = $source === 'legacy';
@endphp
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_admin') }}</p><h1>{{ __('audit.title') }}</h1><p>{{ __('audit.intro') }}</p></div>
        @if($canExport)<div style="display:flex;gap:8px"><x-hc.button variant="secondary" icon="table" :href="route('admin.audit.export', $params + ['format' => 'xlsx'])">Excel</x-hc.button><x-hc.button variant="secondary" icon="printer" :href="route('admin.audit.export', $params + ['format' => 'pdf'])">PDF</x-hc.button></div>@endif</header>

    <nav aria-label="{{ __('audit.sources') }}" style="display:flex;gap:8px;margin-block-end:12px">
        @foreach(\App\Services\Audit\AuditLog::SOURCES as $s)<button type="button" class="hc-chip" aria-pressed="{{ $s === $source ? 'true' : 'false' }}" wire:click="$set('source', '{{ $s }}')" wire:key="src-{{ $s }}">{{ __('audit.source_'.$s) }}</button>@endforeach
    </nav>
    @if($legacy)<div style="margin-block-end:12px"><x-hc.alert type="info">{{ __('audit.legacy_note') }}</x-hc.alert></div>@endif

    <x-hc.card style="margin-block-end:16px">
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="au-center">{{ __('audit.center') }}</label><select id="au-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $name($c) }}</option>@endforeach</select></div>@endif
            <div class="hc-field"><label class="hc-label" for="au-q">{{ __('audit.search') }}</label><input id="au-q" class="hc-input" maxlength="100" wire:model.live.debounce.400ms="q"></div>
            <div class="hc-field"><label class="hc-label" for="au-from">{{ __('audit.from') }}</label><input id="au-from" class="hc-input" type="date" wire:model.live="from"></div>
            <div class="hc-field"><label class="hc-label" for="au-to">{{ __('audit.to') }}</label><input id="au-to" class="hc-input" type="date" wire:model.live="to"></div>
            <div class="hc-field"><label class="hc-label" for="au-account">{{ __('audit.account') }}</label><select id="au-account" class="hc-select" wire:model.live="account"><option value="">{{ __('audit.all') }}</option>@foreach($actors as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            @unless($legacy)
                <div class="hc-field"><label class="hc-label" for="au-module">{{ __('audit.module') }}</label><select id="au-module" class="hc-select" wire:model.live="module"><option value="">{{ __('audit.all') }}</option>@foreach($modules as $m)<option value="{{ $m }}">{{ __('audit.modules.'.$m) === 'audit.modules.'.$m ? $m : __('audit.modules.'.$m) }}</option>@endforeach</select></div>
                <div class="hc-field"><label class="hc-label" for="au-outcome">{{ __('audit.outcome') }}</label><select id="au-outcome" class="hc-select" wire:model.live="outcome"><option value="">{{ __('audit.all') }}</option>@foreach(\App\Services\Audit\AuditLog::OUTCOMES as $o)<option value="{{ $o }}">{{ __('audit.outcomes.'.$o) }}</option>@endforeach</select></div>
            @endunless
            <x-hc.button icon="x" variant="secondary" wire:click="clear">{{ __('audit.clear') }}</x-hc.button>
        </div>
    </x-hc.card>

    <x-hc.card flush>
        @if($rows->isEmpty())
            <x-hc.empty :title="__('audit.empty')" icon="clock">{{ __('audit.empty_hint') }}</x-hc.empty>
        @else
        <div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('audit.source_'.$source) }}</caption>
            @if($legacy)
                <thead><tr><th scope="col">{{ __('audit.date') }}</th><th scope="col">{{ __('audit.legacy_user') }}</th><th scope="col">{{ __('audit.screen') }}</th><th scope="col">{{ __('audit.action') }}</th><th scope="col">{{ __('audit.affected') }}</th><th scope="col">{{ __('audit.details') }}</th></tr></thead>
                <tbody>@foreach($rows as $r)
                    <tr wire:key="lg-{{ $r->id }}"><td data-label="{{ __('audit.date') }}">{{ $r->occurred_on }}</td><td data-label="{{ __('audit.legacy_user') }}">{{ $r->legacy_username }}@if($r->account_name)<div class="muted">{{ $r->account_name }}</div>@endif</td><td data-label="{{ __('audit.screen') }}">{{ $r->screen }}</td><td data-label="{{ __('audit.action') }}">{{ $r->action }}</td><td data-label="{{ __('audit.affected') }}" dir="ltr">{{ $r->affected_id }}</td>
                        <td data-label="{{ __('audit.details') }}">{{ trim($r->details.' '.$r->additional_details) }}@if($r->sql_text)<div><button type="button" class="hc-link" wire:click="toggle({{ $r->id }})" aria-expanded="{{ $open === $r->id ? 'true' : 'false' }}">{{ __('audit.sql') }}</button></div>@endif</td></tr>
                    @if($open === $r->id)<tr wire:key="lgo-{{ $r->id }}"><td colspan="6"><pre dir="ltr" style="white-space:pre-wrap;margin:0">{{ \Illuminate\Support\Str::limit($r->sql_text, 4000) }}</pre></td></tr>@endif
                @endforeach</tbody>
            @else
                <thead><tr><th scope="col">{{ __('audit.when') }}</th><th scope="col">{{ __('audit.account') }}</th><th scope="col">{{ __('audit.event') }}</th><th scope="col">{{ __('audit.outcome') }}</th><th scope="col">{{ __('audit.subject') }}</th><th scope="col">{{ __('audit.details') }}</th></tr></thead>
                <tbody>@foreach($rows as $r)
                    @php($has = $r->details !== null)
                    <tr wire:key="ev-{{ $r->id }}"><td data-label="{{ __('audit.when') }}" dir="ltr">{{ $r->occurred_at }}</td><td data-label="{{ __('audit.account') }}">{{ $r->account_name ?? '—' }}</td><td data-label="{{ __('audit.event') }}" dir="ltr">{{ $r->event_type }}</td>
                        <td data-label="{{ __('audit.outcome') }}"><x-hc.badge :tone="$r->outcome === 'succeeded' ? 'ok' : 'danger'">{{ __('audit.outcomes.'.$r->outcome) }}</x-hc.badge></td>
                        <td data-label="{{ __('audit.subject') }}" dir="ltr">{{ $r->subject_type ? $r->subject_type.' #'.$r->subject_id : '—' }}</td>
                        <td data-label="{{ __('audit.details') }}">@if($has)<button type="button" class="hc-link" wire:click="toggle({{ $r->id }})" aria-expanded="{{ $open === $r->id ? 'true' : 'false' }}">{{ __('audit.show') }}</button>@else — @endif</td></tr>
                    @if($has && $open === $r->id)<tr wire:key="evo-{{ $r->id }}"><td colspan="6">
                        <ul style="margin:0;padding-inline-start:20px">@foreach(json_decode($r->details, true) ?: [] as $d)<li dir="auto"><strong dir="ltr">{{ $d['field'] ?? '' }}</strong>@if($d['hidden'] ?? false): {{ __('audit.hidden_value') }}@else: {{ $d['before'] ?? '—' }} → {{ $d['after'] ?? '—' }}@endif</li>@endforeach</ul>
                        @if($r->ip)<p class="muted" dir="ltr" style="margin:4px 0 0">IP {{ $r->ip }}</p>@endif</td></tr>@endif
                @endforeach</tbody>
            @endif
        </table></div>
        <div style="padding:12px 16px">{{ $rows->links() }}</div>
        @endif
    </x-hc.card>
</div>
