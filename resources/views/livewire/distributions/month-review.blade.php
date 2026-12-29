{{-- R18: only what is new since each partner's last closed list; families with nothing new are counted, not listed. --}}
@php($ar = app()->getLocale() === 'ar')
@php($n = fn (int $v) => number_format($v / 100, $v % 100 === 0 ? 0 : 2))
{{-- A year and month stay in their order inside an Arabic sentence. --}}
@php($whole = fn (string $v) => "\u{2066}".$v."\u{2069}")
@php($sign = fn (int $v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).$n(abs($v)))
<section class="hc-card dist-review" aria-labelledby="review-title">
    <header class="dist-panel-head">
        <div><h2 id="review-title">{{ __('review.title') }}</h2>
            <p class="hc-hint">{{ $r['compared'] ? __('review.compared', ['months' => implode($ar ? '، ' : ', ', array_map($whole, $r['since']))]) : __('review.not_compared') }}</p></div>
        @if($r['to_review'] > 0)<strong role="status">{{ __('review.progress', ['done' => number_format($r['reviewed']), 'all' => number_format($r['to_review'])]) }}</strong>@endif
    </header>
    @if($r['unready'] > 0)<div class="dist-notice"><x-hc.alert type="info">{{ trans_choice('review.unready', $r['unready'], ['count' => number_format($r['unready'])]) }}</x-hc.alert></div>@endif
    @if($r['compared'] && $r['cash'])
    <dl class="dist-sum">
        <div><dt>{{ __('review.was') }}</dt><dd>{{ $n($r['money']['was']) }}</dd></div>
        @foreach(['entered', 'left', 'skipped', 'amount', 'no_family'] as $k)@if($r['money'][$k] !== 0)<div><dt>{{ __('review.money.'.$k) }}</dt><dd>{{ $sign($r['money'][$k]) }}</dd></div>@endif @endforeach
        <div class="is-total"><dt>{{ __('review.is') }}</dt><dd>{{ $n($r['money']['is']) }}</dd></div>
    </dl>
    @php($diff = $r['money']['is'] - $r['money']['was'])
    <p>{!! $diff === 0 ? e(__('review.equal')) : __($diff > 0 ? 'review.more' : 'review.less', ['amount' => '<bdi class="ltr">'.$n(abs($diff)).'</bdi>']) !!}</p>
    @endif
    @if($r['compared'])<p class="hc-hint">{{ __('review.same', ['count' => number_format($r['same'])]) }}</p>@endif

    <div class="dist-review-bar">
        <div class="dist-actions" role="group" aria-label="{{ __('review.kind') }}">
            @foreach($shown as $g)<button type="button" class="hc-btn hc-btn-sm {{ $g === $group ? 'hc-btn-primary' : 'hc-btn-secondary' }}" aria-pressed="{{ $g === $group ? 'true' : 'false' }}" wire:click="openGroup('{{ $g }}')">{{ __('review.groups.'.$g) }} <span class="ltr">{{ number_format($counts[$g]) }}</span></button>@endforeach
        </div>
        @if(count($r['partners']) > 1)
        <div class="hc-field"><label class="hc-label" for="review-list">{{ __('review.list') }}</label>
            <select id="review-list" class="hc-select" wire:model.live="list"><option value="">{{ __('review.all_lists') }}</option>@foreach($r['partners'] as $id => $p)<option value="{{ $id }}">{{ $p[$ar ? 'ar' : 'en'] }}</option>@endforeach</select></div>
        @endif
    </div>
    @if($notice !== '')<div class="dist-notice" role="status"><x-hc.alert type="info">{{ $notice }}</x-hc.alert></div>@endif

    @if($rows->total() === 0)
    <p class="muted">{{ __('review.none') }}</p>
    @else
    @if($pickable !== [])
    <div class="dist-actions dist-pickbar">
        <x-hc.button variant="secondary" size="sm" icon="check" wire:click="pickAll({{ json_encode($pickable) }})">{{ __('review.pick_all', ['count' => number_format(count($pickable))]) }}</x-hc.button>
        <span x-show="$wire.picked.length" x-cloak class="dist-actions">
            <span class="hc-hint" role="status" x-text="@js(__('review.picked', ['count' => '#'])).replace('#', $wire.picked.length)"></span>
            @if($r['can_review'])<x-hc.button size="sm" icon="check" wire:click="review" wire:loading.attr="disabled">{{ __('review.mark') }}</x-hc.button>@endif
            @if($r['can_skip'] && $group !== 'left')<x-hc.button variant="danger" size="sm" icon="x" wire:click="skip" wire:confirm="{{ __('review.confirm_skip') }}" wire:loading.attr="disabled">{{ __('review.skip') }}</x-hc.button>@endif
            <x-hc.button variant="secondary" size="sm" icon="x" x-on:click="$wire.picked = []">{{ __('payouts.clear_selection') }}</x-hc.button>
        </span>
    </div>
    @endif
    <div class="hc-table-wrap">
        <table class="hc-table stack">
            <caption class="sr-only">{{ __('review.groups.'.$group) }}</caption>
            <thead><tr>
                @if($pickable !== [])<th scope="col"><span class="sr-only">{{ __('payouts.select') }}</span></th>@endif
                <th scope="col">{{ __('payouts.family') }}</th><th scope="col">{{ __('review.list') }}</th>
                @if($r['compared'] && $r['cash'])<th scope="col">{{ __('review.was') }}</th>@endif
                @if($r['cash'])<th scope="col">{{ __('review.is') }}</th>@endif
                <th scope="col">{{ __('review.why') }}</th><th scope="col">{{ __('review.state') }}</th>
            </tr></thead>
            <tbody>
            @foreach($rows as $f)
                <tr wire:key="review-{{ $group }}-{{ $f->id }}">
                    @if($pickable !== [])<td class="full">@if($f->open)<label class="hc-lboard-pick"><input type="checkbox" wire:model="picked" value="{{ $f->id }}" aria-label="{{ __('payouts.select') }} {{ $f->code }}"></label>@endif</td>@endif
                    <td data-label="{{ __('payouts.family') }}"><a class="row-link ltr" href="{{ route('families.show', ['locale' => app()->getLocale(), 'center' => $centerId, 'family' => $f->id]) }}">{{ $f->code }}</a>@if($f->receiver)<div class="hc-hint" dir="auto">{{ $f->receiver }}</div>@endif</td>
                    <td data-label="{{ __('review.list') }}" dir="auto">{{ $r['partners'][$f->list][$ar ? 'ar' : 'en'] ?? '—' }}</td>
                    @if($r['compared'] && $r['cash'])<td data-label="{{ __('review.was') }}" class="ltr">{{ $f->was === null ? '—' : $n($f->was) }}</td>@endif
                    @if($r['cash'])<td data-label="{{ __('review.is') }}" class="ltr">{{ $f->is === null ? '—' : $n($f->is) }}</td>@endif
                    <td data-label="{{ __('review.why') }}">@foreach($f->why as [$why, $with])<div>{{ __('review.reasons.'.$why, isset($with['month']) ? ['month' => $whole($with['month'])] : $with) }}</div>@endforeach</td>
                    <td data-label="{{ __('review.state') }}">
                        @if($group === 'skipped')@if($r['can_skip'] && $f->open)<x-hc.button variant="secondary" size="sm" icon="sync" wire:click="putBack({{ $f->id }})" wire:loading.attr="disabled">{{ __('review.put_back') }}</x-hc.button>@else<x-hc.badge>{{ __('review.groups.skipped') }}</x-hc.badge>@endif
                        @elseif($f->reviewed)<x-hc.badge tone="ok">{{ __('review.reviewed') }}</x-hc.badge>
                        @elseif(! $f->open)<x-hc.badge tone="ok">{{ __('payouts.state_approved') }}</x-hc.badge>
                        @else<x-hc.badge>{{ __('review.not_reviewed') }}</x-hc.badge>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if($rows->hasPages())<div class="dist-pages">{{ $rows->links() }}</div>@endif
    @endif
</section>
