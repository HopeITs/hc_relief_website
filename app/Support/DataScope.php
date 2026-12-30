<?php

declare(strict_types=1);

namespace App\Support;

use App\Database\ScopedGrammar;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Which records the signed-in account may read (R08): governorates and/or funders, from account_data_scopes. No row means all data.
 *
 * The limit is applied in one place: ScopedGrammar adds condition() to every table a query reads, so lists, search, files, reports,
 * exports and direct addresses follow it without asking. Console commands and signed-out visitors have no limit of their own.
 *
 * A family follows its current funder (or its last one); a receipt follows the funder who paid it and the governorate of its family.
 * What names no funder is outside a limit by funder, except what the account itself has just entered. A distribution or budget with no
 * governorate belongs to all of them, and only its families of the permitted governorates are read.
 *
 * Checks that protect the data itself (a name or number already taken, a record in use, what is left of a budget) must see everything:
 * they run inside everything().
 */
final class DataScope
{
    private const MEMO = 'data-scope';

    /** Capabilities over the whole center's data, never usable with a limited account. */
    public const WHOLE_CENTER = ['accounts.manage', 'audit.view', 'balances.close_year'];

    /** table => the column that names the record it belongs to, and that record's table */
    private const PARENTS = [
        'family_members' => ['family_id' => 'families'], 'family_status_events' => ['family_id' => 'families'], 'family_status_flags' => ['family_id' => 'families'],
        'family_member_count_snapshots' => ['family_id' => 'families'], 'family_cohabitations' => ['family_id' => 'families', 'other_family_id' => 'families'],
        'legacy_family_scores' => ['family_id' => 'families'], 'visits' => ['family_id' => 'families'], 'complaints' => ['family_id' => 'families'],
        'complaint_updates' => ['complaint_id' => 'complaints'],
        'visit_aids' => ['visit_id' => 'visits'], 'visit_assets' => ['visit_id' => 'visits'], 'visit_building_conditions' => ['visit_id' => 'visits'],
        'visit_devices' => ['visit_id' => 'visits'], 'visit_expenses' => ['visit_id' => 'visits'], 'visit_households' => ['visit_id' => 'visits'],
        'visit_incomes' => ['visit_id' => 'visits'], 'visit_links' => ['visit_id' => 'visits'], 'visit_vehicles' => ['visit_id' => 'visits'], 'visit_visitors' => ['visit_id' => 'visits'],
        'person_educations' => ['person_id' => 'people'], 'person_marital_history' => ['person_id' => 'people'], 'person_microproject_records' => ['person_id' => 'people', 'visit_id?' => 'visits'],
        'person_status_history' => ['person_id' => 'people', 'family_id' => 'families'], 'person_visit_diseases' => ['person_id' => 'people', 'visit_id?' => 'visits'], 'person_visit_records' => ['person_id' => 'people', 'visit_id' => 'visits'],
        'person_visit_needs' => ['person_visit_record_id' => 'person_visit_records'], 'person_work_records' => ['person_id' => 'people', 'visit_id?' => 'visits'],
        'distribution_items' => ['distribution_id' => 'distributions'], 'distribution_kits' => ['distribution_id' => 'distributions'],
        'distribution_slots' => ['distribution_partner_id' => 'distribution_partners'],
        'distribution_marks' => ['distribution_id' => 'distributions', 'family_id' => 'families'],
        'distribution_targets' => ['distribution_id' => 'distributions', 'family_id' => 'families'],
        'report_month_people' => ['family_id' => 'families'],
        'form_answers' => ['form_submission_id' => 'form_submissions'],
    ];

    /** Tables with a rule of their own, in condition(). */
    private const OWN = ['families', 'people', 'family_enrollments', 'partner_programs', 'partners', 'programs', 'cities', 'eligibility_criteria', 'budgets',
        'distributions', 'distribution_partners', 'payout_list_items', 'form_submissions', 'attachments'];

    private static int $lifted = 0;

    /** @param list<int> $cities @param list<int> $programs */
    private function __construct(public readonly int $account, public readonly array $cities, public readonly array $programs) {}

    /** The limit of the signed-in account, or null when it reads everything. */
    public static function current(): ?self
    {
        if (self::$lifted > 0 || ! app()->bound('auth') || ! Auth::hasUser()) {
            return null;
        }

        return self::of((int) Auth::id());
    }

    public static function of(int $account): ?self
    {
        $attributes = request()->attributes;
        $memo = $attributes->get(self::MEMO, []);
        if (! array_key_exists($account, $memo)) {
            $rows = DB::table('account_data_scopes')->where('account_id', $account)->orderBy('id')->get(['city_id', 'program_id']);
            $ids = fn (string $column) => $rows->pluck($column)->filter()->map(fn ($id) => (int) $id)->sort()->values()->all();
            $memo[$account] = $rows->isEmpty() ? null : new self($account, $ids('city_id'), $ids('program_id'));
            $attributes->set(self::MEMO, $memo);
        }

        return $memo[$account];
    }

    public static function forget(): void
    {
        request()->attributes->remove(self::MEMO);
    }

    /**
     * Runs a check over all data, whatever the account may read. Only for a yes or no, a number or a name to compare: never return
     * records from it to a screen.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public static function everything(Closure $read): mixed
    {
        self::$lifted++;
        try {
            return $read();
        } finally {
            self::$lifted--;
        }
    }

    /** What makes two accounts read different numbers; part of every cache key of a report. */
    public static function signature(): string
    {
        $scope = self::current();

        // A limited account also reads what it entered itself, so its numbers are its own.
        return $scope === null ? 'all' : $scope->account.':'.implode(',', $scope->cities).'/'.implode(',', $scope->programs);
    }

    /** "حلب، MCC": the limit in words, or null when there is none. */
    public static function words(): ?string
    {
        $scope = self::current();
        if ($scope === null) {
            return null;
        }
        $ar = app()->getLocale() === 'ar';
        $names = DB::table('cities')->when($scope->cities === [], fn ($q) => $q->whereRaw('1 = 0'))->orderBy('id')->get()->map(fn ($c) => $ar ? $c->name_ar : ($c->name_en ?: $c->name_ar))
            ->concat($scope->programs === [] ? [] : DB::table('programs')->orderBy('id')->pluck('code'));

        return $names->implode($ar ? '، ' : ', ');
    }

    /** A new record of an account limited to some governorates must name one of them; an old one may stay as it was. */
    public static function checkCity(mixed $city, bool $new, string $field = 'city_id'): void
    {
        $scope = self::current();
        if ($scope !== null && $scope->cities !== [] && ($city === null ? $new : ! in_array((int) $city, $scope->cities, true))) {
            throw ValidationException::withMessages([$field => __('scope.city')]);
        }
    }

    /** Is this family code registered in the center, outside what the account may read? */
    public static function hidesFamily(int $center, string $code): bool
    {
        $exists = fn () => DB::table('families')->where('center_id', $center)->where('code', trim($code))->whereNull('deleted_at')->exists();

        return self::current() !== null && ! $exists() && self::everything($exists);
    }

    /** The SQL condition for rows of $table (as $alias), or null when the table is not limited. */
    public function condition(string $table, string $alias): ?string
    {
        if (isset(self::PARENTS[$table])) {
            $parts = [];
            foreach (self::PARENTS[$table] as $column => $parent) {
                // "column?" may be empty: such a row belongs to its other parents only.
                $rule = $this->in($alias.'.'.rtrim($column, '?'), $parent);
                $parts[] = $rule !== null && str_ends_with($column, '?') ? "($alias.".rtrim($column, '?')." is null or $rule)" : $rule;
            }
            $parts = array_filter($parts);

            return $parts === [] ? null : implode(' and ', $parts);
        }
        if (! self::limits($table)) {
            return null;
        }
        $cities = $this->cities === [] ? null : implode(',', $this->cities);
        $programs = $this->programs === [] ? null : implode(',', $this->programs);
        $links = "select sl.id from partner_programs sl where sl.program_id in ($programs)";
        $mine = "$alias.created_by = {$this->account}";

        $parts = match ($table) {
            'cities' => [$cities ? "$alias.id in ($cities)" : null],
            'programs' => [$programs ? "$alias.id in ($programs)" : null],
            'eligibility_criteria' => [$programs ? "($alias.program_id is null or $alias.program_id in ($programs))" : null],
            'partner_programs' => [$programs ? "$alias.program_id in ($programs)" : null],
            'partners' => [$programs ? "($alias.id in (select sl.partner_id from partner_programs sl where sl.program_id in ($programs) and sl.deleted_at is null)"
                ." or not exists (select 1 from partner_programs sn where sn.partner_id = $alias.id and sn.deleted_at is null))" : null],
            'budgets' => [$cities ? "($alias.city_id is null or $alias.city_id in ($cities))" : null, $programs ? "$alias.program_id in ($programs)" : null],
            'families' => [
                $cities ? "$alias.city_id in ($cities)" : null,
                $programs ? "($alias.id in (select se.family_id from family_enrollments se where se.deleted_at is null and se.partner_program_id in ($links)"
                    .' and (se.is_active = 1 or not exists (select 1 from family_enrollments sn where sn.family_id = se.family_id and sn.deleted_at is null and (sn.is_active = 1'
                    ." or coalesce(sn.activated_on, '1000-01-01') > coalesce(se.activated_on, '1000-01-01')"
                    ." or (coalesce(sn.activated_on, '1000-01-01') = coalesce(se.activated_on, '1000-01-01') and sn.id > se.id)))))"
                    ." or ($mine and not exists (select 1 from family_enrollments sx where sx.family_id = $alias.id and sx.deleted_at is null)))" : null,
            ],
            'family_enrollments' => [$this->in("$alias.family_id", 'families'), $programs ? "$alias.partner_program_id in ($links)" : null],
            // Someone who left a permitted family for one outside the limit goes with the new family.
            'people' => ["($alias.id in (select sm.person_id from family_members sm where sm.deleted_at is null and ".$this->in('sm.family_id', 'families')
                .' and (sm.left_on is null or not exists (select 1 from family_members sn where sn.person_id = sm.person_id and sn.deleted_at is null and sn.left_on is null)))'
                ." or ($mine and not exists (select 1 from family_members sx where sx.person_id = $alias.id and sx.deleted_at is null)))"],
            'distributions' => [
                $cities ? "($alias.city_id is null or $alias.city_id in ($cities))" : null,
                $programs ? "($alias.program_id in ($programs) or ($alias.program_id is null and $mine)"
                    ." or $alias.id in (select sd.distribution_id from distribution_partners sd where sd.deleted_at is null and sd.partner_program_id in ($links)))" : null,
            ],
            'distribution_partners' => [
                $cities ? "$alias.distribution_id in (select sc.id from distributions sc where sc.city_id is null or sc.city_id in ($cities))" : null,
                $programs ? "($alias.partner_program_id in ($links) or ($alias.partner_program_id is null and $alias.distribution_id in"
                    ." (select sp.id from distributions sp where sp.program_id in ($programs) or (sp.program_id is null and sp.created_by = {$this->account}))))" : null,
            ],
            'payout_list_items' => [
                $this->in("$alias.distribution_partner_id", 'distribution_partners'),
                $cities ? "($alias.family_id in (select sf.id from families sf where sf.city_id in ($cities)) or ($alias.family_id is null and $alias.distribution_partner_id in"
                    ." (select sr.id from distribution_partners sr join distributions sq on sq.id = sr.distribution_id where sq.city_id in ($cities))))" : null,
            ],
            'form_submissions' => [
                "($alias.family_id is null or ".$this->in("$alias.family_id", 'families').')',
                "($alias.person_id is null or ".$this->in("$alias.person_id", 'people').')',
                "($alias.distribution_id is null or ".$this->in("$alias.distribution_id", 'distributions').')',
                "($alias.family_id is not null or $alias.person_id is not null or $alias.distribution_id is not null or $mine)",
            ],
            'attachments' => array_map(function (string $owner) use ($alias) {
                [$column, $parent] = explode(':', $owner);
                $rule = $this->in("$alias.$column", $parent);

                return $rule === null ? null : "($alias.$column is null or $rule)";
            }, ['family_id:families', 'person_id:people', 'visit_id:visits', 'partner_id:partners', 'program_id:programs', 'distribution_id:distributions',
                'distribution_partner_id:distribution_partners', 'complaint_id:complaints']),
        };
        $parts = array_filter($parts);

        return $parts === [] ? null : implode(' and ', $parts);
    }

    /** "$column names a permitted row of $table"; the names inside end in the depth, so conditions can sit inside each other. */
    private function in(string $column, string $table): ?string
    {
        static $depth = 0;
        $alias = 's'.(++$depth).'_'.$table;
        $rule = $this->condition($table, $alias);
        $depth--;

        return $rule === null ? null : "$column in (select $alias.id from $table $alias where $rule)";
    }

    /** Every table the limit knows, for the test that no table with a family, person, visit, funder or governorate is forgotten. @return list<string> */
    public static function tables(): array
    {
        return [...array_keys(self::PARENTS), ...self::OWN];
    }

    public static function limits(string $table): bool
    {
        return isset(self::PARENTS[$table]) || in_array($table, self::OWN, true);
    }

    /** For a condition inside hand-written SQL, which ScopedGrammar cannot see: " and (…)" or nothing. */
    public static function also(string $table, string $alias): string
    {
        $rule = self::current()?->condition($table, $alias);

        return $rule === null ? '' : " and ($rule)";
    }
}
