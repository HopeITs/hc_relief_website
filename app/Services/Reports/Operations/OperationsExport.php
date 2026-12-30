<?php

namespace App\Services\Reports\Operations;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Services\Exports\SpreadsheetWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * T24: the Excel/CSV file of an operations report, built from the same service calls as the screen so the file always matches it.
 * Needs reports.export (and the report's own capabilities); the export is audited (`exports.operations`).
 */
final class OperationsExport
{
    public function __construct(private OperationsReports $reports, private SpreadsheetWriter $writer, private AccountAuditTrail $audit) {}

    /** @return array{0: list<string>, 1: list<list<mixed>>} headings and rows */
    public function table(Account $actor, int $center, string $report, array $p): array
    {
        $r = $this->reports;
        $ageHeads = [__('operations.age_range'), __('operations.male'), __('operations.female'), __('operations.unspecified'), __('operations.total')];
        $ageRows = function (array $data) {
            $rows = array_map(fn ($x) => [$x['label'], $x['male'], $x['female'], $x['unspecified'], $x['total']], $data['rows']);
            $rows[] = [__('operations.total'), $data['totals']['male'], $data['totals']['female'], $data['totals']['unspecified'], $data['totals']['total']];

            return $rows;
        };

        return match ($report) {
            'age_gender' => [$ageHeads, $ageRows($r->ageGender($actor, $center, ['scope' => $p['scope'] ?? 'all', 'program' => $p['program'] ?? null, 'city' => $p['city'] ?? null]))],
            'distribution_age_gender' => [$ageHeads, $ageRows($r->ageGender($actor, $center, ['distribution' => $p['distribution'] ?? null, 'partner' => $p['partner'] ?? null]))],
            'compare' => (function () use ($r, $actor, $center, $p) {
                $d = $r->compare($actor, $center, (int) ($p['distribution'] ?? 0), $p['partner'] ?? null);
                $rows = [];
                foreach ($d['new'] as $f) {
                    $rows[] = [__('operations.new_families'), $f['code'], $f['receiver']];
                }
                foreach ($d['dropped'] as $f) {
                    $rows[] = [__('operations.dropped_families'), $f['code'], $f['receiver']];
                }

                return [[__('operations.kind'), __('operations.family'), __('operations.receiver')], $rows];
            })(),
            'schedule' => (function () use ($r, $actor, $center, $p) {
                $d = $r->schedule($actor, $center, $p['year'] ?? (int) now()->year, $p['program'] ?? null, $p['city'] ?? null);

                return [[__('operations.partner'), __('operations.program'), ...array_values($d['distributions'])],
                    array_map(fn ($row) => [$row['partner'], $row['program'], ...array_map(fn ($c) => $c ?? __('operations.no_date'), array_values($row['cells']))], $d['rows'])];
            })(),
            'indicators' => (function () use ($r, $actor, $center, $p) {
                $rows = [];
                foreach ($r->indicators($actor, $center, $p['year'] ?? null, $p['city'] ?? null) as $group => $items) {
                    foreach ($items as $key => $value) {
                        $rows[] = [__('operations.groups.'.$group), __('operations.indicators.'.$key), $value];
                    }
                }

                return [[__('operations.group'), __('operations.indicator'), __('operations.value')], $rows];
            })(),
            'productivity' => (function () use ($r, $actor, $center, $p) {
                $rows = $r->productivity($actor, $center, (string) ($p['from'] ?? now()->startOfMonth()->toDateString()), (string) ($p['to'] ?? now()->toDateString()))
                    ->map(fn ($x) => [$x->name, $x->families, $x->people, $x->visits, $x->complaints, $x->closed, $x->receipts, $x->events])->all();

                return [[__('operations.account'), __('operations.cols.families'), __('operations.cols.people'), __('operations.cols.visits'), __('operations.cols.complaints'), __('operations.cols.closed'), __('operations.cols.receipts'), __('operations.cols.events')], $rows];
            })(),
            'received_families' => [[__('operations.family'), __('operations.receiver'), __('operations.times_received'), __('operations.received_dates')],
                $r->receivedFamilies($actor, $center, (string) ($p['from'] ?? now()->startOfMonth()->toDateString()), (string) ($p['to'] ?? now()->toDateString()), $p['partner'] ?? null, $p['distribution'] ?? null, $p['city'] ?? null)
                    ->map(fn ($x) => [$x->code, $x->receiver, $x->times, $x->dates])->all()],
            default => abort(404),
        };
    }

    public function download(Account $actor, int $center, string $report, array $p, string $format): StreamedResponse
    {
        abort_unless(in_array($report, OperationsReports::REPORTS, true), 404);
        if (! $this->reports->canExport($actor, $center) || ($report === 'productivity' && ! $this->reports->canProductivity($actor, $center))) {
            $this->audit->record($actor->id, 'exports.operations', 'denied', $center);
            abort(403);
        }
        [$headings, $rows] = $this->table($actor, $center, $report, $p);
        abort_if(count($rows) > 50000, 422);
        $this->audit->record($actor->id, 'exports.operations', 'succeeded', $center, null, null, [['field' => 'report', 'after' => $report], ['field' => 'rows', 'after' => count($rows)]]);

        return $this->writer->stream($format, 'operations-'.$report, __('operations.reports.'.$report), $headings, $rows, rightToLeft: app()->getLocale() === 'ar');
    }
}
