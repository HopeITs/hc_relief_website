<div class="lscore">
    @once
    <style>
    .lscore{display:grid;gap:18px;min-width:0}
    .lscore .lscore-final{display:flex;flex-wrap:wrap;align-items:baseline;gap:6px 14px}
    .lscore .lscore-final strong{font-size:1.6rem;font-variant-numeric:tabular-nums}
    .lscore .lscore-mark{font-variant-numeric:tabular-nums;white-space:nowrap}
    .lscore tr.is-subtotal td{font-weight:700}
    .lscore tr.is-total td{font-weight:700;background:var(--surface-2,transparent);border-block-start:2px solid var(--line)}
    .lscore .lscore-values{overflow-wrap:anywhere}
    </style>
    @endonce
    @php
        $locale = app()->getLocale();
        $show = fn ($v) => $v === null || $v === '' ? '—' : (string) $v;
    @endphp
    @unless($embedded)
    <header class="hc-page-head">
        <div>
            <p class="hc-eyebrow">{{ __('legacy-scoring.eyebrow') }}</p>
            <h1>{{ __('legacy-scoring.title') }}</h1>
            @if($score)<p><span class="ltr">{{ $score['visit']['family_code'] }}</span> · {{ $score['visit']['name'] ?: '#'.$score['visit']['id'] }}@if($score['visit']['visited_on']) · <span class="ltr">{{ $score['visit']['visited_on'] }}</span>@endif</p>@endif
        </div>
        <div><x-hc.button variant="secondary" :href="route('legacy-scores.rules', ['locale' => $locale])" icon="table">{{ __('legacy-scoring.rules_link') }}</x-hc.button></div>
    </header>
    @endunless

    @if($score === null)
        @unless($embedded)
        <x-hc.card><x-hc.empty :title="__('legacy-scoring.none_title')" icon="info">{{ __('legacy-scoring.none_body') }}</x-hc.empty></x-hc.card>
        @endunless
    @else
        <x-hc.alert type="info">{{ __('legacy-scoring.read_only') }}</x-hc.alert>
        <x-hc.card>
            <div class="lscore-final">
                <span>{{ __('legacy-scoring.final_mark') }}</span>
                <strong class="ltr">{{ $show($score['final_mark']) }}</strong>
                @if($score['imported_at'])<span class="muted">{{ __('legacy-scoring.imported_at', ['date' => substr((string) $score['imported_at'], 0, 10)]) }}</span>@endif
            </div>
            @if($embedded)<div style="margin-block-start:12px"><x-hc.button icon="file" variant="secondary" :href="route('legacy-scores.rules', ['locale' => $locale])">{{ __('legacy-scoring.rules_link') }}</x-hc.button></div>@endif
        </x-hc.card>
        @foreach($score['sections'] as $section)
            @continue($section['key'] === 'final')
            <x-hc.card :title="__('legacy-scoring.sections.'.$section['key'])" flush wire:key="ls-{{ $section['key'] }}">
                <div class="hc-table-wrap"><table class="hc-table stack"><thead><tr>
                    <th scope="col">{{ __('legacy-scoring.columns.factor') }}</th><th scope="col">{{ __('legacy-scoring.columns.value') }}</th><th scope="col">{{ __('legacy-scoring.columns.mark') }}</th>
                </tr></thead><tbody>
                @foreach($section['rows'] as $row)
                    <tr class="is-{{ $row['kind'] }}">
                        <td data-label="{{ __('legacy-scoring.columns.factor') }}">@if($row['raw'])<span class="ltr" dir="ltr">{{ $row['label'] }}</span>@else{{ __('legacy-scoring.factors.'.$row['label']) }}@endif</td>
                        <td data-label="{{ __('legacy-scoring.columns.value') }}" class="lscore-values">{{ $row['values'] === [] ? '—' : implode(' / ', array_map($show, $row['values'])) }}</td>
                        <td data-label="{{ __('legacy-scoring.columns.mark') }}" class="lscore-mark ltr">{{ $row['kind'] === 'row' && $row['mark'] === null && $row['values'] !== [] && ! $row['raw'] ? '—' : $show($row['mark']) }}</td>
                    </tr>
                @endforeach
                </tbody></table></div>
            </x-hc.card>
        @endforeach
    @endif
</div>
