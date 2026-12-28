<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\Budgets\Budgets;
use App\Services\Budgets\PartnerBalances;
use App\Services\Complaints\ComplaintReport;
use App\Services\Desk\DeskWidgets;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Reports\Operations\OperationsReports;
use App\Services\Reports\Statistics\StatisticsReports;
use App\Support\TableTools\TableQuery;
use App\Support\TableTools\TableRegistry;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * The figures of every report, kept in a file so a later version can be compared with this one on the same data (redesign plan, R03).
 * Reads only. The file is private (storage/app/private is not in git): its labels are partners, cities and statuses. Families and
 * staff are never written, only how many there are and a fingerprint of their numbers.
 */
class ReportsReference extends Command
{
    private const SECTIONS = ['desk', 'lists', 'operations', 'statistics', 'finance', 'complaints'];

    protected $signature = 'reports:reference {action : record or compare} {file : a name inside storage/app/private/reference}
        {--only=* : one or more of desk, lists, operations, statistics, finance, complaints}
        {--date= : the day the reports are read as of (default: today, or the day of the file when comparing)}
        {--account= : user name of the administrator whose rights are used (default: the first one)}';

    protected $description = 'Record the figures of every report in a private file, or compare the current figures with a recorded file (reads only)';

    private Account $actor;

    private int $center;

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Runs only on a local copy.');

            return self::FAILURE;
        }
        $name = (string) $this->argument('file');
        $only = $this->option('only') ?: self::SECTIONS;
        if (preg_match('/\A[a-zA-Z0-9_-]+\z/', $name) !== 1 || array_diff($only, self::SECTIONS) !== [] || ! in_array($this->argument('action'), ['record', 'compare'], true)) {
            $this->error('Use: record|compare <name> [--only='.implode('|', self::SECTIONS).']');

            return self::FAILURE;
        }
        $path = storage_path("app/private/reference/{$name}.json");
        $compare = $this->argument('action') === 'compare';
        if ($compare && ! is_file($path)) {
            $this->error("There is no recorded file named {$name}.");

            return self::FAILURE;
        }
        $kept = $compare ? json_decode((string) File::get($path), true, flags: JSON_THROW_ON_ERROR) : null;
        $grant = DB::table('account_center_roles as r')->join('accounts as a', 'a.id', '=', 'r.account_id')->where('r.role', 'administrator')->whereNull('r.revoked_at')->where('a.is_active', true)
            ->when($this->option('account'), fn ($q, $u) => $q->where('a.username', $u))->orderBy('a.id')->first(['a.id', 'r.center_id']);
        if ($grant === null) {
            $this->error('No active administrator was found.');

            return self::FAILURE;
        }
        $this->actor = Account::findOrFail($grant->id);
        $this->center = (int) $grant->center_id;
        // The lists read the signed-in account; nothing is signed in for real.
        auth()->setUser($this->actor);

        $day = Carbon::parse($this->option('date') ?: ($kept['date'] ?? now()->toDateString()))->setTime(12, 0);
        $figures = $this->asOf($day, fn () => $this->read($only));
        if ($compare) {
            return $this->report($kept['figures'], $figures, $only);
        }
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode(['date' => $day->toDateString(), 'figures' => $figures], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->info('Recorded '.array_sum(array_map('count', $figures)).' figures of '.count($figures).' reports as of '.$day->toDateString().'.');

        return self::SUCCESS;
    }

    /** Ages and "this month" depend on the day, in PHP and in the database alike: both are held at the same moment. */
    private function asOf(Carbon $day, callable $read): array
    {
        $locale = app()->getLocale();
        Carbon::setTestNow($day);
        app()->setLocale('ar');
        DB::statement('SET SESSION timestamp = '.$day->getTimestamp());
        try {
            return $read();
        } finally {
            DB::statement('SET SESSION timestamp = DEFAULT');
            app()->setLocale($locale);
            Carbon::setTestNow();
        }
    }

    /** @param  list<string>  $only @return array<string, array<string, scalar|null>> */
    private function read(array $only): array
    {
        $out = [];
        foreach ($only as $section) {
            foreach ($this->{$section}() as $name => $result) {
                $out["{$section}/{$name}"] = $this->flat($result);
            }
        }

        return $out;
    }

    /** @return array<string, scalar|null> */
    private function flat(mixed $value, string $at = ''): array
    {
        $value = $value instanceof Collection ? $value->all() : (is_object($value) ? (array) $value : $value);
        if (! is_array($value)) {
            return [$at === '' ? 'value' : $at => $value];
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out += $this->flat($item, $at === '' ? (string) $key : "{$at}.{$key}");
        }

        return $out;
    }

    /** How many rows, and a fingerprint of which ones: never the rows themselves. */
    private function rows(Collection $rows, string $key): array
    {
        return ['count' => $rows->count(), 'which' => sha1($rows->pluck($key)->sort()->implode(','))];
    }

    private function year(): int
    {
        return (int) now()->year;
    }

    private function desk(): Generator
    {
        $desk = app(DeskWidgets::class);
        foreach ($desk->available($this->actor, $this->center) as $key => $meta) {
            if ($meta['kind'] === 'stat') {
                yield $key => $desk->stat($key, $this->actor, $this->center)['value'];
            }
        }
        yield 'tasks' => $desk->buckets($this->actor, $this->center);
    }

    /** The total of each list, alone and with every single choice of every filter. */
    private function lists(): Generator
    {
        $query = app(TableQuery::class);
        foreach (TableRegistry::LISTS as $class) {
            $list = app($class);
            $count = fn (array $filters = []) => $query->prepare($this->actor, $list, ['filters' => $filters])->count();
            yield $list->key() => $count();
            $centers = $query->centers($this->actor, $list);
            foreach ($list->filters() as $filter) {
                $choices = $filter->range ? ['last-year' => ['from' => ($this->year() - 1).'-01-01', 'to' => ($this->year() - 1).'-12-31']]
                    : array_combine(array_keys(($filter->options)($centers)), array_map('strval', array_keys(($filter->options)($centers))));
                yield "{$list->key()}.{$filter->key}" => array_map(fn ($value) => $count([$filter->key => $value]), $choices);
            }
        }
    }

    private function operations(): Generator
    {
        $r = app(OperationsReports::class);
        [$a, $c, $y] = [$this->actor, $this->center, $this->year()];
        yield 'age_gender' => $r->ageGender($a, $c);
        yield 'age_gender.active' => $r->ageGender($a, $c, ['scope' => 'active']);
        foreach (DB::table('programs')->orderBy('id')->pluck('id') as $id) {
            yield "age_gender.program-{$id}" => $r->ageGender($a, $c, ['program' => $id]);
        }
        foreach (DB::table('cities')->orderBy('id')->pluck('id') as $id) {
            yield "age_gender.city-{$id}" => $r->ageGender($a, $c, ['city' => $id]);
            yield "indicators.city-{$id}" => $r->indicators($a, $c, null, $id);
        }
        foreach ($r->distributions($a, $c)->take(5)->pluck('id') as $id) {
            yield "distribution_age_gender.{$id}" => $r->ageGender($a, $c, ['distribution' => $id]);
            $compare = $r->compare($a, $c, (int) $id);
            yield "compare.{$id}" => ['new' => $this->rows($compare['new'], 'code'), 'dropped' => $this->rows($compare['dropped'], 'code'), 'kept' => $compare['kept']];
        }
        yield 'indicators' => $r->indicators($a, $c);
        foreach (range($y - 2, $y) as $year) {
            yield "indicators.{$year}" => $r->indicators($a, $c, $year);
            yield "schedule.{$year}" => $r->schedule($a, $c, $year);
            $received = $r->receivedFamilies($a, $c, "{$year}-01-01", "{$year}-12-31");
            yield "received_families.{$year}" => $this->rows($received, 'code') + ['times' => (int) $received->sum('times')];
            yield "productivity.{$year}" => $r->productivity($a, $c, "{$year}-01-01", "{$year}-12-31")->keyBy('account_id')->map(fn ($row) => array_diff_key((array) $row, ['name' => 1, 'account_id' => 1]))->sortKeys();
        }
    }

    private function statistics(): Generator
    {
        $r = app(StatisticsReports::class);
        $filters = ['all' => [], 'active' => ['state' => 'active'], 'inactive' => ['state' => 'inactive'], 'male' => ['sex' => 'male'], 'christian' => ['religion' => 'christian']];
        foreach (DB::table('programs')->orderBy('id')->pluck('id') as $id) {
            $filters["program-{$id}"] = ['program' => $id];
        }
        foreach (array_keys(StatisticsReports::GROUPS) as $group) {
            foreach ($filters as $name => $filter) {
                yield "{$group}.{$name}" => $r->group($this->actor, $this->center, $group, $filter);
            }
        }
    }

    private function finance(): Generator
    {
        $r = app(FinanceReport::class);
        [$a, $c] = [$this->actor, $this->center];
        foreach (FinanceReport::GROUPS as $by) {
            yield "by-{$by}" => $r->report($a, $c, $by);
        }
        yield 'by-program-partner' => $r->report($a, $c, 'program', [], 'partner');
        $balances = app(PartnerBalances::class);
        foreach ($r->years($a, $c) as $year) {
            yield "year-{$year}" => $r->report($a, $c, 'partner', ['year' => $year]);
            yield "mismatches-{$year}" => $r->reconcile($a, $c, (int) $year);
        }
        foreach ($balances->years($a, $c) as $year) {
            yield "balances-{$year}" => $balances->overview($a, $c, $year)->keyBy('id');
        }
        yield 'budgets' => app(Budgets::class)->list($a, $c)->keyBy('id')->map(fn ($b) => collect((array) $b)->only(['amount', 'currency', 'planned', 'draft', 'delivered', 'admin', 'remaining', 'unallocated', 'issues']));
    }

    private function complaints(): Generator
    {
        $r = app(ComplaintReport::class);
        foreach ([null, ...$r->years($this->actor, $this->center)] as $year) {
            $report = $r->report($this->actor, $this->center, $year);
            $report['by_assignee'] = $report['by_assignee']->keyBy(fn ($row) => $row->id ?? 0)->map(fn ($row) => array_diff_key((array) $row, ['name' => 1, 'id' => 1]))->sortKeys();
            yield $year ?? 'all' => $report;
        }
    }

    private function report(array $before, array $now, array $only): int
    {
        $before = array_filter($before, fn ($name) => in_array(explode('/', $name)[0], $only, true), ARRAY_FILTER_USE_KEY);
        $lines = [];
        foreach (array_keys($before + $now) as $name) {
            foreach (array_keys(($before[$name] ?? []) + ($now[$name] ?? [])) as $key) {
                $old = $before[$name][$key] ?? null;
                $new = $now[$name][$key] ?? null;
                // Compared as they are stored, so 1.0 and 1 are the same figure.
                if (json_encode($old) !== json_encode($new) && ! (is_numeric($old) && is_numeric($new) && (string) (float) $old === (string) (float) $new)) {
                    $lines[] = [$name, $key, json_encode($old, JSON_UNESCAPED_UNICODE), json_encode($new, JSON_UNESCAPED_UNICODE)];
                }
            }
        }
        if ($lines === []) {
            $this->info('The same: '.array_sum(array_map('count', $now)).' figures of '.count($now).' reports.');

            return self::SUCCESS;
        }
        $this->table(['Report', 'Figure', 'Recorded', 'Now'], array_slice($lines, 0, 40));
        $this->error(count($lines).' figures differ.');

        return self::FAILURE;
    }
}
