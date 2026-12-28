<?php

namespace App\Services\Reports\Finance;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Services\Exports\SpreadsheetWriter;
use App\Support\Filters\Multi;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The finance report as the screen shows it (groupings and filters) in a file: Excel and PDF with the in-kind quantities and the filters, CSV with the figures only. */
final class FinanceReportExport
{
    public const EVENT = 'exports.finance';

    private const FIGURES = ['distributions', 'lists', 'families', 'received_families', 'cash_planned', 'cash_delivered', 'cash_pending', 'incoming', 'admin'];

    public function __construct(private FinanceReport $report, private SpreadsheetWriter $writer, private AccountAuditTrail $audit) {}

    /** @param  array<string, mixed>  $input  by, then and the filters as the page's address holds them */
    public function download(Account $actor, int $center, array $input, string $format): StreamedResponse
    {
        abort_unless(in_array($format, SpreadsheetWriter::FORMATS, true), 404);
        if (! $this->report->canExport($actor, $center)) {
            $this->audit->record($actor->id, self::EVENT, 'denied', DB::table('centers')->where('id', $center)->exists() ? $center : null);
            abort(403);
        }
        $filters = array_intersect_key($input, array_flip(['kind', 'year', 'program', 'budget', 'partner', 'city', 'place']));
        $text = fn (string $key) => is_string($input[$key] ?? null) ? $input[$key] : '';
        $r = $this->report->report($actor, $center, $text('by'), $filters, $text('then'));
        $two = $r['then'] !== '';
        $title = __('finance.title').' — '.__('finance.by_'.$r['by']).($two ? '، '.__('finance.then').': '.__('finance.by_'.$r['then']) : '');
        $figures = fn (object $row) => array_map(fn ($f) => $row->$f, self::FIGURES);

        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row->label, ...($two ? [__('finance.all_of_group')] : []), ...$figures($row)];
            foreach ($row->parts as $part) {
                $rows[] = [$row->label, $part->label, ...$figures($part)];
            }
        }
        $rows[] = [__('finance.totals'), ...($two ? [''] : []), ...$figures((object) $r['totals'])];
        $headings = [$this->heading($r['by']), ...($two ? [$this->heading($r['then'])] : []), ...array_map(fn ($f) => __('finance.'.$f), self::FIGURES)];
        $numeric = range($two ? 2 : 1, count($headings) - 1);
        $used = $this->filters($center, $filters);
        $this->audit->record($actor->id, self::EVENT, 'succeeded', $center, null, null, [['field' => 'format', 'after' => $format], ['field' => 'by', 'after' => $r['by']],
            ...($two ? [['field' => 'then', 'after' => $r['then']]] : []), ['field' => 'rows', 'after' => count($rows)]]);

        $rtl = app()->getLocale() === 'ar';
        if ($format === 'csv') {
            return $this->writer->stream('csv', 'finance-report', $title, $headings, $rows, $numeric, $rtl);
        }
        $sheets = [['sheet' => $title, 'headings' => $headings, 'rows' => $rows, 'numeric' => $numeric]];
        if ($r['in_kind']->isNotEmpty()) {
            $sheets[] = ['sheet' => __('finance.in_kind'), 'headings' => [$this->heading($r['by']), __('finance.item'), __('finance.unit'), __('finance.planned_qty'), __('finance.delivered_qty')],
                'rows' => $r['in_kind']->map(fn ($i) => [$i->label, $i->item_name, $i->unit, $i->planned, $i->delivered])->all(), 'numeric' => [3, 4]];
        }
        if ($used !== []) {
            $sheets[] = ['sheet' => __('tables.filters'), 'headings' => [__('budgets.field'), __('budgets.value')], 'rows' => $used];
        }

        return $this->writer->streamWorkbook('finance-report', $sheets, $rtl, $format, $title);
    }

    private function heading(string $by): string
    {
        return $by === 'partner' ? __('operations.partner') : __('finance.'.$by);
    }

    /** What the figures were limited to, by name. @return list<array{0: string, 1: string}> */
    private function filters(int $center, array $filters): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar as n' : "COALESCE(NULLIF(name_en, ''), name_ar) as n";
        $names = [
            'kind' => array_map(fn ($k) => __('distributions.kinds.'.$k), Multi::clean($filters['kind'] ?? null, ['cash' => 1, 'in_kind' => 1])),
            'year' => Multi::ids($filters['year'] ?? null),
            'program' => DB::table('programs')->whereIn('id', Multi::ids($filters['program'] ?? null))->selectRaw($name)->pluck('n')->all(),
            'partner' => DB::table('partners')->where('center_id', $center)->whereIn('id', Multi::ids($filters['partner'] ?? null))->selectRaw($name)->pluck('n')->all(),
            'budget' => DB::table('budgets')->where('center_id', $center)->whereIn('id', Multi::ids($filters['budget'] ?? null))->pluck('name')->all(),
            'city' => DB::table('cities')->whereIn('id', Multi::ids($filters['city'] ?? null))->selectRaw($name)->pluck('n')->all(),
            'place' => Multi::clean($filters['place'] ?? null),
        ];
        $out = [];
        foreach (array_filter($names) as $key => $values) {
            $out[] = [$this->heading($key), implode('، ', $values)];
        }

        return $out;
    }
}
