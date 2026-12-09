<div class="lscore">
    @php $show = fn ($v) => $v === null || $v === '' ? '—' : (string) $v; @endphp
    <header class="hc-page-head">
        <div>
            <p class="hc-eyebrow">{{ __('legacy-scoring.eyebrow') }}</p>
            <h1>{{ __('legacy-scoring.rules_title') }}</h1>
            <p>{{ __('legacy-scoring.rules_intro') }}</p>
        </div>
    </header>
    @if($groups === [])
        <x-hc.card><x-hc.empty :title="__('legacy-scoring.rules_none')" icon="info">{{ __('legacy-scoring.rules_none_body') }}</x-hc.empty></x-hc.card>
    @endif
    <div style="display:grid;gap:18px">
    @foreach($groups as $group)
        @php $columns = collect($group['rows'])->pluck('column')->unique()->count() > 1; $hasRange = collect($group['rows'])->contains(fn ($r) => $r['min'] !== null || $r['max'] !== null); @endphp
        <x-hc.card :title="\Illuminate\Support\Facades\Lang::has('legacy-scoring.tables.'.$group['table']) ? __('legacy-scoring.tables.'.$group['table']) : $group['table']" :subtitle="$group['table']" flush wire:key="lr-{{ $group['table'] }}">
            <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>
                @if($columns)<th scope="col">{{ __('legacy-scoring.columns.column') }}</th>@endif
                <th scope="col">{{ __('legacy-scoring.columns.option') }}</th>
                <th scope="col">{{ __('legacy-scoring.columns.members') }}</th>
                @if($hasRange)<th scope="col">{{ __('legacy-scoring.columns.range') }}</th>@endif
                <th scope="col">{{ __('legacy-scoring.columns.mark') }}</th>
            </tr></thead><tbody>
            @foreach($group['rows'] as $r)
                <tr>
                    @if($columns)<td data-label="{{ __('legacy-scoring.columns.column') }}" class="ltr" dir="ltr">{{ $r['column'] }}</td>@endif
                    <td data-label="{{ __('legacy-scoring.columns.option') }}">{{ $show($r['option']) }}</td>
                    <td data-label="{{ __('legacy-scoring.columns.members') }}" class="ltr">{{ $show($r['members']) }}</td>
                    @if($hasRange)<td data-label="{{ __('legacy-scoring.columns.range') }}" class="ltr">{{ $show($r['min']) }} – {{ $show($r['max']) }}</td>@endif
                    <td data-label="{{ __('legacy-scoring.columns.mark') }}" class="ltr lscore-mark">{{ $r['mark'] }}</td>
                </tr>
            @endforeach
            </tbody></table></div>
        </x-hc.card>
    @endforeach
    </div>
</div>
