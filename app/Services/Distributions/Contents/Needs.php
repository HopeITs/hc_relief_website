<?php

namespace App\Services\Distributions\Contents;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Exports\SpreadsheetWriter;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Schema v9: the needs sheet of an in-kind distribution, added up from the lines on its lists (all of them or one), so it
 * always matches the lists. Approved and draft lists are counted apart.
 */
final class Needs
{
    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private SpreadsheetWriter $writer) {}

    /** @return array<string, mixed> distribution, lists, list, families, items, kits */
    public function of(Account $actor, int $center, int $distribution, ?int $list = null): array
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'distributions.view'), 403);
        $d = DB::table('distributions')->where('id', $distribution)->where('center_id', $center)->whereNull('deleted_at')->first(['id', 'name', 'kind', 'distributed_on']);
        abort_if($d === null || $d->kind !== 'in_kind', 404);
        // Left joins: a list without a partner is named by its title.
        $lists = DB::table('distribution_partners as dp')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('dp.distribution_id', $distribution)->whereNull('dp.deleted_at')->orderByRaw('COALESCE(pa.name_ar, dp.title)')->orderBy('dp.id')
            ->selectRaw('dp.id, COALESCE(pa.name_ar, dp.title) as name_ar, COALESCE(pa.name_en, dp.title) as name_en, dp.list_approved')->get();
        $list = $list !== null && $lists->contains('id', $list) ? $list : null;

        // Quantities are added in hundredths so that decimals never drift.
        $items = [];
        $kits = [];
        $families = ['approved' => 0, 'draft' => 0];
        $rows = DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')
            ->where('dp.distribution_id', $distribution)->whereNull('dp.deleted_at')->whereNull('pl.deleted_at')->when($list, fn ($q) => $q->where('dp.id', $list))
            ->orderBy('pl.id')->select(['pl.items', 'dp.list_approved'])->cursor();
        foreach ($rows as $row) {
            $state = $row->list_approved ? 'approved' : 'draft';
            $families[$state]++;
            $ofFamily = [];
            foreach (json_decode((string) $row->items, true) ?: [] as $line) {
                $key = $line['item_name'].'|'.$line['unit'];
                $items[$key] ??= ['category' => null, 'item_name' => $line['item_name'], 'unit' => $line['unit'], 'approved' => 0, 'draft' => 0];
                $items[$key]['category'] ??= $line['category'] ?? null;
                $items[$key][$state] += (int) round((float) $line['total'] * 100);
                if (isset($line['kit'])) {
                    $ofFamily[$line['kit']] = $line['kits'];
                }
            }
            foreach ($ofFamily as $kit => $count) {
                $kits[$kit] ??= ['kit' => (string) $kit, 'approved' => 0, 'draft' => 0, 'spread' => []];
                $kits[$kit][$state] += (int) round((float) $count * 100);
                $size = Entitlement::trim($count);
                $kits[$kit]['spread'][$size] = ($kits[$kit]['spread'][$size] ?? 0) + 1;
            }
        }
        $plain = fn (int $hundredths) => Entitlement::trim(Entitlement::decimal($hundredths / 100));
        $numbers = fn (array $row) => array_merge($row, ['approved' => $plain($row['approved']), 'draft' => $plain($row['draft']), 'total' => $plain($row['approved'] + $row['draft'])]);
        usort($items, fn ($a, $b) => [$a['category'] ?? '', $a['item_name']] <=> [$b['category'] ?? '', $b['item_name']]);
        ksort($kits);

        return ['distribution' => $d, 'lists' => $lists, 'list' => $list, 'families' => $families, 'items' => array_map($numbers, $items),
            'kits' => array_values(array_map(function (array $kit) use ($numbers) {
                ksort($kit['spread'], SORT_NUMERIC);

                return $numbers($kit);
            }, $kits))];
    }

    public function canExport(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'reports.export');
    }

    public function export(Account $actor, int $center, int $distribution, ?int $list, string $format): StreamedResponse
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);
        if (! $this->canExport($actor, $center)) {
            $this->audit->record($actor->id, 'exports.needs', 'denied', $center);
            abort(403);
        }
        $needs = $this->of($actor, $center, $distribution, $list);
        $chosen = $needs['lists']->firstWhere('id', $needs['list']);
        $title = $needs['distribution']->name.($chosen ? ' - '.(app()->getLocale() === 'ar' ? $chosen->name_ar : ($chosen->name_en ?: $chosen->name_ar)) : '');
        $this->audit->record($actor->id, 'exports.needs', 'succeeded', $center, 'distributions', $distribution, [['field' => 'format', 'after' => $format]]);
        $sheets = [['sheet' => __('catalogue.items_section'),
            'headings' => [__('catalogue.category'), __('catalogue.item'), __('catalogue.unit'), __('catalogue.approved'), __('catalogue.draft'), __('catalogue.total')],
            'rows' => array_map(fn ($i) => [$i['category'], $i['item_name'], $i['unit'], $i['approved'], $i['draft'], $i['total']], $needs['items']), 'numeric' => [3, 4, 5]]];
        if ($needs['kits'] !== []) {
            $sheets[] = ['sheet' => __('catalogue.kits_section'),
                'headings' => [__('catalogue.kit'), __('catalogue.approved'), __('catalogue.draft'), __('catalogue.total'), __('catalogue.per_family')],
                'rows' => array_map(fn ($k) => [$k['kit'], $k['approved'], $k['draft'], $k['total'],
                    collect($k['spread'])->map(fn ($families, $count) => __('catalogue.spread', ['families' => $families, 'count' => $count]))->implode('، ')], $needs['kits']), 'numeric' => [1, 2, 3]];
        }

        return $this->writer->streamWorkbook('needs-'.$distribution, $sheets, app()->getLocale() === 'ar', $format, $title);
    }
}
