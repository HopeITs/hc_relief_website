{{-- T29: the desktop statistics with corrected definitions. One group at a time; key figures as tiles, the rest as charts that carry their numbers. --}}
@php
    $ar = app()->getLocale() === 'ar';
    $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
    $number = fn ($v) => is_float($v) && floor($v) !== $v ? number_format($v, 1) : number_format($v);
    // ranked lists and overlapping categories are not parts of one whole, so they have no share
    $overlapping = ['professions', 'diseases', 'migration_country', 'disease_kind', 'medicine_aid', 'aid_types', 'project_sources'];
    $wholes = ['living_with', 'generator', 'solar', 'battery', 'electricity', 'generator_aid', 'gender', 'beneficiary'];
    $tiles = array_filter($tables, fn ($t) => $t['columns'] === ['value']);
    $charts = array_diff_key($tables, $tiles);
    $rings = array_filter($charts, fn ($t, $key) => in_array($key, $wholes, true) && array_sum(array_column($t['rows'], 1)) > 0, ARRAY_FILTER_USE_BOTH);
@endphp
<div>
    <header class="hc-page-head"><div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('statistics.title') }}</h1><p>{{ __('statistics.intro') }}</p></div>
        <div style="display:flex;flex-wrap:wrap;gap:8px"><x-hc.button variant="secondary" icon="chart" :href="route('reports.index', ['locale' => app()->getLocale()])">{{ __('statistics.back') }}</x-hc.button>
            @if($canExport)<x-hc.button variant="secondary" icon="table" wire:click="export('xlsx')">Excel</x-hc.button><x-hc.button variant="secondary" icon="printer" onclick="window.print()">PDF</x-hc.button>@endif</div></header>

    <nav class="hc-tabs" aria-label="{{ __('statistics.groups_label') }}">
        @foreach(array_keys(\App\Services\Reports\Statistics\StatisticsReports::GROUPS) as $g)<button type="button" aria-pressed="{{ $g === $group ? 'true' : 'false' }}" wire:click="$set('group', '{{ $g }}')" wire:key="st-g-{{ $g }}">{{ __('statistics.groups.'.$g) }}</button>@endforeach
    </nav>

    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown">
        @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="st-center">{{ __('operations.center') }}</label><select id="st-center" class="hc-select" wire:model.live="centerId">@foreach($centers as $c)<option value="{{ $c->id }}">{{ $name($c) }}</option>@endforeach</select></div>@endif
        @if(in_array($group, \App\Livewire\Reports\Statistics\Index::PERSON_GROUPS, true))
            @foreach(['year_from', 'year_to'] as $key)
                <div class="hc-field" wire:key="st-f-{{ $key }}"><label class="hc-label" for="st-{{ $key }}">{{ __('statistics.filters.'.$key) }}</label><input id="st-{{ $key }}" class="hc-input" type="number" min="1900" max="2100" wire:model.live.debounce.500ms="filters.{{ $key }}"></div>
            @endforeach
        @endif
    </x-filters.deck>
    <x-reports.stamp :at="$at"/>

    @foreach($tiles as $key => $table)
        <section wire:key="st-{{ $group }}-{{ $key }}">
            <h2 class="sr-only">{{ __('statistics.tables.'.$key) }}</h2>
            <div class="hc-tiles">@foreach($table['rows'] as $row)<div class="hc-tile"><span>{{ $row[0] }}</span><strong class="num ltr">{{ $number($row[1]) }}</strong></div>@endforeach</div>
        </section>
    @endforeach

    <div class="hc-report-grid">
        @foreach($charts as $key => $table)
            @php
                $rows = $table['rows'];
                $single = $table['columns'] === ['count'];
                $total = array_sum(array_column($rows, 1));
                $share = $single && ! in_array($key, $overlapping, true);
                $top = $rows ? collect($rows)->sortByDesc(fn ($r) => $r[1])->first() : null;
                $insight = $single && $top && $total > 0 ? __('statistics.top', ['item' => $top[0], 'value' => $number($top[1])]).($share ? ' ('.number_format($top[1] * 100 / $total, 1).'%)' : '') : null;
                $ring = isset($rings[$key]);
                $span = $ring ? (count($rings) === 2 ? 6 : 4) : (count($charts) === 1 || count($rows) > 14 ? 12 : 6);
            @endphp
            <x-reports.card :title="__('statistics.tables.'.$key)" :insight="$insight" :span="$span" wire:key="st-{{ $group }}-{{ $key }}">
                @if(! $rows)
                    <p class="muted">{{ __('statistics.empty') }}</p>
                @elseif($ring)
                    <x-reports.donut :rows="$rows" :caption="__('statistics.tables.'.$key)"/>
                @else
                    <x-reports.bars :rows="$rows" :series="$single ? [''] : array_map(fn ($c) => __('statistics.columns.'.$c), $table['columns'])" :share="$share" :caption="__('statistics.tables.'.$key)"/>
                @endif
            </x-reports.card>
        @endforeach
    </div>
    <p class="muted" style="font-size:.85rem">{{ __('statistics.notes.'.$group) }}</p>
</div>
