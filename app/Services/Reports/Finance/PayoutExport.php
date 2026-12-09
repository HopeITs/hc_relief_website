<?php

namespace App\Services\Reports\Finance;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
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

    /** @param array{distribution?: mixed, year?: mixed} $scope */
    public function download(Account $actor, int $center, array $scope): StreamedResponse
    {
        AccountAccess::forget();
        if (! $this->access->check($actor, $center, 'reports.export') || ! $this->access->check($actor, $center, 'distributions.view')) {
            $this->audit->record($actor->id, self::EVENT, 'denied', $center);
            abort(403);
        }
        $distribution = filled($scope['distribution'] ?? null) ? (int) $scope['distribution'] : null;
        $year = filled($scope['year'] ?? null) ? (int) $scope['year'] : null;
        abort_if($distribution === null && ($year === null || $year < 2000 || $year > 2100), 404);

        $lists = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->join('partners as pa', 'pa.id', '=', 'pp.partner_id')->join('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->where('dp.center_id', $center)->where('d.center_id', $center)->where('dp.list_approved', true)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->when($distribution !== null, fn ($q) => $q->where('d.id', $distribution), fn ($q) => $q->whereRaw('YEAR(COALESCE(d.distributed_on, d.created_at)) = ?', [$year]))
            ->orderBy('d.distributed_on')->orderBy('d.id')->orderBy('pa.name_ar')->orderBy('dp.id')
            ->get(['dp.id', 'd.name', 'd.kind', 'pa.name_ar as partner', 'pr.code as program']);
        abort_if($lists->isEmpty(), 404, __('finance.export_none'));
        $total = DB::table('payout_list_items')->where('center_id', $center)->whereIn('distribution_partner_id', $lists->pluck('id'))->whereNull('deleted_at')->count();
        if ($total > self::MAX_ROWS) {
            $this->audit->record($actor->id, self::EVENT, 'failed', $center);
            abort(422, __('tables.export_too_large', ['max' => number_format(self::MAX_ROWS)]));
        }
        $this->audit->record($actor->id, self::EVENT, 'succeeded', $center, null, null, AccountAuditTrail::changes([], ['scope' => $distribution !== null ? 'distribution' : 'year', 'target' => $distribution ?? $year, 'sheets' => $lists->count(), 'rows' => $total]));

        $multiple = $lists->pluck('name')->unique()->count() > 1;
        $sheets = (function () use ($lists, $actor, $center, $multiple) {
            foreach ($lists as $list) {
                $cash = $list->kind === 'cash';
                yield [
                    'sheet' => ($multiple ? $list->name.' - ' : '').$list->partner.' '.$list->program,
                    'headings' => [__('finance.x_family'), __('finance.x_receiver'), __('finance.x_members'), __($cash ? 'finance.x_amount' : 'finance.x_items'), __('finance.x_received'), __('finance.x_received_on'), __('finance.x_method'), __('finance.x_staff'), __('finance.x_reason')],
                    'numeric' => $cash ? [2, 3] : [2],
                    'rows' => (function () use ($list, $actor, $center, $cash) {
                        foreach ($this->receipts->all($actor, $center, (int) $list->id) as $r) {
                            yield [
                                $r->code, $r->receiver, $r->members_count,
                                $cash ? $r->amount : collect($r->lines)->map(fn ($l) => $l['item_name'].': '.rtrim(rtrim($l['total'], '0'), '.').' '.$l['unit'])->implode('; '),
                                $r->is_received ? __('finance.yes') : __('finance.no'), $r->received_at ? substr($r->received_at, 0, 10) : '',
                                $r->receipt_method ? __('payouts.method_'.$r->receipt_method) : '', $r->received_by_name, $r->manual_reason,
                            ];
                        }
                    })(),
                ];
            }
        })();

        return $this->writer->streamWorkbook($distribution !== null ? 'payout-lists-distribution-'.$distribution : 'payout-lists-'.$year, $sheets, app()->getLocale() === 'ar');
    }
}
