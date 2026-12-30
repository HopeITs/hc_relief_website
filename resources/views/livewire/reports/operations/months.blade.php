{{-- The kept months, and for administrators keeping an older month or correcting one. --}}
@php($page = fn (array $more) => route('reports.index', ['locale' => app()->getLocale(), 'centerId' => $centerId] + $more))
<p class="muted" style="margin-block-end:12px">{{ __('months.intro') }}</p>
@if($kept)<div style="margin-block-end:12px" role="status"><x-hc.alert type="success">{{ $kept }}</x-hc.alert></div>@endif
<x-hc.card flush><div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('months.kept_months') }}</caption>
    <thead><tr><th scope="col">{{ __('months.month') }}</th><th scope="col" class="num">{{ __('months.version') }}</th><th scope="col" class="num">{{ __('months.people') }}</th><th scope="col">{{ __('months.kept_on') }}</th><th scope="col">{{ __('months.kept_by') }}</th><th scope="col">{{ __('months.reason') }}</th><th scope="col"><span class="sr-only">{{ __('months.open') }}</span></th></tr></thead>
    <tbody>@forelse($data as $m)<tr wire:key="km-{{ $m->id }}">
        <td data-label="{{ __('months.month') }}"><strong>{{ \App\Services\Reports\Months\ReportMoment::monthName($m->month) }}</strong></td><td class="num" data-label="{{ __('months.version') }}">{{ $m->version }}</td>
        <td class="num" data-label="{{ __('months.people') }}">{{ number_format($m->people) }}</td><td data-label="{{ __('months.kept_on') }}"><span class="ltr">{{ substr((string) $m->created_at, 0, 10) }}</span></td>
        <td data-label="{{ __('months.kept_by') }}" dir="auto">{{ $m->by ?? __('months.by_itself') }}</td><td data-label="{{ __('months.reason') }}" dir="auto">{{ $m->reason ?: '—' }}</td>
        <td><div style="display:flex;flex-wrap:wrap;gap:8px"><x-hc.button variant="secondary" size="sm" :href="$page(['report' => 'age_gender', 'moment' => 'm:'.$m->id])">{{ __('months.open') }}</x-hc.button>
            <x-hc.button variant="secondary" size="sm" :href="$page(['report' => 'why', 'first' => 'm:'.$m->id, 'second' => 'today'])">{{ __('months.compare') }}</x-hc.button></div></td>
    </tr>@empty<tr><td colspan="7"><x-hc.empty :title="__('months.none')" icon="calendar"/></td></tr>@endforelse</tbody></table></div></x-hc.card>
@if($canKeep)
    <x-hc.card :title="__('months.keep_title')" style="margin-block-start:16px"><form wire:submit="keepTheMonth">
        <p class="muted" style="margin-block-end:12px">{{ __('months.keep_note') }}</p>
        <div class="hc-form-grid">
            <div class="hc-field"><label class="hc-label" for="km-month">{{ __('months.month') }}</label>
                <select id="km-month" class="hc-select" wire:model="keepMonth" @error('keepMonth') aria-invalid="true" aria-describedby="km-month-e" @enderror><option value="">{{ __('operations.choose') }}</option>
                    @foreach(array_values($choices) as $i => $label)<option value="{{ now()->startOfMonth()->subMonths($i + 1)->format('Y-m') }}">{{ $label }}</option>@endforeach</select>
                @error('keepMonth')<p id="km-month-e" class="hc-error">{{ $message }}</p>@enderror</div>
            <div class="hc-field"><label class="hc-label" for="km-reason">{{ __('months.reason') }}</label>
                <input id="km-reason" class="hc-input" type="text" maxlength="255" wire:model="keepReason" placeholder="{{ __('months.reason_hint') }}" @error('keepReason') aria-invalid="true" aria-describedby="km-reason-e" @enderror>
                @error('keepReason')<p id="km-reason-e" class="hc-error">{{ $message }}</p>@enderror</div>
        </div>
        <div style="margin-block-start:12px"><x-hc.button type="submit" wire:loading.attr="disabled" wire:target="keepTheMonth">{{ __('months.keep') }}</x-hc.button></div>
    </form></x-hc.card>
@endif
