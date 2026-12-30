{{-- The people behind the number that was opened: the first 500 here, all of them in the file. --}}
<x-hc.card flush style="margin-block-start:16px" :title="$title.' ('.number_format($people->count()).')'" :aria-label="__('months.names')" wire:key="names-{{ $names }}">
    <x-slot:actions><div style="display:flex;flex-wrap:wrap;gap:8px">
        @if($canExport)<x-hc.button variant="secondary" size="sm" icon="table" :href="route('reports.export', $params + ['names' => $names, 'format' => 'xlsx'])">Excel</x-hc.button>@endif
        <x-hc.button variant="secondary" size="sm" icon="x" wire:click="showNames('{{ $names }}')">{{ __('months.hide') }}</x-hc.button>
    </div></x-slot:actions>
    @php($why = $report === 'why')
    <div class="hc-table-wrap"><table class="hc-table stack"><caption class="sr-only">{{ __('months.names') }}</caption>
        <thead><tr><th scope="col">{{ __('operations.family') }}</th><th scope="col">{{ __('months.person') }}</th>
            @if($why)<th scope="col" class="num">{{ __('months.age_before') }}</th><th scope="col" class="num">{{ __('months.age_after') }}</th>
            @else<th scope="col">{{ __('months.sex') }}</th><th scope="col">{{ __('months.birth_date') }}</th><th scope="col" class="num">{{ __('months.age') }}</th>@endif</tr></thead>
        <tbody>@foreach($people->take(500) as $m)<tr wire:key="nm-{{ $loop->index }}">
            <td data-label="{{ __('operations.family') }}">@if($m->code !== '' && $m->family_id)<a class="row-link ltr" href="{{ route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $m->family_id]) }}">{{ $m->code }}</a>@else — @endif</td>
            <td data-label="{{ __('months.person') }}" dir="auto">{{ $m->name !== '' ? $m->name : __('months.no_name') }}</td>
            @if($why)<td class="num" data-label="{{ __('months.age_before') }}">{{ $m->before ?? '—' }}</td><td class="num" data-label="{{ __('months.age_after') }}">{{ $m->after ?? '—' }}</td>
            @else<td data-label="{{ __('months.sex') }}">{{ $m->sex ? __('operations.'.$m->sex) : '—' }}</td><td data-label="{{ __('months.birth_date') }}"><span class="ltr">{{ $m->birth_date ?? '—' }}</span></td><td class="num" data-label="{{ __('months.age') }}">{{ $m->age ?? '—' }}</td>@endif
        </tr>@endforeach</tbody></table></div>
    @if($people->count() > 500)<x-slot:footer><p class="muted">{{ __('months.first_500', ['n' => number_format($people->count())]) }}</p></x-slot:footer> @endif
</x-hc.card>
