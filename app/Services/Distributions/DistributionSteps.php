<?php

namespace App\Services\Distributions;

use Illuminate\Support\Facades\DB;

/** Read-only progress of distributions through their four stages; it only reads, so it grants nothing. */
class DistributionSteps
{
    /** @return array{done: int, items: list<array{key: string, state: string, detail: ?string, url: string}>, next: array<string, mixed>} */
    public function for(int $center, int $distribution, string $locale): array
    {
        return $this->many($center, [$distribution], $locale)[$distribution];
    }

    /**
     * The same for several distributions at once (R17). `next` says what the current stage still waits for, in numbers: `key` is that stage
     * or "done", `empty` lists without names, `ready` lists to approve, `pending` families that did not receive, `open` lists not closed.
     *
     * @param  list<int>  $distributions
     * @return array<int, array{done: int, items: list<array<string, mixed>>, next: array<string, mixed>}>
     */
    public function many(int $center, array $distributions, string $locale): array
    {
        $audiences = DB::table('distributions')->where('center_id', $center)->whereIn('id', $distributions ?: [0])->pluck('audience', 'id');
        $all = DB::table('distribution_partners')->where('center_id', $center)->whereIn('distribution_id', $distributions ?: [0])->whereNull('deleted_at')->get(['id', 'distribution_id', 'list_approved', 'receipt_approved']);
        $counts = DB::table('payout_list_items')->where('center_id', $center)->whereIn('distribution_partner_id', $all->pluck('id')->all() ?: [0])->whereNull('deleted_at')
            ->selectRaw('distribution_partner_id, COUNT(*) as names, SUM(is_received) as got')->groupBy('distribution_partner_id')->get()->keyBy('distribution_partner_id');
        $lists = $all->groupBy('distribution_id');
        $out = [];
        foreach ($distributions as $id) {
            $out[$id] = $this->steps($center, $id, $locale, $lists->get($id, collect()), $counts, (string) ($audiences[$id] ?? ''));
        }

        return $out;
    }

    private function steps(int $center, int $distribution, string $locale, mixed $lists, mixed $counts, string $audience): array
    {
        $total = $lists->count();
        $rows = (int) $lists->sum(fn ($l) => $counts->get($l->id)->names ?? 0);
        $received = (int) $lists->sum(fn ($l) => $counts->get($l->id)->got ?? 0);
        $approved = $lists->where('list_approved', true)->count();
        $closed = $lists->where('receipt_approved', true)->count();

        // Setup and lists are two views of the same page; receiving and closing happen from the lists table.
        $page = fn (string $stage) => route('distributions.index', ['locale' => $locale, 'center' => $center, 'distribution' => $distribution, 'stage' => $stage]);
        $facts = [
            ['setup', $total > 0, null, $page('setup')],
            ['lists', $total > 0 && $approved === $total, $total > 0 ? $approved.'/'.$total : null, $page('lists')],
            // A list closed with families that never came has still finished receiving.
            ['receive', $total > 0 && ($closed === $total || ($approved === $total && $rows > 0 && $received === $rows)), $rows > 0 ? $received.'/'.$rows : null, $page('lists')],
            ['close', $total > 0 && $closed === $total, $total > 0 ? $closed.'/'.$total : null, $page('lists')],
        ];
        $current = null;
        $items = [];
        foreach ($facts as [$key, $done, $detail, $url]) {
            $state = $done ? 'done' : ($current === null ? 'current' : 'todo');
            $current ??= $done ? null : $key;
            $items[] = ['key' => $key, 'state' => $state, 'detail' => $detail, 'url' => $url];
        }
        // An open event has no names before the families come, so an empty list there is ready.
        $empty = $audience === 'open_event' ? 0 : $lists->filter(fn ($l) => ! $l->list_approved && ! ($counts->get($l->id)->names ?? 0))->count();

        return ['done' => count(array_filter($items, fn ($i) => $i['state'] === 'done')), 'items' => $items, 'next' => [
            'key' => $current ?? 'done', 'audience' => $audience, 'url' => $page($current === 'setup' ? 'setup' : 'lists'), 'rows' => $rows, 'received' => $received,
            'empty' => $empty, 'ready' => $total - $approved - $empty, 'pending' => $rows - $received, 'open' => $total - $closed,
        ]];
    }

    /** What is missing, as a sentence. @param array<string, mixed> $next */
    public static function sentence(array $next): string
    {
        $n = fn (string $key) => number_format($next[$key]);

        return match ($next['key']) {
            'setup' => __(in_array($next['audience'], ['program_partners', 'selected_partners'], true) ? 'distributions.next_partners' : 'distributions.next_families'),
            'lists' => implode(' ', array_filter([$next['empty'] ? __('distributions.next_empty', ['count' => $n('empty')]) : null, $next['ready'] ? __('distributions.next_ready', ['count' => $n('ready')]) : null])),
            'receive' => $next['rows'] ? __('distributions.next_pending', ['count' => $n('pending')]) : __('distributions.next_arrivals'),
            'close' => __('distributions.next_open', ['count' => $n('open')]),
            default => $next['pending'] ? __('distributions.next_done_missed', ['count' => $n('pending')]) : __('distributions.next_done'),
        };
    }
}
