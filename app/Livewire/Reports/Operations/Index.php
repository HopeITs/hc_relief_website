<?php

namespace App\Livewire\Reports\Operations;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Reports\Months\MonthChanges;
use App\Services\Reports\Months\ReportMoment;
use App\Services\Reports\Months\ReportMonths;
use App\Services\Reports\Operations\OperationsReports;
use App\Services\Reports\ReportCache;
use App\Support\Cities;
use App\Support\Filters\Multi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

/** T24: the operations reports (age and gender, distribution age and gender, comparison, work schedule, indicators, staff productivity). Rules are in OperationsReports. */
class Index extends Component
{
    use AsksFilters;

    public int $centerId = 0;

    #[Url]
    public string $report = 'age_gender';

    #[Url]
    public string $scope = 'all';

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $program = [];

    /** @var list<string>|string */
    #[Url]
    public $distribution = [];

    /** @var list<string>|string */
    #[Url]
    public $partner = [];

    /** @var list<string>|string */
    #[Url]
    public $year = [];

    /** @var list<string>|string */
    #[Url]
    public $city = [];

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /** What the age and gender report is read as of: 'today', 'day' (then $day), or a kept month 'm:ID'. */
    #[Url]
    public string $moment = 'today';

    #[Url]
    public string $day = '';

    /** The two moments of "why did the number change". */
    #[Url]
    public string $first = '';

    #[Url]
    public string $second = '';

    /** The number whose names are open: a row of the ages, 'all', or a reason. */
    #[Url]
    public string $names = '';

    public string $keepMonth = '';

    public string $keepReason = '';

    public ?string $kept = null;

    public function mount(): void
    {
        $this->centerId = (int) app(AccountAccess::class)->centers(auth()->user(), 'reports.view')->first()?->id;
        abort_if($this->centerId === 0, 403);
        $this->from = $this->from !== '' ? $this->from : now()->startOfMonth()->toDateString();
        $this->to = $this->to !== '' ? $this->to : now()->toDateString();
        $this->normalize();
    }

    private function service(): OperationsReports
    {
        return app(OperationsReports::class);
    }

    /** Only reports the account may open; a changed center starts from clean filters. */
    private function normalize(): void
    {
        $user = auth()->user();
        $this->service()->distributions($user, $this->centerId);
        $this->report = in_array($this->report, OperationsReports::REPORTS, true) && ($this->report !== 'productivity' || $this->service()->canProductivity($user, $this->centerId)) ? $this->report : 'age_gender';
        $this->scope = in_array($this->scope, ['all', 'active'], true) ? $this->scope : 'all';
        foreach (['from', 'to'] as $date) {
            if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $this->{$date}) || strtotime($this->{$date}) === false) {
                $this->{$date} = $date === 'from' ? now()->startOfMonth()->toDateString() : now()->toDateString();
            }
        }
        $c = $this->centerId;
        $this->day = $this->day !== '' && ReportMoment::parse($c, $this->day)?->key === $this->day ? $this->day : now()->toDateString();
        $this->moment = $this->moment === 'day' || (str_starts_with($this->moment, 'm:') && ReportMoment::parse($c, $this->moment) !== null) ? $this->moment : 'today';
        if ($this->report === 'why') {
            $this->first = ReportMoment::parse($c, $this->first)?->key ?? (string) array_key_first(app(ReportMonths::class)->choices($c));
            $this->second = ReportMoment::parse($c, $this->second)?->key ?? 'today';
        }
        $this->names = preg_match('/\A[a-z0-9_]{0,40}\z/', $this->names) === 1 ? $this->names : '';
        $this->year = Multi::clean($this->year, pattern: '/\A20\d{2}\z/') ?: [(string) now()->year];
        $this->program = Multi::clean($this->program, pattern: '/\A\d+\z/');
        $this->city = Multi::clean($this->city, pattern: '/\A\d+\z/');
        $this->partner = Multi::clean($this->partner, pattern: '/\A\d+\z/');
        $this->distribution = Multi::clean($this->distribution, pattern: '/\A\d+\z/');
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $user = auth()->user();
        $ar = app()->getLocale() === 'ar';
        $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
        $reports = collect(OperationsReports::REPORTS)->filter(fn ($r) => $r !== 'productivity' || $this->service()->canProductivity($user, $this->centerId))
            ->mapWithKeys(fn ($r) => [$r => __('operations.reports.'.$r)])->all();
        $uses = fn (string ...$of) => ! in_array($this->report, $of, true);

        return [
            'report' => ['model' => 'report', 'label' => __('operations.reports_label'), 'options' => $reports, 'single' => true, 'words' => [
                'compare' => ['مقارنة', 'قارن', 'compare'], 'schedule' => ['جدول العمل', 'المواعيد', 'schedule'], 'indicators' => ['المؤشرات', 'indicators'],
                'productivity' => ['الإنتاجية', 'productivity'], 'age_gender' => ['العمر والجنس', 'age'],
            ]],
            'scope' => ['model' => 'scope', 'label' => __('operations.scope'), 'options' => ['active' => __('operations.scope_active')], 'single' => true, 'words' => ['active' => ['الفعالة', 'فعالة', 'النشطة', 'active']]],
            'program' => ['model' => 'program', 'label' => __('operations.program'), 'chosen' => $this->program, 'hidden' => $uses('age_gender', 'schedule', 'why'),
                'options' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$name($p)])->all()],
            'distribution' => ['model' => 'distribution', 'label' => __('operations.distribution'), 'chosen' => $this->distribution, 'hidden' => $uses('distribution_age_gender', 'received_families'),
                'options' => $this->service()->distributions($user, $this->centerId)->mapWithKeys(fn ($d) => [$d->id => $d->name])->all()],
            'partner' => ['model' => 'partner', 'label' => __('operations.partner'), 'chosen' => $this->partner, 'hidden' => $uses('distribution_age_gender', 'compare', 'received_families'),
                'options' => DB::table('partners')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $name($p)])->all()],
            'city' => ['model' => 'city', 'label' => __('distributions.fields.city_id'), 'chosen' => $this->city, 'hidden' => $uses('age_gender', 'schedule', 'indicators', 'received_families', 'why'), 'options' => Cities::options()],
            'year' => ['model' => 'year', 'label' => __('operations.year'), 'chosen' => $this->year, 'hidden' => $uses('schedule', 'indicators'),
                'options' => array_combine($years = array_map('strval', range((int) now()->year + 1, 2012)), $years)],
        ];
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->reset('program', 'distribution', 'partner', 'city', 'moment', 'first', 'second');
        }
        str_starts_with($property, 'keep') || $this->names = ''; // names belong to the number they were opened from
        $this->normalize();
    }

    /** Opens or closes the names behind a number. */
    public function showNames(string $of): void
    {
        $this->names = $this->names === $of ? '' : $of;
    }

    /** Keeps a finished month, or a corrected version of it. */
    public function keepTheMonth(ReportMonths $months): void
    {
        $this->resetValidation();
        $version = $months->keep(auth()->user(), $this->centerId, $this->keepMonth, $this->keepReason);
        $this->kept = __('months.done', ['month' => ReportMoment::monthName($this->keepMonth), 'n' => $version]);
        $this->reset('keepMonth', 'keepReason');
    }

    public function recalculate(): void
    {
        ReportCache::forget($this->cacheKey());
    }

    /** @return array<mixed> */
    private function cacheKey(): array
    {
        return ['operations', $this->centerId, auth()->id(), $this->report, $this->scope, $this->program, $this->distribution, $this->partner, $this->city, $this->year, $this->from, $this->to, $this->moment, $this->day, $this->first, $this->second];
    }

    /** @return array<string, mixed> what an age and gender report covers */
    private function ages(): array
    {
        return $this->report === 'distribution_age_gender' ? ['distribution' => $this->distribution, 'partner' => $this->partner]
            : ['scope' => $this->scope, 'program' => $this->program, 'city' => $this->city, 'moment' => ReportMoment::parse($this->centerId, $this->moment === 'day' ? $this->day : $this->moment)];
    }

    /** @return Collection<int, object>|null the names behind the number that is open */
    private function openNames(mixed $data): mixed
    {
        return match (true) {
            $this->names === '' || $data === null => null,
            $this->report === 'why' => isset($data['reasons'][$this->names]) ? app(MonthChanges::class)->names($data['reasons'][$this->names]['rows']) : null,
            in_array($this->report, ['age_gender', 'distribution_age_gender'], true) => ReportCache::remember([...$this->cacheKey(), 'names', $this->names], fn () => $this->service()->members(auth()->user(), $this->centerId, $this->ages(), $this->names))['data'],
            default => null,
        };
    }

    private function calculate(): mixed
    {
        $user = auth()->user();
        $s = $this->service();
        $c = $this->centerId;

        return match ($this->report) {
            'age_gender' => $s->ageGender($user, $c, $this->ages()),
            'distribution_age_gender' => $this->distribution === [] ? null : $s->ageGender($user, $c, $this->ages()),
            'compare' => $this->distribution === [] ? null : $s->compare($user, $c, (int) $this->distribution[0], $this->partner),
            'schedule' => $s->schedule($user, $c, $this->year, $this->program, $this->city),
            'indicators' => $s->indicators($user, $c, $this->year, $this->city),
            'productivity' => $s->productivity($user, $c, $this->from, $this->to),
            'received_families' => $s->receivedFamilies($user, $c, $this->from, $this->to, $this->partner, $this->distribution, $this->city),
            'why' => app(MonthChanges::class)->between($user, $c, ReportMoment::parse($c, $this->first), ReportMoment::parse($c, $this->second), ['scope' => $this->scope, 'program' => $this->program, 'city' => $this->city]),
            'months' => app(ReportMonths::class)->list($user, $c),
        };
    }

    public function render(): mixed
    {
        $this->normalize();
        $user = auth()->user();
        $s = $this->service();
        $c = $this->centerId;
        // access is checked before a kept result is handed out
        $s->distributions($user, $c);
        abort_if($this->report === 'productivity' && ! $s->canProductivity($user, $c), 403);
        ['data' => $data, 'at' => $at] = ReportCache::remember($this->cacheKey(), fn () => $this->calculate());

        return view('livewire.reports.operations.index', [
            'data' => $data, 'at' => $at, 'fields' => $this->askFields(), 'centers' => app(AccountAccess::class)->centers($user, 'reports.view'),
            'distributions' => $s->distributions($user, $c), 'people' => $this->openNames($data),
            'choices' => in_array($this->report, ['age_gender', 'why', 'months'], true) ? app(ReportMonths::class)->choices($c) : [], 'canKeep' => $this->report === 'months' && app(ReportMonths::class)->canKeep($user, $c),
            'readAs' => in_array($this->report, ['age_gender', 'distribution_age_gender'], true) ? $s->moment($c, $this->ages()) : null,
            'moments' => $this->report === 'why' ? [ReportMoment::parse($c, $this->first), ReportMoment::parse($c, $this->second)] : [],
            'canExport' => $s->canExport($user, $c), 'canProductivity' => $s->canProductivity($user, $c),
        ])->layout('components.layouts.hc', ['title' => __('operations.title')]);
    }
}
