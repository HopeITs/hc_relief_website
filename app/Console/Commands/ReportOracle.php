<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Reports\Operations\OperationsReports;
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

    public function handle(FinanceReport $finance, OperationsReports $operations, AccessRoles $roles): int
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
