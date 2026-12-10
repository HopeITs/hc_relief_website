{{-- T29: the desktop statistics with corrected definitions. One group at a time; every table also has its share column. --}}
@php
    $ar = app()->getLocale() === 'ar';
    $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
    $number = fn ($v) => is_float($v) && floor($v) !== $v ? number_format($v, 1) : number_format($v);
    $select = ['religion' => ['christian' => __('statistics.christian'), 'muslim' => __('statistics.muslim')], 'round' => array_combine($choices['rounds'], $choices['rounds']),
        'program' => $programs->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$name($p)])->all(), 'state' => ['active' => __('statistics.active'), 'inactive' => __('statistics.inactive')]];
    if (in_array($group, \App\Livewire\Reports\Statistics\Index::PERSON_GROUPS, true)) {
        $select += ['status' => $statuses->mapWithKeys(fn ($s) => [$s->id => $name($s)])->all(), 'sex' => ['male' => __('statistics.male'), 'female' => __('statistics.female')],
            'age' => $ages->mapWithKeys(fn ($s) => [$s->id => $name($s)])->all(), 'marital' => $maritals->mapWithKeys(fn ($s) => [$s->id => $name($s)])->all()];
    }
    if ($group === 'aid') {
        $select['aid'] = $choices['aids'];
    }
@endphp
<div>
    @vite('resources/js/operation-charts.js')
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('statistics.title') }}</h1><p>{{ __('statistics.intro') }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px"><x-hc.button variant="secondary" icon="chart" :href="route('reports.index', ['locale' => app()->getLocale()])">{{ __('statistics.back') }}</x-hc.button>
            @if($canExport)<x-hc.button variant="secondary" icon="table" wire:click="export('xlsx')">Excel</x-hc.button><x-hc.button variant="secondary" icon="printer" onclick="window.print()">PDF</x-hc.button>@endif</div></header>

    <nav aria-label="{{ __('statistics.groups_label') }}" style="display:flex;flex-wrap:wrap;gap:8px;margin-block-end:12px">
        @foreach(array_keys(\App\Services\Reports\Statistics\StatisticsReports::GROUPS) as $g)<button type="button" class="hc-chip" aria-pressed="{{ $g === $group ? 'true' : 'false' }}" wire:click="$set('group', '{{ $g }}')" wire:key="st-g-{{ $g }}">{{ __('statistics.groups.'.$g) }}</button>@endforeach
    </nav>

    <x-hc.card style="margin-block-end:16px">
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="st-center">{{ __('operations.center') }}</label><select id="st-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $name($c) }}</option>@endforeach</select></div>@endif
            @foreach($select as $key => $options)
                <div class="hc-field" wire:key="st-f-{{ $key }}"><label class="hc-label" for="st-{{ $key }}">{{ __('statistics.filters.'.$key) }}</label>
                    <select id="st-{{ $key }}" class="hc-select" wire:model.live="filters.{{ $key }}"><option value="">{{ __('statistics.all') }}</option>@foreach($options as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
            @endforeach
            @if(in_array($group, \App\Livewire\Reports\Statistics\Index::PERSON_GROUPS, true))
                @foreach(['year_from', 'year_to'] as $key)
                    <div class="hc-field" wire:key="st-f-{{ $key }}"><label class="hc-label" for="st-{{ $key }}">{{ __('statistics.filters.'.$key) }}</label><input id="st-{{ $key }}" class="hc-input" type="number" min="1900" max="2100" style="inline-size:110px" wire:model.live.debounce.500ms="filters.{{ $key }}"></div>
                @endforeach
            @endif
        </div>
    </x-hc.card>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(320px,100%),1fr));gap:16px;align-items:start">
        @foreach($tables as $key => $table)
            @php
                $single = $table['columns'] === ['count'];
                $totals = array_map(fn ($i) => array_sum(array_column($table['rows'], $i + 1)), array_keys($table['columns']));
                // ranked lists and overlapping categories are not parts of one whole, so they have no share column
                $share = $single && ! in_array($key, ['professions', 'diseases', 'migration_country', 'disease_kind', 'medicine_aid', 'aid_types', 'project_sources'], true) && $totals[0] > 0;
                $chart = ['labels' => array_column($table['rows'], 0), 'values' => $single ? array_column($table['rows'], 1) : [], 'unit' => __('statistics.columns.count')];
            @endphp
            <x-hc.card :title="__('statistics.tables.'.$key)" flush wire:key="st-{{ $group }}-{{ $key }}">
                @if(! $table['rows'])
                    <p class="muted" style="padding:16px">{{ __('statistics.empty') }}</p>
                @else
                    @if($single)
                        <figure style="margin:0;padding:16px" aria-describedby="st-table-{{ $key }}">
                            <figcaption class="sr-only">{{ __('statistics.tables.'.$key) }}</figcaption>
                            <operation-indicator-chart style="display:block;position:relative;block-size:{{ max(160, count($table['rows']) * 34) }}px;min-inline-size:0" data-chart="{{ json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}" wire:key="st-chart-{{ $key }}">
                                <div data-chart-canvas wire:ignore style="position:relative;block-size:100%"></div>
                            </operation-indicator-chart>
                        </figure>
                    @endif
                    <div class="hc-table-wrap"><table class="hc-table" id="st-table-{{ $key }}"><caption class="sr-only">{{ __('statistics.tables.'.$key) }}</caption>
                        <thead><tr><th scope="col">{{ __('statistics.item') }}</th>@foreach($table['columns'] as $column)<th scope="col" class="num">{{ __('statistics.columns.'.$column) }}</th>@endforeach @if($share)<th scope="col" class="num">%</th>@endif</tr></thead>
                        <tbody>@foreach($table['rows'] as $row)<tr><td dir="auto">{{ $row[0] }}</td>@foreach($table['columns'] as $i => $column)<td class="num ltr"><strong>{{ $number($row[$i + 1]) }}</strong></td>@endforeach @if($share)<td class="num ltr">{{ number_format($row[1] * 100 / $totals[0], 1) }}</td>@endif</tr>@endforeach</tbody>
                    </table></div>
                @endif
                <p class="muted" style="padding:8px 16px 12px;font-size:.85rem">{{ __('statistics.notes.'.$group) }}</p>
            </x-hc.card>
        @endforeach
    </div>
</div>
