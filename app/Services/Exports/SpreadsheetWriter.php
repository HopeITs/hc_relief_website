<?php

declare(strict_types=1);

namespace App\Services\Exports;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams rows as an Excel workbook (.xlsx), a UTF-8 CSV with BOM (opens in Excel with Arabic intact), or the printable page that the
 * browser saves as PDF. Excel and PDF carry the Hope Center template (name, title, date, red headings). Excel and CSV rows are written as they are
 * read, so a long list never sits in memory. Text never runs as a formula: Excel cells are typed as text, and a CSV value starting with
 * = + - @ or a control character gets a leading apostrophe.
 */
final class SpreadsheetWriter
{
    public const FORMATS = ['xlsx', 'csv', 'pdf'];

    /** A browser cannot lay out more printed rows than this; the page says so and points to Excel. */
    public const PDF_MAX_ROWS = 3000;

    private const RED = 'BE1F24';

    private const STRIPE = 'F7F4F4';

    private const TYPES = ['xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'csv' => 'text/csv; charset=UTF-8'];

    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|float|bool|null>>  $rows
     * @param  list<int>  $numeric  zero-based columns written as numbers when the value is a plain decimal of at most 15 digits
     */
    public function stream(string $format, string $name, string $sheet, array $headings, iterable $rows, array $numeric = [], bool $rightToLeft = false): StreamedResponse
    {
        $format = in_array($format, self::FORMATS, true) ? $format : 'xlsx';
        if ($format === 'pdf') {
            return $this->printable($sheet, [['sheet' => $sheet, 'headings' => $headings, 'rows' => $rows]], $rightToLeft);
        }
        $file = (preg_replace('/[^A-Za-z0-9_-]/', '_', $name) ?: 'export').'-'.now()->format('Ymd-Hi').'.'.$format;

        return new StreamedResponse(function () use ($format, $sheet, $headings, $rows, $numeric, $rightToLeft) {
            if ($format === 'csv') {
                $writer = new CsvWriter;
                $writer->openToFile('php://output');
                $writer->addRow(new Row(array_map(fn ($h) => new StringCell($this->csvSafe((string) $h)), array_values($headings))));
                foreach ($rows as $values) {
                    $writer->addRow(new Row(array_map(fn ($v) => new StringCell($this->csvSafe($this->plain($v))), array_values($values))));
                }
                $writer->close();

                return;
            }
            $options = new Options;
            foreach (array_values($headings) as $column => $heading) {
                $options->setColumnWidth(max(12, min(40, mb_strlen($heading) + 6)), $column + 1);
            }
            $writer = new XlsxWriter($options);
            $writer->openToFile('php://output');
            $current = $writer->getCurrentSheet()->setName(mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $sheet), 0, 31) ?: 'Export');
            $this->sheet($writer, $current, $sheet, $headings, $rows, $numeric, $rightToLeft);
            $writer->close();
        }, 200, [
            'Content-Type' => self::TYPES[$format],
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * One Excel workbook with several sheets, written as they are read. Sheet names are made unique and at most 31 characters.
     *
     * @param  iterable<array{sheet: string, headings: list<string>, rows: iterable<list<string|int|float|bool|null>>, numeric?: list<int>}>  $sheets
     */
    public function streamWorkbook(string $name, iterable $sheets, bool $rightToLeft = false, string $format = 'xlsx', ?string $title = null): StreamedResponse
    {
        if ($format === 'pdf') {
            return $this->printable($title ?? $name, $sheets, $rightToLeft);
        }
        $file = (preg_replace('/[^A-Za-z0-9_-]/', '_', $name) ?: 'export').'-'.now()->format('Ymd-Hi').'.xlsx';

        return new StreamedResponse(function () use ($sheets, $rightToLeft) {
            $options = new Options;
            foreach (range(1, 12) as $column) {
                $options->setColumnWidth(22, $column);
            }
            $writer = new XlsxWriter($options);
            $writer->openToFile('php://output');
            $used = [];
            $first = true;
            foreach ($sheets as $sheet) {
                $base = mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $sheet['sheet']), 0, 28) ?: 'Sheet';
                $title = $base;
                for ($n = 2; in_array(mb_strtolower($title), $used, true); $n++) {
                    $title = $base.' '.$n;
                }
                $used[] = mb_strtolower($title);
                $current = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $first = false;
                $current->setName($title);
                $this->sheet($writer, $current, $sheet['sheet'], $sheet['headings'], $sheet['rows'], $sheet['numeric'] ?? [], $rightToLeft);
            }
            $writer->close();
        }, 200, [
            'Content-Type' => self::TYPES['xlsx'],
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** One sheet in the Hope Center template: name and title, export date, an empty line, red headings (frozen), striped rows. */
    private function sheet(XlsxWriter $writer, Sheet $sheet, string $title, array $headings, iterable $rows, array $numeric, bool $rightToLeft): void
    {
        $sheet->setSheetView((new SheetView(rightToLeft: $rightToLeft))->withFreezeRow(5));
        $writer->addRow(new Row([new StringCell(__('hc.organization').' — '.$title, new Style(fontBold: true, fontSize: 14, fontColor: self::RED))]));
        $writer->addRow(new Row([new StringCell(__('tables.exported_at', ['date' => now()->format('Y-m-d H:i')]), new Style(fontColor: '6D6E71'))]));
        $writer->addRow(new Row([new StringCell('')]));
        $head = new Style(fontBold: true, fontColor: Color::WHITE, backgroundColor: self::RED);
        $writer->addRow(new Row(array_map(fn ($h) => new StringCell((string) $h, $head), array_values($headings))));
        $stripe = new Style(backgroundColor: self::STRIPE);
        $line = 0;
        foreach ($rows as $values) {
            $style = ++$line % 2 === 0 ? $stripe : null;
            $cells = [];
            foreach (array_values($values) as $index => $value) {
                $cells[] = $this->cell($value, in_array($index, $numeric, true), $style);
            }
            $writer->addRow(new Row($cells));
        }
    }

    /** @param  iterable<array{sheet: string, headings: list<string>, rows: iterable<list<mixed>>}>  $sheets */
    private function printable(string $title, iterable $sheets, bool $rightToLeft): StreamedResponse
    {
        return new StreamedResponse(function () use ($title, $sheets, $rightToLeft) {
            $sections = [];
            $left = self::PDF_MAX_ROWS;
            $truncated = false;
            foreach ($sheets as $sheet) {
                $rows = [];
                foreach ($sheet['rows'] as $values) {
                    if ($left === 0) {
                        $truncated = true;
                        break;
                    }
                    $rows[] = array_map(fn ($v) => $this->plain($v), array_values($values));
                    $left--;
                }
                $sections[] = ['title' => $sheet['sheet'], 'headings' => array_values($sheet['headings']), 'rows' => $rows];
            }
            echo view('exports.print', compact('title', 'sections', 'truncated', 'rightToLeft'))->render();
        }, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cell(mixed $value, bool $numeric, ?Style $style = null): Cell
    {
        $text = $this->plain($value);
        if ($numeric && preg_match('/\A-?\d{1,15}(\.\d{1,6})?\z/', $text) === 1 && strlen(str_replace(['-', '.'], '', $text)) <= 15) {
            return Cell::fromValue(str_contains($text, '.') ? (float) $text : (int) $text, $style);
        }

        return new StringCell($text, $style);
    }

    private function plain(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? __('tables.yes') : __('tables.no'),
            default => (string) $value,
        };
    }

    private function csvSafe(string $text): string
    {
        return preg_match('/\A[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
