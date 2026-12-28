<?php

namespace App\Livewire\Reports\Statistics;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Exports\SpreadsheetWriter;
use App\Services\Reports\ReportCache;
use App\Services\Reports\Statistics\StatisticsReports;
use App\Support\Cities;
use App\Support\Filters\Multi;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** T29: the statistics screen, one group of tables at a time. Definitions are in StatisticsReports. */
class Index extends Component
{
    use AsksFilters;

    /** Groups where the filters on a person (status, sex, age, marital status, status year) are offered. */
    public const PERSON_GROUPS = ['people', 'work', 'health', 'migration'];

    private const FAMILY_FILTERS = ['religion', 'city', 'round', 'program', 'state'];

    private const PERSON_FILTERS = ['status', 'sex', 'age', 'marital', 'year_from', 'year_to'];

    public int $centerId = 0;

    #[Url]
    public string $group = 'family';

    /** @var array<string, string|list<string>> */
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
            if (in_array($key, ['year_from', 'year_to'], true)) {
                is_scalar($value) && preg_match('/\A\d{4}\z/', (string) $value) && $clean[$key] = (string) $value;

                continue;
            }
            $value = match (true) {
                isset($allowed[$key]) => array_values(array_intersect(Multi::clean($value), $allowed[$key])),
                $key === 'round' => Multi::clean($value),
                $key === 'aid' => Multi::clean($value, pattern: '/\A(\d+|'.StatisticsReports::RELATIVES.')\z/'),
                default => Multi::clean($value, pattern: '/\A\d+\z/'),
            };
            $value !== [] && $clean[$key] = $value;
        }
        $this->filters = $clean;
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $user = auth()->user();
        $ar = app()->getLocale() === 'ar';
        $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
        $choices = app(StatisticsReports::class)->choices($user, $this->centerId);
        $list = fn (string $table) => DB::table($table)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($r) => [$r->id => $name($r)])->all();
        $person = in_array($this->group, self::PERSON_GROUPS, true);
        $field = fn (string $key, array $options, bool $hidden = false, array $more = []) => ['model' => 'filters.'.$key, 'label' => __('statistics.filters.'.$key), 'options' => $options, 'chosen' => $this->filters[$key] ?? [], 'hidden' => $hidden] + $more;
        $groups = collect(array_keys(StatisticsReports::GROUPS))->mapWithKeys(fn ($g) => [$g => __('statistics.groups.'.$g)])->all();

        return [
            'group' => ['model' => 'group', 'label' => __('statistics.groups_label'), 'options' => $groups, 'single' => true, 'words' => [
                'family' => ['العائلة', 'family'], 'energy' => ['الطاقة', 'الكهرباء', 'energy'], 'aid' => ['المساعدات', 'aid'], 'people' => ['الأفراد', 'people'],
                'work' => ['العمل', 'work'], 'health' => ['الصحة', 'الأمراض', 'health'], 'migration' => ['السفر', 'الهجرة', 'migration'],
            ]],
            'religion' => $field('religion', ['christian' => __('statistics.christian'), 'muslim' => __('statistics.muslim')], more: ['words' => ['christian' => ['مسيحيين', 'مسيحية'], 'muslim' => ['مسلمين', 'مسلمة', 'اسلام']]]),
            'city' => $field('city', Cities::options()),
            'round' => $field('round', array_combine($choices['rounds'], $choices['rounds'])),
            'program' => $field('program', DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$name($p)])->all()),
            'state' => $field('state', ['active' => __('statistics.active'), 'inactive' => __('statistics.inactive')], more: ['words' => ['active' => ['فعالة', 'الفعالة'], 'inactive' => ['غير فعالة', 'الموقوفة']]]),
            'status' => $field('status', $list('person_statuses'), ! $person),
            'sex' => $field('sex', ['male' => __('statistics.male'), 'female' => __('statistics.female')], ! $person, ['words' => ['male' => ['ذكور', 'رجال', 'male'], 'female' => ['إناث', 'نساء', 'female']]]),
            'age' => $field('age', $list('age_ranges'), ! $person, ['ages' => DB::table('age_ranges')->where('is_active', true)->whereNotNull('min_age')->get(['id', 'min_age', 'max_age'])
                ->mapWithKeys(fn ($a) => [$a->id => [(int) $a->min_age, (int) ($a->max_age ?? 130)]])->all()]),
            'marital' => $field('marital', $list('marital_statuses'), ! $person),
            'aid' => $field('aid', $choices['aids'], $this->group !== 'aid'),
            'year_from' => ['model' => 'filters.year_from', 'label' => __('statistics.filters.year_from'), 'options' => [], 'bound' => 'from'],
            'year_to' => ['model' => 'filters.year_to', 'label' => __('statistics.filters.year_to'), 'options' => [], 'bound' => 'to'],
        ];
    }

    public function recalculate(): void
    {
        ReportCache::forget($this->cacheKey());
    }

    /** @return array<mixed> */
    private function cacheKey(): array
    {
        return ['statistics', $this->centerId, $this->group, $this->active()];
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
        $this->normalize();
        $user = auth()->user();
        $service = app(StatisticsReports::class);
        // choices() checks access, before a kept result is handed out
        $fields = $this->askFields();
        ['data' => $tables, 'at' => $at] = ReportCache::remember($this->cacheKey(), fn () => $service->group($user, $this->centerId, $this->group, $this->active()));

        return view('livewire.reports.statistics.index', [
            'tables' => $tables,
            'at' => $at,
            'fields' => $fields,
            'centers' => app(AccountAccess::class)->centers($user, 'reports.view'),
            'canExport' => $service->canExport($user, $this->centerId),
        ])->layout('components.layouts.hc', ['title' => __('statistics.title')]);
    }
}
