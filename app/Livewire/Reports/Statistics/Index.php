<?php

namespace App\Livewire\Reports\Statistics;

use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Exports\SpreadsheetWriter;
use App\Services\Reports\Statistics\StatisticsReports;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** T29: the statistics screen, one group of tables at a time. Definitions are in StatisticsReports. */
class Index extends Component
{
    /** Groups where the filters on a person (status, sex, age, marital status, status year) are offered. */
    public const PERSON_GROUPS = ['people', 'work', 'health', 'migration'];

    private const FAMILY_FILTERS = ['religion', 'round', 'program', 'state'];

    private const PERSON_FILTERS = ['status', 'sex', 'age', 'marital', 'year_from', 'year_to'];

    public int $centerId = 0;

    #[Url]
    public string $group = 'family';

    /** @var array<string, string> */
    #[Url(as: 'f')]
    public array $filters = [];

    public function mount(): void
    {
        $this->centerId = (int) app(AccountAccess::class)->centers(auth()->user(), 'reports.view')->first()?->id;
        abort_if($this->centerId === 0, 403);
        $this->normalize();
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->filters = [];
        }
        $this->normalize();
    }

    /** Values from the address bar are checked before they reach a query. */
    private function normalize(): void
    {
        $this->group = isset(StatisticsReports::GROUPS[$this->group]) ? $this->group : 'family';
        $allowed = ['religion' => ['christian', 'muslim'], 'state' => ['active', 'inactive'], 'sex' => ['male', 'female']];
        $clean = [];
        foreach (StatisticsReports::FILTERS as $key) {
            $value = $this->filters[$key] ?? '';
            if (! is_string($value) || $value === '') {
                continue;
            }
            $ok = match (true) {
                isset($allowed[$key]) => in_array($value, $allowed[$key], true),
                $key === 'round' => mb_strlen($value) <= 100,
                $key === 'aid' => $value === StatisticsReports::RELATIVES || ctype_digit($value),
                in_array($key, ['year_from', 'year_to'], true) => (bool) preg_match('/\A\d{4}\z/', $value),
                default => ctype_digit($value),
            };
            $ok && $clean[$key] = $value;
        }
        $this->filters = $clean;
    }

    /** The filters that are on screen for the group; a hidden choice never narrows the numbers. */
    private function active(): array
    {
        $keys = [...self::FAMILY_FILTERS, ...(in_array($this->group, self::PERSON_GROUPS, true) ? self::PERSON_FILTERS : []), ...($this->group === 'aid' ? ['aid'] : [])];

        return array_intersect_key($this->filters, array_flip($keys));
    }

    public function export(string $format): StreamedResponse
    {
        $this->normalize();
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);
        $user = auth()->user();
        $service = app(StatisticsReports::class);
        if (! $service->canExport($user, $this->centerId)) {
            app(AccountAuditTrail::class)->record($user->id, 'exports.operations', 'denied', $this->centerId);
            abort(403);
        }
        $rows = [];
        foreach ($service->group($user, $this->centerId, $this->group, $this->active()) as $key => $table) {
            foreach ($table['rows'] as $row) {
                foreach ($table['columns'] as $i => $column) {
                    $rows[] = [__('statistics.tables.'.$key), $row[0], __('statistics.columns.'.$column), $row[$i + 1]];
                }
            }
        }
        app(AccountAuditTrail::class)->record($user->id, 'exports.operations', 'succeeded', $this->centerId, null, null, [['field' => 'report', 'after' => 'statistics_'.$this->group], ['field' => 'rows', 'after' => count($rows)]]);

        return app(SpreadsheetWriter::class)->stream($format, 'statistics-'.$this->group, __('statistics.groups.'.$this->group),
            [__('statistics.statistic'), __('statistics.item'), __('statistics.measure'), __('statistics.columns.value')], $rows, rightToLeft: app()->getLocale() === 'ar');
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $service = app(StatisticsReports::class);
        $list = fn (string $table) => DB::table($table)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en']);

        return view('livewire.reports.statistics.index', [
            'tables' => $service->group($user, $this->centerId, $this->group, $this->active()),
            'choices' => $service->choices($user, $this->centerId),
            'centers' => app(AccountAccess::class)->centers($user, 'reports.view'),
            'programs' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en']),
            'statuses' => $list('person_statuses'), 'ages' => $list('age_ranges'), 'maritals' => $list('marital_statuses'),
            'canExport' => $service->canExport($user, $this->centerId),
        ])->layout('components.layouts.hc', ['title' => __('statistics.title')]);
    }
}
