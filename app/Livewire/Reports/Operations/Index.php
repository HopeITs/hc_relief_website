<?php

namespace App\Livewire\Reports\Operations;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Reports\Operations\OperationsReports;
use App\Services\Reports\ReportCache;
use App\Support\Cities;
use App\Support\Filters\Multi;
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
            'program' => ['model' => 'program', 'label' => __('operations.program'), 'chosen' => $this->program, 'hidden' => $uses('age_gender', 'schedule'),
                'options' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$name($p)])->all()],
            'distribution' => ['model' => 'distribution', 'label' => __('operations.distribution'), 'chosen' => $this->distribution, 'hidden' => $uses('distribution_age_gender', 'received_families'),
                'options' => $this->service()->distributions($user, $this->centerId)->mapWithKeys(fn ($d) => [$d->id => $d->name])->all()],
            'partner' => ['model' => 'partner', 'label' => __('operations.partner'), 'chosen' => $this->partner, 'hidden' => $uses('distribution_age_gender', 'compare', 'received_families'),
                'options' => DB::table('partners')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $name($p)])->all()],
            'city' => ['model' => 'city', 'label' => __('distributions.fields.city_id'), 'chosen' => $this->city, 'hidden' => $uses('age_gender', 'schedule', 'indicators', 'received_families'), 'options' => Cities::options()],
            'year' => ['model' => 'year', 'label' => __('operations.year'), 'chosen' => $this->year, 'hidden' => $uses('schedule', 'indicators'),
                'options' => array_combine($years = array_map('strval', range((int) now()->year + 1, 2012)), $years)],
        ];
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->reset('program', 'distribution', 'partner', 'city');
        }
        $this->normalize();
    }

    public function recalculate(): void
    {
        ReportCache::forget($this->cacheKey());
    }

    /** @return array<mixed> */
    private function cacheKey(): array
    {
        return ['operations', $this->centerId, auth()->id(), $this->report, $this->scope, $this->program, $this->distribution, $this->partner, $this->city, $this->year, $this->from, $this->to];
    }

    private function calculate(): mixed
    {
        $user = auth()->user();
        $s = $this->service();
        $c = $this->centerId;

        return match ($this->report) {
            'age_gender' => $s->ageGender($user, $c, ['scope' => $this->scope, 'program' => $this->program, 'city' => $this->city]),
            'distribution_age_gender' => $this->distribution === [] ? null : $s->ageGender($user, $c, ['distribution' => $this->distribution, 'partner' => $this->partner]),
            'compare' => $this->distribution === [] ? null : $s->compare($user, $c, (int) $this->distribution[0], $this->partner),
            'schedule' => $s->schedule($user, $c, $this->year, $this->program, $this->city),
            'indicators' => $s->indicators($user, $c, $this->year, $this->city),
            'productivity' => $s->productivity($user, $c, $this->from, $this->to),
            'received_families' => $s->receivedFamilies($user, $c, $this->from, $this->to, $this->partner, $this->distribution, $this->city),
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
            'distributions' => $s->distributions($user, $c),

            'canExport' => $s->canExport($user, $c), 'canProductivity' => $s->canProductivity($user, $c),
        ])->layout('components.layouts.hc', ['title' => __('operations.title')]);
    }
}
