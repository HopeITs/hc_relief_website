<?php

namespace App\Services\Distributions;

use Illuminate\Support\Facades\DB;

/** Read-only progress of one distribution through its six stages; it only reads, so it grants nothing. */
class DistributionSteps
{
    /** @return array{done: int, items: list<array{key: string, state: string, detail: ?string, url: string}>} */
    public function for(int $center, int $distribution, string $locale): array
    {
        $lists = DB::table('distribution_partners')->where('center_id', $center)->where('distribution_id', $distribution)->whereNull('deleted_at')->get(['id', 'list_approved', 'receipt_approved']);
        $total = $lists->count();
        $ids = $lists->pluck('id');
        $rows = $ids->isEmpty() ? 0 : DB::table('payout_list_items')->where('center_id', $center)->whereIn('distribution_partner_id', $ids)->whereNull('deleted_at')->count();
        $received = $ids->isEmpty() ? 0 : DB::table('payout_list_items')->where('center_id', $center)->whereIn('distribution_partner_id', $ids)->whereNull('deleted_at')->where('is_received', true)->count();
        $withRows = $ids->isEmpty() ? 0 : DB::table('payout_list_items')->where('center_id', $center)->whereIn('distribution_partner_id', $ids)->whereNull('deleted_at')->distinct()->count('distribution_partner_id');
        $approved = $lists->where('list_approved', true)->count();
        $closed = $lists->where('receipt_approved', true)->count();

        $edit = route('distributions.index', ['locale' => $locale, 'center' => $center, 'distribution' => $distribution]);
        $lists_url = route('distribution-lists.index', ['locale' => $locale, 'center' => $center, 'distribution' => $distribution]);
        $facts = [
            ['details', true, null, $edit],
            ['partners', $total > 0, $total > 0 ? (string) $total : null, $edit],
            ['lists', $total > 0 && $withRows === $total, $total > 0 ? $withRows.'/'.$total : null, $lists_url],
            ['approve', $total > 0 && $approved === $total, $total > 0 ? $approved.'/'.$total : null, $lists_url],
            ['receive', $rows > 0 && $received === $rows, $rows > 0 ? $received.'/'.$rows : null, $lists_url],
            ['close', $total > 0 && $closed === $total, $total > 0 ? $closed.'/'.$total : null, $lists_url],
        ];
        $current = null;
        $items = [];
        foreach ($facts as [$key, $done, $detail, $url]) {
            $state = $done ? 'done' : ($current === null ? 'current' : 'todo');
            $current ??= $done ? null : $key;
            $items[] = ['key' => $key, 'state' => $state, 'detail' => $detail, 'url' => $url];
        }

        return ['done' => count(array_filter($items, fn ($i) => $i['state'] === 'done')), 'items' => $items];
    }
}
