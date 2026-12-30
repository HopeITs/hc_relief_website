<?php

namespace App\Services\Reports\Operations;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Services\Exports\SpreadsheetWriter;
use App\Services\Reports\Months\MonthChanges;
use App\Services\Reports\Months\ReportMoment;
use App\Services\Reports\Months\ReportMonths;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * T24: the Excel/CSV file of an operations report, built from the same service calls as the screen so the file always matches it.
 * Needs reports.export (and the report's own capabilities); the export is audited (`exports.operations`).
 */
final class OperationsExport
{
    public function __construct(private OperationsReports $reports, private SpreadsheetWriter $writer, private AccountAuditTrail $audit, private MonthChanges $changes, private ReportMonths $months) {}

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

        $moment = function (string $key) use ($center, $p): ReportMoment {
            $asked = is_string($p[$key] ?? null) && $p[$key] !== '' ? $p[$key] : 'today';

            return ReportMoment::parse($center, $asked) ?? abort(404);
        };
        $age = fn (array $filters) => in_array($p['names'] ?? null, [null, ''], true) ? [$ageHeads, $ageRows($r->ageGender($actor, $center, $filters))]
            : [[__('operations.family'), __('months.person'), __('months.sex'), __('months.birth_date'), __('months.age')],
                $r->members($actor, $center, $filters, (string) $p['names'])->map(fn ($m) => [$m->code, $m->name, $m->sex === null ? '' : __('operations.'.$m->sex), $m->birth_date, $m->age])->all()];

        return match ($report) {
            'age_gender' => $age(['scope' => $p['scope'] ?? 'all', 'program' => $p['program'] ?? null, 'city' => $p['city'] ?? null, 'moment' => $moment('moment')]),
            'distribution_age_gender' => $age(['distribution' => $p['distribution'] ?? null, 'partner' => $p['partner'] ?? null]),
            'why' => (function () use ($actor, $center, $p, $moment) {
                [$from, $to] = [$moment('first'), $moment('second')];
                $d = $this->changes->between($actor, $center, $from, $to, ['scope' => $p['scope'] ?? 'all', 'program' => $p['program'] ?? null, 'city' => $p['city'] ?? null]);
                $reason = $d['reasons'][(string) ($p['names'] ?? '')] ?? null;
                if ($reason !== null) {
                    return [[__('months.reason_of_change'), __('operations.family'), __('months.person'), __('months.age_before'), __('months.age_after')],
                        $this->changes->names($reason['rows'])->map(fn ($m) => [$reason['label'], $m->code, $m->name, $m->before, $m->after])->all()];
                }
                $rows = [[$from->label(), '', $d['from']], [$to->label(), '', $d['to']]];
                foreach (['joined', 'left', 'same'] as $group) {
                    foreach ($d['reasons'] as $x) {
                        $x['group'] === $group && $rows[] = [__('months.groups.'.$group), $x['label'], ($group === 'left' ? -1 : 1) * count($x['rows'])];
                    }
                }

                return [[__('months.kind'), __('months.reason_of_change'), __('operations.count')], $rows];
            })(),
            'months' => [[__('months.month'), __('months.version'), __('months.as_of_day'), __('months.people'), __('months.kept_on'), __('months.kept_by'), __('months.reason')],
                $this->months->list($actor, $center)->map(fn ($m) => [$m->month, $m->version, $m->as_of, $m->people, substr((string) $m->created_at, 0, 10), $m->by ?? __('months.by_itself'), $m->reason])->all()],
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
