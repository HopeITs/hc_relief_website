<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Reports\Operations\OperationsReports;
use App\Services\Reports\Statistics\StatisticsReports;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use Throwable;

/**
 * T29: runs the desktop's own report routines on an isolated copy of the legacy database and compares their numbers with the web
 * services over the full import of the same dump. The routines create tables, so the copy must be named f2f_oracle_*.
 * Nothing in the target is kept (the temporary report account is rolled back). The detail goes to private storage.
 */
class ReportOracle extends Command
{
    protected $signature = 'f2f:report-oracle {--source-db=}';

    protected $description = 'T29: compare the desktop report routines with the web reports';

    private PDO $legacy;

    public function handle(FinanceReport $finance, OperationsReports $operations, StatisticsReports $statistics, AccessRoles $roles): int
    {
        $source = (string) $this->option('source-db');
        if (! app()->environment(['local', 'testing']) || ! preg_match('/^f2f_oracle_[a-zA-Z0-9_]+$/D', $source)
            || ! preg_match('/^f2f_m3_trial_[a-zA-Z0-9_]+$/D', (string) DB::connection()->getDatabaseName())) {
            $this->error('Runs only locally: --source-db=f2f_oracle_<name> (a throwaway legacy copy) and DB_DATABASE=f2f_m3_trial_<name> (full import).');

            return self::FAILURE;
        }
        config(['database.connections.f2f_oracle' => ['database' => $source] + config('transfer.source')]);
        $this->legacy = DB::connection('f2f_oracle')->getPdo();
        ini_set('memory_limit', '2G');
        app()->setLocale('ar'); // rows are matched by the Arabic names of the desktop lists
        set_time_limit(0);

        DB::beginTransaction();
        try {
            $center = (int) DB::table('centers')->where('code', 'ALP')->value('id');
            $actor = new Account;
            $actor->forceFill(['username' => 'oracle-'.bin2hex(random_bytes(4)), 'name' => 'oracle', 'is_active' => true, 'password' => bin2hex(random_bytes(16))])->save();
            $roles->assign($actor, $center, 'administrator');

            $report = [];
            foreach ([
                'finance' => fn () => $this->finance($finance, $actor, $center),
                'age_gender' => fn () => $this->ageGender($operations, $actor, $center),
                'compare' => fn () => $this->compare($operations, $actor, $center),
                'schedule' => fn () => $this->schedule($operations, $actor, $center),
                'statistics' => fn () => $this->statistics($statistics, $actor, $center),
            ] as $name => $check) {
                $report[$name] = $check();
                $this->line(sprintf('%-12s checked %d, different %d', $name, $report[$name]['checked'], count($report[$name]['differences'])));
            }
        } finally {
            DB::rollBack();
        }
        $path = 'transfer/oracle-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $this->info('Private report: '.Storage::disk('local')->path($path));

        return self::SUCCESS;
    }

    /** Every result set of a legacy query. @return list<list<array<string, mixed>>> */
    private function sets(string $sql): array
    {
        $statement = $this->legacy->query($sql);
        $sets = [];
        do {
            if ($statement->columnCount() > 0) {
                $sets[] = $statement->fetchAll(PDO::FETCH_ASSOC);
            }
        } while ($statement->nextRowset());
        $statement->closeCursor();

        return $sets;
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql): array
    {
        return $this->sets($sql)[0] ?? [];
    }

    /**
     * Received families and delivered cash per partner and year, from Financial_Report's count table (families per scale step,
     * then the step amounts). Its other table is not used: its per-partner money columns show the total of all partners.
     */
    private function finance(FinanceReport $finance, Account $actor, int $center): array
    {
        $legacy = $failed = $names = [];
        foreach ($this->rows('SELECT id, name FROM partner') as $p) {
            $names[trim($p['name'])] = (int) $p['id'];
        }
        foreach ($this->rows('SELECT id, YEAR(date) y FROM distribution ORDER BY id') as $d) {
            try {
                $sets = $this->sets('CALL Financial_Report('.(int) $d['id'].', 0)');
            } catch (Throwable $e) {
                $failed[] = (int) $d['id'];

                continue;
            }
            $table = collect($sets)->first(fn ($set) => isset($set[0]) && array_key_exists('TOTAL', $set[0])) ?? [];
            $amounts = collect($table)->firstWhere('PARTNER', 'المبالغ حسب الشرائح') ?? [];
            foreach ($table as $row) {
                $partner = $names[trim((string) $row['PARTNER'])] ?? null;
                if ($partner === null) {
                    continue; // the summary rows
                }
                $key = $d['y'].':'.$partner;
                $legacy[$key] ??= ['families' => 0, 'cash' => 0];
                $legacy[$key]['families'] += (int) $row['TOTAL'];
                foreach (array_diff_key($row, ['Group Name' => 1, 'PARTNER' => 1, 'TOTAL' => 1]) as $step => $count) {
                    $legacy[$key]['cash'] += (int) $count * (int) round((float) ($amounts[$step] ?? 0) * 100);
                }
            }
        }
        $partners = DB::table('partners')->pluck('legacy_id', 'id');
        $web = [];
        foreach ($finance->years($actor, $center) as $year) {
            foreach ($finance->report($actor, $center, 'partner', ['year' => $year])['rows'] as $row) {
                $web[$year.':'.$partners[$row->key]] = ['families' => $row->received_families, 'cash' => (int) round((float) $row->cash_delivered * 100)];
            }
        }

        // Known gaps, taken out of the web figures: the routine counts family ids, so it skips received rows without a family
        // (kept by T28 decision ق2), and a row whose member count matches no scale step is in none of its columns.
        $noFamily = array_column($this->rows('SELECT id FROM signature_list WHERE family_id IS NULL AND RecievedMoney = 1'), 'id');
        $explained = ['rows_without_family' => 0, 'rows_without_scale_step' => 0];
        $items = DB::table('payout_list_items as i')->join('distribution_partners as dp', 'dp.id', '=', 'i.distribution_partner_id')
            ->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->where('dp.list_approved', true)->where('i.is_received', true)->whereNull('i.deleted_at')->where('d.kind', 'cash')
            ->where(fn ($q) => $q->whereIn('i.legacy_id', $noFamily)->orWhereNull('i.amount'))
            ->get(['pp.partner_id', 'i.legacy_id', 'i.amount', DB::raw('YEAR(COALESCE(d.distributed_on, d.created_at)) as y')]);
        $skipped = array_flip($noFamily);
        foreach ($items as $item) {
            $key = $item->y.':'.$partners[$item->partner_id];
            $explained[isset($skipped[$item->legacy_id]) ? 'rows_without_family' : 'rows_without_scale_step']++;
            $web[$key]['families']--;
            $web[$key]['cash'] -= (int) round((float) $item->amount * 100);
        }

        return $this->diff($legacy, $web, ['families' => 0, 'cash' => 0]) + ['explained' => $explained, 'routine_failed_for_distributions' => $failed];
    }

    /** Active members by age range and sex: Member_AgeGender returns one row per family, summed here. */
    private function ageGender(OperationsReports $operations, Account $actor, int $center): array
    {
        $ranges = $this->rows("SELECT name FROM agerange WHERE name <> 'N/A' ORDER BY id");
        $legacy = [];
        foreach ($this->rows("CALL Member_AgeGender('N/A', 0, 0, -1, 0, -1, 0, 0)") as $family) {
            foreach ($ranges as ['name' => $name]) {
                $legacy[$name]['male'] = ($legacy[$name]['male'] ?? 0) + (int) $family['عدد الذكور المستفيدين '.$name];
                $legacy[$name]['female'] = ($legacy[$name]['female'] ?? 0) + (int) $family['عدد الاناث المستفيدات '.$name];
            }
        }
        // Known gap: the web counts a person once; the routine counts them once per family they are active in.
        $twice = $this->rows("SELECT r.name, p.sex_id, COUNT(*) - 1 extra FROM person_state ps JOIN personstate t ON t.id = ps.personstate_id
            JOIN person_family pf ON pf.person_id = ps.person_id AND pf.family_id = ps.family_id JOIN person p ON p.id = ps.person_id
            JOIN agerange r ON r.name <> 'N/A' AND GREATEST(YEAR(CURDATE()) - YEAR(p.DOB), 1) BETWEEN r.min_age AND r.max_age
            WHERE ps.current_state = '1' AND t.type = 'Active' GROUP BY p.id, r.name, p.sex_id HAVING COUNT(*) > 1");
        $explained = ['person_counted_in_two_families' => 0];
        foreach ($twice as $person) {
            $legacy[$person['name']][(int) $person['sex_id'] === 1 ? 'male' : 'female'] -= (int) $person['extra'];
            $explained['person_counted_in_two_families'] += (int) $person['extra'];
        }
        $web = [];
        foreach ($operations->ageGender($actor, $center)['rows'] as $row) {
            $web[$row['label']] = ['male' => $row['male'], 'female' => $row['female']];
        }

        return $this->diff($legacy, $web, ['male' => 0, 'female' => 0]) + ['explained' => $explained];
    }

    /** New and stopped family codes of every distribution against the previous one. */
    private function compare(OperationsReports $operations, Account $actor, int $center): array
    {
        $codes = array_column($this->rows('SELECT id, code FROM family'), 'code', 'id');
        $legacy = $web = $failed = [];
        foreach (DB::table('distributions')->where('center_id', $center)->whereNull('deleted_at')->orderBy('id')->get(['id', 'legacy_id']) as $d) {
            try {
                $this->sets('CALL Compare_Distributions('.(int) $d->legacy_id.', 0, 0)');
            } catch (Throwable $e) {
                $failed[] = (int) $d->legacy_id; // the routine breaks when two distributions share the previous date

                continue;
            }
            $now = array_column($this->rows('SELECT DISTINCT family_id f FROM f3 WHERE family_id IS NOT NULL'), 'f');
            $before = array_column($this->rows('SELECT DISTINCT family_id_1 f FROM f3 WHERE family_id_1 IS NOT NULL'), 'f');
            $names = function (array $ids) use ($codes): array {
                $list = array_values(array_filter(array_map(fn ($id) => $codes[$id] ?? null, $ids), fn ($c) => $c !== null));
                sort($list);

                return $list;
            };
            $result = $operations->compare($actor, $center, (int) $d->id);
            $sorted = fn ($list) => $list->pluck('code')->sort()->values()->all();
            $legacy[$d->legacy_id] = ['new' => $names(array_diff($now, $before)), 'dropped' => $result['previous'] === null ? [] : $names(array_diff($before, $now))];
            $web[$d->legacy_id] = ['new' => $sorted($result['new']), 'dropped' => $sorted($result['dropped'])];
        }

        return $this->diff($legacy, $web, ['new' => [], 'dropped' => []]) + ['routine_failed_for_distributions' => $failed];
    }

    /** First appointment per partner and distribution of each year. */
    private function schedule(OperationsReports $operations, Account $actor, int $center): array
    {
        $legacy = $web = [];
        $first = function (array &$into, string $key, ?string $value): void {
            if ($value !== null && (! isset($into[$key]) || $value < $into[$key]['at'])) {
                $into[$key] = ['at' => $value];
            }
        };
        foreach (array_column($this->rows('SELECT DISTINCT YEAR(date) y FROM distribution WHERE date IS NOT NULL ORDER BY y'), 'y') as $year) {
            foreach ($this->rows('CALL work_schedule('.(int) $year.', 0)') as $row) {
                $partner = $row['Partner'];
                foreach (array_diff_key($row, ['Partner' => 1, 'Donor' => 1]) as $distribution => $value) {
                    $first($legacy, $year.' | '.trim($partner).' | '.trim($distribution), preg_match('/^\d{4}-\d\d-\d\d/', (string) $value) ? substr($value, 0, 10) : null);
                }
            }
            $result = $operations->schedule($actor, $center, (int) $year);
            foreach ($result['rows'] as $row) {
                foreach ($row['cells'] as $id => $value) {
                    $first($web, $year.' | '.trim($row['partner']).' | '.trim($result['distributions'][$id]), $value === null ? null : substr($value, 0, 10));
                }
            }
        }

        return $this->diff($legacy, $web, ['at' => null]);
    }

    /**
     * The statistics use corrected definitions, so the desktop screen is not their reference. Each is recomputed here from the
     * legacy tables by an independent query with the same definition. Not recomputed: summary, aid_members, aid_age, position,
     * disease_kind, project_sources (their rules are covered by StatisticsTest).
     */
    private function statistics(StatisticsReports $statistics, Account $actor, int $center): array
    {
        $web = [];
        foreach (array_keys(StatisticsReports::GROUPS) as $group) {
            foreach ($statistics->group($actor, $center, $group) as $key => $table) {
                foreach ($table['rows'] as $row) {
                    $web[$key.' | '.trim($row[0])] = array_slice($row, 1);
                }
            }
        }
        $legacy = [];
        $yes = __('statistics.yes');
        $no = __('statistics.no');
        $unspecified = __('statistics.unspecified');
        $put = function (string $key, string $sql) use (&$legacy, $unspecified): void {
            foreach ($this->rows($sql) as $row) {
                $label = trim((string) ($row['label'] ?? $unspecified));
                $values = array_map('intval', array_values(array_diff_key($row, ['label' => 1])));
                $at = $key.' | '.$label;
                $legacy[$at] = isset($legacy[$at]) ? array_map(fn ($a, $b) => $a + $b, $legacy[$at], $values) : $values;
            }
        };
        $yesNo = fn (string $inner) => "SELECT CASE WHEN val <> 0 THEN '$yes' ELSE '$no' END label, COUNT(*) n FROM ($inner) t GROUP BY label";
        $latest = fn (string $select, string $partition, string $from, string $where) => "SELECT * FROM (SELECT $select, ROW_NUMBER() OVER (PARTITION BY $partition
            ORDER BY COALESCE(NULLIF(v.Visit_date, '0000-00-00'), NULLIF(v.Scedualed_Visit_date, '0000-00-00')) DESC, v.id DESC) rn FROM $from WHERE $where) x WHERE rn = 1";
        $household = 'family_visitdetails d JOIN family_visit v ON v.id = d.family_visit_id JOIN family f ON f.id = v.family_id';

        $put('living_with', $yesNo('SELECT LivingWithFamily val FROM family'));
        $put('members_per_family', 'SELECT size label, COUNT(*) n FROM (SELECT pf.family_id, COUNT(DISTINCT pf.person_id) size FROM person_family pf JOIN family f ON f.id = pf.family_id GROUP BY pf.family_id) t GROUP BY size');
        $put('denominations', 'SELECT p.name label, COUNT(*) n FROM family f LEFT JOIN parish p ON p.id = f.parish_id AND p.id <> 0 GROUP BY p.name');
        foreach (['generator' => 'expenses_7_home', 'solar' => 'expenses_17_home', 'battery' => 'expenses_16_home', 'electricity' => 'isElectricity'] as $key => $column) {
            $put($key, $yesNo($latest("d.$column val", 'v.family_id', $household, "d.$column IS NOT NULL AND d.$column <> -1")));
        }
        // an unfilled yes/no is NULL, -1 or a blank in the old column
        $unfilled = fn (string $c) => "($c IS NULL OR TRIM($c) IN ('', '-1'))";
        $aid = fn (string $suffix) => $latest(
            "CASE WHEN d.aid_$suffix > 0 THEN 1 WHEN {$unfilled("d.aid_$suffix")} AND d.aidsource_$suffix > 0 THEN 1 ELSE 0 END val, d.aidsource_$suffix source",
            'v.family_id', $household, "NOT {$unfilled("d.aid_$suffix")} OR d.aidsource_$suffix > 0");
        $sources = fn (string $suffix) => "SELECT s.name label, COUNT(*) n FROM ({$aid($suffix)}) t LEFT JOIN aidsource s ON s.id = t.source AND s.id <> 0 WHERE t.val = 1 GROUP BY s.name";
        $put('generator_aid', $yesNo($aid('4')));
        $put('generator_aid_sources', $sources('4'));
        $put('solar_aid_sources', $sources('16'));
        $put('aid_sources', $sources('11'));
        $names = array_column($this->rows('SELECT id, name FROM aid'), 'name', 'id');
        foreach (['4' => 4, '16' => null, '11' => 11, '12' => 12, '20' => 20, '19' => 19, '14' => 14, '17_home' => 17, '16_home' => 16] as $suffix => $id) {
            $label = $id === null ? 'بدل طاقة شمسية' : $names[$id];
            $put('aid_types', "SELECT '$label' label, COUNT(*) n FROM ({$aid((string) $suffix)}) t WHERE t.val = 1");
        }
        // rent support has a source but no yes/no question
        $put('aid_types', "SELECT '{$names[5]}' label, COUNT(*) n FROM ({$latest('d.aidsource_5_3_home val', 'v.family_id', $household, 'd.aidsource_5_3_home > 0')}) t");
        $put('aid_types', "SELECT '".__('statistics.relatives')."' label, COUNT(*) n FROM ({$latest('d.income_12 val', 'v.family_id', $household, 'd.income_12 IS NOT NULL AND d.income_12 <> -1')}) t WHERE t.val <> 0");

        // one row per current member, with the current status
        $members = "SELECT p.id, p.sex_id, YEAR(CURDATE()) - YEAR(NULLIF(p.DOB, '0000-00-00')) age,
            MAX(CASE WHEN t.type IS NULL OR t.type = 'Active' THEN 1 ELSE 0 END) active, MAX(s.personstate_id) status, MAX(s.personstate_year) y, MAX(s.stateaddress_id) country
            FROM person_family pf JOIN family f ON f.id = pf.family_id JOIN person p ON p.id = pf.person_id
            LEFT JOIN person_state s ON s.person_id = pf.person_id AND s.family_id = pf.family_id AND s.current_state = '1'
            LEFT JOIN personstate t ON t.id = s.personstate_id GROUP BY p.id, p.sex_id, p.DOB";
        $this->legacy->exec("CREATE TEMPORARY TABLE o_members (PRIMARY KEY (id)) $members");
        $put('gender', "SELECT CASE sex_id WHEN 1 THEN '".__('statistics.male')."' WHEN 2 THEN '".__('statistics.female')."' ELSE '$unspecified' END label, COUNT(*) n FROM o_members m GROUP BY label");
        $put('status', 'SELECT s.name label, COUNT(*) n FROM o_members m LEFT JOIN personstate s ON s.id = m.status GROUP BY s.name');
        $put('beneficiary', "SELECT CASE active WHEN 1 THEN '".__('statistics.beneficiary_yes')."' ELSE '".__('statistics.beneficiary_no')."' END label, COUNT(*) n FROM o_members m GROUP BY label");
        $put('age_gender', "SELECT r.name label, SUM(m.sex_id = 1) male, SUM(m.sex_id = 2) female FROM agerange r LEFT JOIN o_members m ON m.age BETWEEN r.min_age AND IFNULL(r.max_age, 200) WHERE r.name <> 'N/A' GROUP BY r.id, r.name");

        $answer = fn (string $column) => $latest("pd.person_id, pd.$column val", 'pd.person_id',
            'person_visitdetails pd JOIN family_visit v ON v.id = pd.family_visit_id JOIN o_members m ON m.id = pd.person_id', "pd.$column IS NOT NULL AND pd.$column <> -1");
        foreach (['haswork', 'hasdisease'] as $column) {
            $this->legacy->exec("CREATE TEMPORARY TABLE o_$column (PRIMARY KEY (person_id)) {$answer($column)}");
        }
        $put('working', "SELECT CASE WHEN w.val <> 0 THEN '".__('statistics.working_yes')."' ELSE '".__('statistics.working_no')."' END label, SUM(m.sex_id = 1) male, SUM(m.sex_id = 2) female
            FROM o_members m JOIN o_haswork w ON w.person_id = m.id WHERE m.active = 1 GROUP BY label");
        // the rows of the person's latest visit that has any
        $rows = fn (string $table, string $column, string $extra = '') => "SELECT person_id, val FROM (SELECT r.person_id, r.$column val, DENSE_RANK() OVER (PARTITION BY r.person_id
            ORDER BY COALESCE(NULLIF(v.Visit_date, '0000-00-00'), NULLIF(v.Scedualed_Visit_date, '0000-00-00')) DESC, v.id DESC) rn
            FROM $table r JOIN family_visit v ON v.id = r.visit_id JOIN o_members m ON m.id = r.person_id $extra) x WHERE rn = 1";
        $top = function (string $key, string $sql) use (&$legacy, &$web, $put): void {
            $put($key, $sql);
            // a top-10 list: ties at the edge may pick different names, so only names present on both sides are compared
            foreach (array_keys($legacy + $web) as $at) {
                if (str_starts_with($at, $key.' | ') && ! (isset($legacy[$at]) && isset($web[$at]))) {
                    unset($legacy[$at], $web[$at]);
                }
            }
        };
        $top('professions', "SELECT k.name label, COUNT(DISTINCT t.person_id) n FROM ({$rows('person_workexp', 'workexp_id')}) t JOIN workexp k ON k.id = t.val AND k.id <> 0 GROUP BY k.id, k.name");
        $top('diseases', "SELECT k.name label, COUNT(DISTINCT t.person_id) n FROM ({$rows('person_disease', 'disease_id')}) t JOIN disease k ON k.id = t.val AND k.id <> 0
            JOIN o_hasdisease ill ON ill.person_id = t.person_id AND ill.val <> 0 GROUP BY k.id, k.name");
        foreach ([21 => 'medicine_boxes', 1 => 'medicine_money'] as $id => $label) {
            $received = $id === 1 ? 'CASE WHEN pd.aid_1 > 0 THEN 1 WHEN (pd.aid_1 IS NULL OR pd.aid_1 = -1) AND pd.aidsource_1 > 0 THEN 1 ELSE 0 END' : 'CASE WHEN pd.aidsource_21 > 0 THEN 1 ELSE 0 END';
            $answered = $id === 1 ? '(pd.aid_1 IS NOT NULL AND pd.aid_1 <> -1) OR pd.aidsource_1 > 0' : 'pd.aidsource_21 > 0';
            $given = $latest("pd.person_id, $received val", 'pd.person_id', 'person_visitdetails pd JOIN family_visit v ON v.id = pd.family_visit_id JOIN o_members m ON m.id = pd.person_id', $answered);
            $put('medicine_aid', "SELECT '".__('statistics.'.$label)."' label, COUNT(*) n FROM ($given) t JOIN o_hasdisease ill ON ill.person_id = t.person_id AND ill.val <> 0 WHERE t.val = 1");
        }
        $put('migration_year', 'SELECT y label, COUNT(*) n FROM o_members m WHERE status IN (2, 12) AND y > 0 GROUP BY y ORDER BY y DESC LIMIT 20');
        $top('migration_country', 'SELECT s.name label, COUNT(*) n FROM o_members m LEFT JOIN stateaddress s ON s.id = m.country AND s.id <> 0 WHERE m.status IN (2, 12) GROUP BY s.name');

        $compared = array_unique(array_map(fn ($at) => explode(' | ', $at)[0], array_keys($legacy)));
        $web = array_filter($web, fn ($at) => in_array(explode(' | ', $at)[0], $compared, true), ARRAY_FILTER_USE_KEY);
        // a count of zero and a missing row are the same
        $nonZero = fn (array $values) => array_filter($values, fn ($v) => array_sum($v) != 0);

        return $this->diff($nonZero($legacy), $nonZero($web), []) + ['statistics_compared' => count($compared)];
    }

    /** @return array{checked: int, differences: array<string, array{legacy: mixed, web: mixed}>} */
    private function diff(array $legacy, array $web, array $empty): array
    {
        $differences = [];
        $keys = array_keys($legacy + $web);
        foreach ($keys as $key) {
            $a = ($legacy[$key] ?? []) + $empty;
            $b = ($web[$key] ?? []) + $empty;
            ksort($a);
            ksort($b);
            if ($a !== $b) {
                $differences[$key] = ['legacy' => $a, 'web' => $b];
            }
        }

        return ['checked' => count($keys), 'differences' => $differences];
    }
}
