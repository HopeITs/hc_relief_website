<?php

namespace App\Services\Reports\Finance;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Distributions\Contents\Entitlement;
use App\Services\Exports\SpreadsheetWriter;
use App\Services\Payouts\PayoutReceipts;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * T20: one Excel workbook with the approved payout lists of a distribution, or of a whole year, one sheet per partner list.
 * Same rows as the screen of each list (read through PayoutReceipts), with the receipt details. Needs reports.export and
 * distributions.view in the center; every attempt is audited as exports.payouts (denied, failed, succeeded). Capped at 50,000 rows.
 */
final class PayoutExport
{
    public const EVENT = 'exports.payouts';

    public const MAX_ROWS = 50000;

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private PayoutReceipts $receipts, private SpreadsheetWriter $writer) {}

    /**
     * What to export: one distribution, a year, a month of a year, picked lists (lists[]), or everything (all=1); optionally one
     * partner, and only the families who received (rows=received) or did not yet (rows=pending).
     *
     * @param  array<string, mixed>  $scope
     */
    public function download(Account $actor, int $center, array $scope, string $format = 'xlsx'): StreamedResponse
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);
        AccountAccess::forget();
        if (! $this->access->check($actor, $center, 'reports.export') || ! $this->access->check($actor, $center, 'distributions.view')) {
            $this->audit->record($actor->id, self::EVENT, 'denied', $center);
            abort(403);
        }
        $distribution = filled($scope['distribution'] ?? null) ? (int) $scope['distribution'] : null;
        $year = filled($scope['year'] ?? null) ? (int) $scope['year'] : null;
        $month = filled($scope['month'] ?? null) ? (int) $scope['month'] : null;
        $partner = filled($scope['partner'] ?? null) ? (int) $scope['partner'] : null;
        $picked = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($scope['lists'] ?? []))))), 0, 200);
        $only = in_array($scope['rows'] ?? null, ['received', 'pending'], true) ? $scope['rows'] : null;
        abort_if($year !== null && ($year < 2000 || $year > 2100), 404);
        abort_if($month !== null && ($year === null || $month < 1 || $month > 12), 404);
        abort_if($distribution === null && $year === null && $picked === [] && empty($scope['all']), 404);

        $lists = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')->leftJoin('programs as pr', 'pr.id', '=', DB::raw('COALESCE(pp.program_id, d.program_id)'))
            ->where('dp.center_id', $center)->where('d.center_id', $center)->where('dp.list_approved', true)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->when($distribution !== null, fn ($q) => $q->where('d.id', $distribution))
            ->when($year !== null && $distribution === null, fn ($q) => $q->whereRaw('YEAR(COALESCE(d.distributed_on, d.created_at)) = ?', [$year]))
            ->when($month !== null, fn ($q) => $q->whereRaw('MONTH(COALESCE(d.distributed_on, d.created_at)) = ?', [$month]))
            ->when($partner !== null, fn ($q) => $q->where('pa.id', $partner))
            ->when($picked !== [], fn ($q) => $q->whereIn('dp.id', $picked))
            ->orderBy('d.distributed_on')->orderBy('d.id')->orderByRaw('COALESCE(pa.name_ar, dp.title)')->orderBy('dp.id')
            ->get(['dp.id', 'd.name', 'd.kind', DB::raw('COALESCE(pa.name_ar, dp.title) as partner'), 'pr.code as program']);
        abort_if($lists->isEmpty(), 404, __('finance.export_none'));
        $total = DB::table('payout_list_items')->where('center_id', $center)->whereIn('distribution_partner_id', $lists->pluck('id'))->whereNull('deleted_at')->count();
        if ($total > self::MAX_ROWS) {
            $this->audit->record($actor->id, self::EVENT, 'failed', $center);
            abort(422, __('tables.export_too_large', ['max' => number_format(self::MAX_ROWS)]));
        }
        $this->audit->record($actor->id, self::EVENT, 'succeeded', $center, null, null, AccountAuditTrail::changes([], ['scope' => $kind = $distribution !== null ? 'distribution' : ($picked !== [] ? 'picked' : ($month !== null ? 'month' : ($year !== null ? 'year' : 'all'))),
            'target' => $distribution ?? ($month !== null ? $year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT) : $year), 'sheets' => $lists->count(), 'rows' => $total]));

        $multiple = $lists->pluck('name')->unique()->count() > 1;
        $sheets = (function () use ($lists, $actor, $center, $multiple, $only) {
            foreach ($lists as $list) {
                $cash = $list->kind === 'cash';
                yield [
                    'sheet' => ($multiple ? $list->name.' - ' : '').trim($list->partner.' '.$list->program),
                    'headings' => [__('finance.x_family'), __('finance.x_receiver'), __('finance.x_members'), __($cash ? 'finance.x_amount' : 'finance.x_items'), __('finance.x_received'), __('finance.x_received_on'), __('finance.x_method'), __('finance.x_staff'), __('finance.x_reason'), __('finance.x_proxy')],
                    'numeric' => $cash ? [2, 3] : [2],
                    'rows' => (function () use ($list, $actor, $center, $cash, $only) {
                        foreach ($this->receipts->all($actor, $center, (int) $list->id) as $r) {
                            if ($only !== null && (bool) $r->is_received !== ($only === 'received')) {
                                continue;
                            }
                            yield [
                                $r->code, $r->receiver, $r->members_count,
                                $cash ? $r->amount : Entitlement::text($r->lines),
                                $r->is_received ? __('finance.yes') : __('finance.no'), $r->received_at ? substr($r->received_at, 0, 10) : '',
                                $r->receipt_method ? __('payouts.method_'.$r->receipt_method) : '', $r->received_by_name, $r->manual_reason, PayoutReceipts::proxyText($r),
                            ];
                        }
                    })(),
                ];
            }
        })();

        $name = 'payout-lists-'.match ($kind) {
            'distribution' => 'distribution-'.$distribution,
            'month' => $year.'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT),
            'year' => (string) $year,
            default => $kind,
        };

        return $this->writer->streamWorkbook($name, $sheets, app()->getLocale() === 'ar', $format, __('finance.export').($multiple ? '' : ' — '.$lists->first()->name));
    }
}
