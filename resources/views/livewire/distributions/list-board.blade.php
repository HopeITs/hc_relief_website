{{-- Every list of the distribution in one table. Ticking, counting and the confirmation stay in the browser; each list is one request. --}}
@php($isCash = $kind === 'cash')
@php($route = fn ($id, $name = 'payouts.show') => route($name, ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $id]))
@php($money = fn ($v) => number_format((float) $v, 2))
@php($waiting = ! $can['approve'] && $lists->contains(fn ($l) => $l->state === 'draft' && $l->rows > 0))
<section class="hc-lboard" x-data="hcListBoard(@js([
        'approve' => __('board.ask_approve'), 'close' => __('board.ask_close'), 'unapprove' => __('board.ask_unapprove'), 'reopen' => __('board.ask_reopen'), 'return' => __('board.ask_return'),
        'lists' => __('board.lists'), 'families' => __('board.families'), 'total' => __('board.total'), 'after' => __('board.after'), 'pending' => __('board.pending'),
        'empty' => __('board.warn_empty'), 'over' => __('board.warn_over'), 'norate' => __('board.warn_rate'), 'progress' => __('board.progress'), 'done' => __('board.done'), 'failed' => __('board.failed'),
    ]))">
    {{-- The rows as data, drawn again with the table, so the buttons always count what is on screen. --}}
    <div hidden data-board="{{ json_encode(['lists' => $lists, 'budget' => $budget ? $budget + ['label' => __('budgets.currencies.'.$budget['currency'])] : null, 'cash' => $isCash], JSON_UNESCAPED_UNICODE) }}"></div>

    @if($budget)
    <p class="hc-lboard-budget"><span dir="auto">{{ __('distributions.fields.budget_id') }}: <a class="row-link" href="{{ route('budgets.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'budget' => $budget['id']]) }}">{{ $budget['name'] }}</a></span>
        <span>{{ __('budgets.unallocated') }}: <strong class="ltr">{{ $money($budget['unallocated'] / 100) }}</strong> {{ __('budgets.currencies.'.$budget['currency']) }}</span></p>
    @endif
    @if($waiting)<div style="margin-block-end:12px"><x-hc.alert type="info">{{ __('board.waiting') }}</x-hc.alert></div>@endif

    <div class="hc-lboard-bar" wire:ignore.self>
        <span class="hc-hint" role="status" x-text="picked.length ? @js(__('board.picked')).replace(':n', picked.length) : @js(__('board.all_hint'))"></span>
        <div class="hc-lboard-actions">
            @if($can['prepare'])<button type="button" class="hc-btn hc-btn-secondary" :disabled="busy || !able('prepare').length" @click="start('prepare')"><x-hc.icon name="sync" :size="18"/><span x-text="@js(__('payouts.generate')) + count('prepare')">{{ __('payouts.generate') }}</span></button>@endif
            @if($can['approve'])
            <button type="button" class="hc-btn hc-btn-primary" x-show="able('approve').length" :disabled="busy" @click="start('approve')"><x-hc.icon name="check" :size="18"/><span x-text="@js(__('payouts.approve_list')) + count('approve')">{{ __('payouts.approve_list') }}</span></button>
            <button type="button" class="hc-btn hc-btn-secondary" x-show="able('close').length" x-cloak :disabled="busy" @click="start('close')"><x-hc.icon name="shield" :size="18"/><span x-text="@js(__('payouts.approve_receipt')) + count('close')">{{ __('payouts.approve_receipt') }}</span></button>
            @endif
        </div>
    </div>
    <div class="hc-lboard-run" x-show="busy || results.length" x-cloak role="status" aria-live="polite">
        <template x-if="busy"><div><span x-text="t.progress.replace(':n', at).replace(':of', of)"></span><div class="hc-recv-track" style="margin-block-start:6px"><span :style="'inline-size:' + Math.round(at / Math.max(1, of) * 100) + '%'"></span></div></div></template>
        <template x-if="!busy && results.length"><div>
            <strong x-text="t.done.replace(':n', results.filter(r => r.ok).length) + (results.some(r => !r.ok) ? ' ' + t.failed.replace(':n', results.filter(r => !r.ok).length) : '')"></strong>
            <ul><template x-for="r in results.filter(r => r.message)" :key="r.id"><li><b dir="auto" x-text="r.name"></b>: <span x-text="r.message"></span></li></template></ul>
            <button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" @click="results = []">{{ __('distributions.close') }}</button>
        </div></template>
    </div>

    <x-hc.card flush>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('distributions.lists_title') }}</caption>
                <thead><tr>
                    <th scope="col"><input type="checkbox" aria-label="{{ __('board.pick_all') }}" :checked="lists.length > 0 && picked.length === lists.length" @change="picked = $event.target.checked ? lists.map(l => String(l.id)) : []"></th>
                    <th scope="col">{{ __('distributions.list_title') }}</th><th scope="col">{{ __('distributions.list_state') }}</th><th scope="col">{{ __('distributions.list_rows') }}</th>
                    @if($isCash)<th scope="col">{{ __('payouts.total') }}</th>@endif
                    <th scope="col">{{ __('payouts.received_count') }}</th><th scope="col">{{ __('board.slot') }}</th><th scope="col"><span class="sr-only">{{ __('distributions.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($lists as $l)
                    <tr wire:key="board-{{ $l->id }}">
                        <td class="full"><label class="hc-lboard-pick"><input type="checkbox" value="{{ $l->id }}" x-model="picked" aria-label="{{ __('payouts.select') }}: {{ $l->name }}"></label></td>
                        <td data-label="{{ __('distributions.list_title') }}"><a class="row-link" dir="auto" href="{{ $route($l->id) }}" wire:navigate>{{ $l->name }}</a></td>
                        <td data-label="{{ __('distributions.list_state') }}">
                            @if($l->submitted)<x-hc.badge tone="info">{{ __('payouts.state_submitted') }}</x-hc.badge>
                            @elseif($l->state === 'draft' && $l->rows === 0 && ! $open)<x-hc.badge>{{ __('board.not_ready') }}</x-hc.badge>
                            @else<x-hc.badge :tone="$l->state === 'draft' ? 'warn' : 'ok'">{{ __('payouts.state_'.$l->state) }}</x-hc.badge>@endif
                        </td>
                        <td data-label="{{ __('distributions.list_rows') }}">{{ number_format($l->rows) }}</td>
                        @if($isCash)<td data-label="{{ __('payouts.total') }}" class="ltr">{{ $money($l->total) }}</td>@endif
                        <td data-label="{{ __('payouts.received_count') }}">@if($l->state === 'draft')—@else<span class="ltr">{{ number_format($l->received) }} / {{ number_format($l->rows) }}</span>@endif</td>
                        <td data-label="{{ __('board.slot') }}" class="ltr">{{ $l->slot ?? '—' }}</td>
                        <td class="full"><div class="hc-lboard-row">
                            <a class="hc-btn hc-btn-sm {{ $l->state === 'approved' ? 'hc-btn-primary' : 'hc-btn-secondary' }}" href="{{ $route($l->id) }}" wire:navigate>{{ __($l->state === 'approved' ? 'board.receive' : 'board.open') }}</a>
                            @foreach(['return', 'unapprove', 'reopen'] as $back)
                            @if(in_array($back, $l->do, true))<button type="button" class="hc-btn hc-btn-ghost hc-btn-sm" :disabled="busy" @click="start('{{ $back }}', [{{ $l->id }}])">{{ __('board.'.$back) }}</button>@endif
                            @endforeach
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-hc.empty :title="__('distributions.no_lists')" icon="clipboard">{{ __('board.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-hc.card>

    <dialog x-ref="ask" class="hc-confirm hc-lboard-ask" aria-labelledby="board-ask-title" @close="ask = null" wire:ignore.self>
        <template x-if="ask"><form method="dialog" @submit.prevent="go()">
            <h2 id="board-ask-title" x-text="ask.title"></h2>
            <dl><template x-for="f in ask.facts" :key="f[0]"><div><dt x-text="f[0]"></dt><dd class="ltr" x-text="f[1]"></dd></div></template></dl>
            <ul class="hc-lboard-warn" x-show="ask.warn.length"><template x-for="w in ask.warn" :key="w"><li x-text="w"></li></template></ul>
            <template x-if="ask.reason"><label class="hc-lboard-reason"><span class="hc-label">{{ __('board.reason') }}</span><textarea class="hc-input" rows="2" dir="auto" minlength="3" maxlength="255" required x-model="reason"></textarea></label></template>
            <div class="hc-lboard-buttons"><button type="submit" class="hc-btn hc-btn-primary">{{ __('board.yes') }}</button><button type="button" class="hc-btn hc-btn-secondary" @click="$refs.ask.close()">{{ __('distributions.cancel') }}</button></div>
        </form></template>
    </dialog>
</section>
