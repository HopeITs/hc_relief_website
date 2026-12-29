<?php

namespace App\Services\Visits;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The family page of the visit questionnaire (T13 stage 2), in the desktop order. Questions the owner removed (2026-12-08) are never
 * asked or copied: they are shown read-only where an old visit has an answer. Saving writes only what changed, in one transaction,
 * and is audited; removed rows are soft-deleted.
 */
final class FamilySurvey
{
    use SurveyValues;

    /** Desktop order of the family page. */
    public const SECTIONS = ['housing', 'devices', 'building', 'furniture', 'energy', 'assets', 'expenses', 'income', 'aids', 'notes'];

    /** Asked questions on visit_households, by section. */
    public const FIELDS = [
        'housing' => ['home_type_id' => 'list:home_types', 'rooms_count' => 'int', 'heirs_count' => 'int', 'home_description' => 'text:150', 'home_denomination_id' => 'list:denominations'],
        'furniture' => ['living_room_status_id' => 'list:living_room_statuses', 'bed_status_id' => 'list:bed_statuses'],
        'energy' => ['has_generator_subscription' => 'bool', 'generator_amps' => 'amps', 'has_solar' => 'bool', 'solar_amps' => 'amps', 'has_led_battery' => 'bool', 'has_lithium_battery' => 'bool'],
        'assets' => ['has_other_assets' => 'bool', 'has_car' => 'bool'],
        'income' => ['has_fixed_income' => 'bool', 'working_members_count' => 'int'],
        'aids' => ['has_relatives_support' => 'bool', 'relatives_support_relation_id' => 'list:relations', 'relatives_support_residence' => 'text:100',
            'relatives_support_amount' => 'money', 'relatives_support_period_id' => 'list:aid_periods'],
        'notes' => ['family_note' => 'text:65000'],
    ];

    /** Removed questions on visit_households: read-only, shown only when answered. */
    public const RETIRED = [
        'housing' => ['displacement_status_id' => 'list:displacement_statuses'],
        'energy' => ['has_battery' => 'bool', 'has_electricity' => 'bool', 'electricity_note' => 'text', 'sells_furniture' => 'bool',
            'sells_basic_furniture' => 'bool', 'sells_secondary_furniture' => 'bool', 'savings_status' => 'enum'],
        'expenses' => ['food_level' => 'enum', 'other_expenses_note' => 'text'],
    ];

    /**
     * One row of visit_aids / visit_expenses per question: key => [table, context, desktop list, desktop id, section, fields, retired].
     * A null desktop id is the solar allowance the import added.
     */
    public const SLOTS = [
        'exp_6_home2' => ['visit_expenses', 'housing', 'expenses', 6, 'housing', ['amount', 'frequency'], false],
        'exp_6_12_home' => ['visit_expenses', 'housing', 'expenses', 12, 'housing', ['amount', 'frequency'], false],
        'aid_5_3_home' => ['visit_aids', 'housing', 'aid', 5, 'housing', ['aid_source_id', 'amount', 'aid_period_id'], false],
        'exp_7_home' => ['visit_expenses', 'energy', 'expenses', 7, 'energy', ['amount'], false],
        'aid_4' => ['visit_aids', 'energy', 'aid', 4, 'energy', ['is_received', 'aid_source_id', 'amount', 'aid_period_id'], false],
        'aid_16' => ['visit_aids', 'energy', 'aid', null, 'energy', ['is_received', 'aid_source_id', 'amount', 'aid_period_id'], false],
        'exp_3' => ['visit_expenses', 'household', 'expenses', 3, 'expenses', ['amount'], true],
        'exp_19' => ['visit_expenses', 'household', 'expenses', 19, 'expenses', ['amount'], true],
        'exp_20' => ['visit_expenses', 'household', 'expenses', 20, 'expenses', ['amount'], true],
        'exp_2_home' => ['visit_expenses', 'household', 'expenses', 2, 'expenses', ['amount'], true],
        'exp_11' => ['visit_expenses', 'household', 'expenses', 11, 'expenses', ['amount'], true],
        'exp_21' => ['visit_expenses', 'household', 'expenses', 21, 'expenses', ['amount'], true],
        'exp_22' => ['visit_expenses', 'household', 'expenses', 22, 'expenses', ['amount'], true],
        'exp_10' => ['visit_expenses', 'household', 'expenses', 10, 'expenses', ['amount'], true],
        'aid_11' => ['visit_aids', 'household', 'aid', 11, 'aids', ['is_received', 'aid_source_id', 'amount', 'aid_period_id', 'note'], true],
        'aid_20' => ['visit_aids', 'household', 'aid', 20, 'aids', ['is_received', 'aid_source_id', 'amount', 'aid_period_id', 'note'], true],
        'aid_19' => ['visit_aids', 'household', 'aid', 19, 'aids', ['is_received', 'aid_source_id', 'amount', 'aid_period_id', 'note'], true],
        'aid_14' => ['visit_aids', 'household', 'aid', 14, 'aids', ['is_received', 'aid_source_id', 'amount', 'aid_period_id'], true],
        'aid_12' => ['visit_aids', 'household', 'aid', 12, 'aids', ['is_received', 'aid_source_id', 'amount', 'aid_period_id', 'note'], true],
        'aid_17_home' => ['visit_aids', 'household', 'aid', 17, 'aids', ['is_received', 'aid_source_id', 'amount', 'aid_period_id', 'note'], true],
        'aid_16_home' => ['visit_aids', 'household', 'aid', 16, 'aids', ['is_received', 'aid_source_id', 'amount', 'aid_period_id', 'note'], true],
    ];

    /** Rows of the property, car and income tables; retired columns are kept on save and shown read-only. */
    public const GRIDS = [
        'assets' => ['visit_assets', ['asset_type_id' => 'list:asset_types', 'home_type_id' => 'list:home_types', 'rent_cost' => 'money', 'installment_cost' => 'money',
            'rent_income' => 'money', 'heirs_count' => 'int', 'address' => 'text:150', 'ownership_status' => 'ownership', 'sold_year' => 'year'], ['was_lost', 'loss_note']],
        'vehicles' => ['visit_vehicles', ['home_type_id' => 'list:home_types', 'usage' => 'usage', 'release_year' => 'year', 'fuel_cost' => 'money',
            'fuel_frequency' => 'frequency', 'note' => 'text:100'], ['was_lost', 'loss_note']],
        'incomes' => ['visit_incomes', ['income_type_id' => 'list:income_types', 'amount' => 'money', 'note' => 'text:150'], []],
    ];

    public const OWNERSHIP = ['undamaged', 'main_income', 'partially_damaged', 'heavily_damaged', 'destroyed', 'sold'];

    public const DEVICES = ['fridge', 'washing_machine', 'oven', 'electric_heater', 'fan', 'diesel_heater', 'air_conditioner'];

    /** Desktop home types that pay rent, a loan or a mortgage, and the one that has heirs. Only these open the matching questions. */
    public const RENTING = [2, 4, 5, 6, 7, 11];

    public const INHERITED = [8];

    /** @return ?array{rent: list<string>, heirs: list<string>} this site's ids for those types; null when the lists are not mapped, so all is asked */
    public function housingRules(int $center): ?array
    {
        $ids = fn (array $types) => array_values(array_filter(array_map(fn ($t) => (string) $this->legacyType($center, 'hometype', $t, 'home_types'), $types)));
        $rent = $ids(self::RENTING);

        return $rent === [] ? null : ['rent' => $rent, 'heirs' => $ids(self::INHERITED)];
    }

    /** As on the desktop: choosing a home type (at $key of the form) empties the questions that do not apply to it. */
    public function forHomeType(int $center, array $form, string $key, string $type): array
    {
        $house = $key === 'h.home_type_id';
        if (! $house && ! preg_match('/\Agrids\.assets\.(\d+)\.home_type_id\z/', $key, $m)) {
            return $form;
        }
        $rules = $this->housingRules($center);
        if ($rules === null) {
            return $form;
        }
        $empty = [];
        if (! in_array($type, $rules['rent'], true)) {
            $empty = $house ? ['h.home_description', 'h.home_denomination_id'] : ["grids.assets.{$m[1]}.rent_cost", "grids.assets.{$m[1]}.installment_cost"];
            foreach ($house ? ['exp_6_home2', 'exp_6_12_home', 'aid_5_3_home'] : [] as $slot) {
                foreach (self::SLOTS[$slot][5] as $field) {
                    $empty[] = "s.{$slot}.{$field}";
                }
            }
        }
        if (! in_array($type, $rules['heirs'], true)) {
            $empty[] = $house ? 'h.heirs_count' : "grids.assets.{$m[1]}.heirs_count";
        }
        foreach ($empty as $path) {
            data_set($form, $path, '');
        }

        return $form;
    }

    /** The answers of a visit that is not recorded yet, in the shape of load(). */
    public static function blank(): array
    {
        return ['household' => null, 'slots' => array_fill_keys(array_keys(self::SLOTS), null), 'grids' => array_fill_keys(array_keys(self::GRIDS), []), 'devices' => [], 'building' => []];
    }

    public static function blankRow(string $grid): array
    {
        return ['id' => ''] + array_fill_keys(array_keys(self::GRIDS[$grid][1]), '');
    }

    public function __construct(private VisitService $visits, private AccountAuditTrail $audit) {}

    /** The list id of a question slot: from the desktop id, or (solar allowance) from an imported answer, else by its English name. */
    public function slotType(int $center, string $key): ?int
    {
        [$table, $context, $source, $legacy] = self::SLOTS[$key];
        $target = $table === 'visit_aids' ? 'aid_types' : 'expense_types';
        if ($legacy === null) {
            return (int) (DB::table('visit_aids')->where('center_id', $center)->where('legacy_group', $key)->value('aid_type_id')
                ?: DB::table('aid_types')->where('name_en', 'Solar allowance')->value('id')) ?: null;
        }

        return $this->legacyType($center, $source, $legacy, $target);
    }

    /** Whether this account may fill the questionnaire of this visit now (a done M&E visit). */
    public function editable(Account $actor, int $center, object $visit): bool
    {
        return $visit->state === 'done' && DB::table('visit_types')->where('id', $visit->visit_type_id)->value('code') === 'me'
            && app(AccountAccess::class)->check($actor, $center, 'visits.manage');
    }

    /** Stored answers of a visit (retired ones included), as plain arrays. */
    public function load(Account $actor, int $center, int $visitId): array
    {
        $visit = $this->visits->find($actor, $center, $visitId);
        $household = DB::table('visit_households')->where('center_id', $center)->where('visit_id', $visitId)->whereNull('deleted_at')->first();
        $slots = [];
        foreach (self::SLOTS as $key => [$table, $context, , , , $fields]) {
            $type = $this->slotType($center, $key);
            $row = $type === null ? null : DB::table($table)->where('center_id', $center)->where('visit_id', $visitId)->where('context', $context)
                ->where($table === 'visit_aids' ? 'aid_type_id' : 'expense_type_id', $type)->whereNull('person_id')->whereNull('deleted_at')->orderBy('id')->first();
            $slots[$key] = $row ? array_intersect_key((array) $row, array_flip(['id', ...$fields])) : null;
        }
        $grids = [];
        foreach (self::GRIDS as $grid => [$table, $columns, $retired]) {
            $grids[$grid] = DB::table($table)->where('center_id', $center)->where('visit_id', $visitId)->whereNull('deleted_at')->orderBy('id')
                ->get(['id', ...array_keys($columns), ...$retired])->map(fn ($r) => (array) $r)->all();
        }

        return ['visit' => (array) $visit, 'household' => $household ? (array) $household : null, 'slots' => $slots, 'grids' => $grids,
            'devices' => DB::table('visit_devices')->where('center_id', $center)->where('visit_id', $visitId)->whereNull('deleted_at')->pluck('state', 'device')->all(),
            'building' => DB::table('visit_building_conditions as b')->leftJoin('building_conditions as c', 'c.id', '=', 'b.building_condition_id')
                ->leftJoin('building_condition_states as s', 's.id', '=', 'b.state_id')->where('b.center_id', $center)->where('b.visit_id', $visitId)->whereNull('b.deleted_at')
                ->orderBy('b.id')->get(['c.name_ar as condition_ar', 'c.name_en as condition_en', 's.name_ar as state_ar', 's.name_en as state_en', 'b.raw_value'])->map(fn ($r) => (array) $r)->all()];
    }

    /** True when the visit has any family answer. */
    public function answered(array $data): bool
    {
        return $data['household'] !== null || array_filter($data['slots']) !== [] || array_filter($data['grids']) !== [];
    }

    /** @return array<string, array<string, string>> the answered questions as text, section => label => value */
    public function summary(array $data): array
    {
        $ar = app()->getLocale() === 'ar';
        $lists = [];
        $name = function (string $table, mixed $id) use (&$lists, $ar): string {
            $lists[$table] ??= DB::table($table)->get(['id', 'name_ar', 'name_en'])->keyBy('id')->all();
            $r = $lists[$table][$id] ?? null;

            return $r === null ? '—' : ($ar ? $r->name_ar : ($r->name_en ?: $r->name_ar));
        };
        $text = function (string $column, string $kind, mixed $v) use ($name): ?string {
            if ($v === null || $v === '') {
                return null;
            }

            return match (true) {
                $kind === 'bool' => __((bool) $v ? 'survey.yes' : 'survey.no'),
                str_starts_with($kind, 'list:') => $name(substr($kind, 5), $v),
                in_array($kind, ['ownership', 'usage', 'frequency'], true) => __('survey.options.'.$kind.'.'.$v),
                $kind === 'enum' => __('survey.options.'.$column.'.'.$v),
                $kind === 'money', $kind === 'amps' => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'),
                default => (string) $v,
            };
        };
        $out = [];
        foreach (self::SECTIONS as $section) {
            $rows = [];
            foreach ([...(self::FIELDS[$section] ?? []), ...(self::RETIRED[$section] ?? [])] as $column => $kind) {
                if (($value = $text($column, $kind, $data['household'][$column] ?? null)) !== null) {
                    $rows[__('survey.fields.'.$column)] = $value;
                }
            }
            foreach (self::SLOTS as $key => [, , , , $of, $fields]) {
                if ($of !== $section || empty($data['slots'][$key])) {
                    continue;
                }
                $parts = array_filter(array_map(fn ($f) => $text($f, $this->slotKind($f), $data['slots'][$key][$f] ?? null), $fields), fn ($p) => $p !== null);
                if ($parts !== []) {
                    $rows[__('survey.slots.'.$key)] = implode(' · ', $parts);
                }
            }
            foreach (self::GRIDS as $grid => [, $columns]) {
                if ($section !== ($grid === 'incomes' ? 'income' : 'assets')) {
                    continue;
                }
                foreach ($data['grids'][$grid] as $i => $row) {
                    $parts = [];
                    foreach ($columns as $column => $kind) {
                        if (($value = $text($column, $kind, $row[$column] ?? null)) !== null) {
                            $parts[] = __('survey.fields.'.$column).': '.$value;
                        }
                    }
                    $rows[__('survey.grids.'.$grid).' '.($i + 1)] = implode(' · ', $parts) ?: '—';
                }
            }
            if ($section === 'devices') {
                foreach ($data['devices'] as $device => $state) {
                    $rows[__('survey.options.devices.'.$device)] = __('survey.options.device_state.'.$state);
                }
            }
            if ($section === 'building') {
                foreach ($data['building'] as $b) {
                    $rows[$ar ? $b['condition_ar'] : ($b['condition_en'] ?: $b['condition_ar'])] = $ar ? ($b['state_ar'] ?? $b['raw_value']) : ($b['state_en'] ?: ($b['state_ar'] ?? $b['raw_value']));
                }
            }
            if ($rows !== []) {
                $out[$section] = $rows;
            }
        }

        return $out;
    }

    /** The newest done visit of a family that has family answers: [visit id, date, summary]. */
    public function latest(Account $actor, int $center, int $familyId): ?array
    {
        $visits = DB::table('visits')->where('center_id', $center)->where('family_id', $familyId)->where('state', 'done')->whereNull('deleted_at')
            ->orderByDesc('visited_on')->orderByDesc('id')->limit(5)->get(['id', 'visited_on']);
        foreach ($visits as $visit) {
            $data = $this->load($actor, $center, (int) $visit->id);
            if ($this->answered($data)) {
                return ['id' => (int) $visit->id, 'date' => (string) $visit->visited_on, 'sections' => $this->summary($data)];
            }
        }

        return null;
    }

    /** The form shape of stored answers: asked questions only, every value as a string. */
    public function form(array $data, bool $withIds = true): array
    {
        $form = ['h' => [], 's' => [], 'grids' => []];
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $column => $kind) {
                $form['h'][$column] = $this->text($data['household'][$column] ?? null, $kind);
            }
        }
        foreach (self::SLOTS as $key => [, , , , , $fields, $retired]) {
            if (! $retired) {
                foreach ($fields as $field) {
                    $form['s'][$key][$field] = $this->text($data['slots'][$key][$field] ?? null, $field === 'is_received' ? 'bool' : 'x');
                }
            }
        }
        foreach (self::GRIDS as $grid => [, $columns]) {
            $form['grids'][$grid] = array_map(function ($row) use ($columns, $withIds) {
                $out = $withIds ? ['id' => (string) $row['id']] : ['id' => ''];
                foreach ($columns as $column => $kind) {
                    $out[$column] = $this->text($row[$column] ?? null, $kind);
                }

                return $out;
            }, $data['grids'][$grid]);
        }

        return $form;
    }

    /** The latest earlier visit of the same family that has family answers, to copy from. */
    public function previous(int $center, object $visit): ?object
    {
        $date = $visit->visited_on ?? $visit->scheduled_on;

        return DB::table('visits as v')->where('v.center_id', $center)->where('v.family_id', $visit->family_id)->where('v.id', '!=', $visit->id)->whereNull('v.deleted_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('visit_households as h')->whereColumn('h.visit_id', 'v.id')->whereNull('h.deleted_at'))
            ->when($date, fn ($q) => $q->whereRaw('(COALESCE(v.visited_on, v.scheduled_on) < ? OR (COALESCE(v.visited_on, v.scheduled_on) = ? AND v.id < ?))', [$date, $date, $visit->id]))
            ->orderByRaw('COALESCE(v.visited_on, v.scheduled_on) DESC')->orderByDesc('v.id')->first(['v.id', 'v.name', 'v.visited_on', 'v.scheduled_on']);
    }

    /** Distinct people of this visit with a work record: the suggested "working members" count. */
    public function workingMembers(int $center, int $visitId): int
    {
        return (int) DB::table('person_work_records')->where('center_id', $center)->where('visit_id', $visitId)->whereNull('deleted_at')->distinct()->count('person_id');
    }

    /** Validates and writes the asked questions; returns the number of changed values (0 = nothing written). */
    public function save(Account $actor, int $center, int $visitId, array $form, ?int $copiedFrom = null): int
    {
        return DB::transaction(function () use ($actor, $center, $visitId, $form, $copiedFrom) {
            $visit = $this->visits->find($actor, $center, $visitId, 'visits.manage', true);
            abort_unless($this->editable($actor, $center, $visit), 403);
            $current = $this->load($actor, $center, $visitId);
            [$household, $slots, $grids] = $this->clean($center, $current, $form);
            $stamp = ['updated_by' => $actor->id, 'updated_at' => now()];
            $changes = [];

            $before = $current['household'] ?? [];
            $diff = array_filter($household, fn ($v, $k) => ! $this->same($before[$k] ?? null, $v), ARRAY_FILTER_USE_BOTH);
            if ($diff) {
                foreach ($diff as $k => $v) {
                    $changes[] = ['field' => $k, 'from' => $before[$k] ?? null, 'to' => $v];
                }
                $row = DB::table('visit_households')->where('visit_id', $visitId)->first(['id']);
                $row ? DB::table('visit_households')->where('id', $row->id)->update($diff + ['deleted_at' => null] + $stamp)
                    : DB::table('visit_households')->insert($household + ['center_id' => $center, 'visit_id' => $visitId, 'created_by' => $actor->id, 'created_at' => now()] + $stamp);
            }

            foreach ($slots as $key => $values) {
                [$table, $context] = self::SLOTS[$key];
                $type = $this->slotType($center, $key);
                $old = $current['slots'][$key];
                $empty = array_filter($values, fn ($v) => $v !== null) === [];
                if ($type === null || ($old === null && $empty)) {
                    continue;
                }
                if ($old !== null && $empty) {
                    DB::table($table)->where('id', $old['id'])->update(['deleted_at' => now()] + $stamp);
                    $changes[] = ['field' => $key, 'removed' => true];
                } elseif ($old === null) {
                    DB::table($table)->insert($values + ['center_id' => $center, 'visit_id' => $visitId, 'context' => $context,
                        ($table === 'visit_aids' ? 'aid_type_id' : 'expense_type_id') => $type, 'created_by' => $actor->id, 'created_at' => now()] + $stamp);
                    $changes[] = ['field' => $key, 'to' => $values];
                } elseif ($d = array_filter($values, fn ($v, $k) => ! $this->same($old[$k] ?? null, $v), ARRAY_FILTER_USE_BOTH)) {
                    DB::table($table)->where('id', $old['id'])->update($d + $stamp);
                    $changes[] = ['field' => $key, 'to' => $d];
                }
            }

            foreach ($grids as $grid => $rows) {
                $table = self::GRIDS[$grid][0];
                $old = collect($current['grids'][$grid])->keyBy('id');
                $kept = [];
                foreach ($rows as $values) {
                    $id = $values['id'];
                    unset($values['id']);
                    if ($id !== null) {
                        $kept[] = $id;
                        if ($d = array_filter($values, fn ($v, $k) => ! $this->same($old[$id][$k] ?? null, $v), ARRAY_FILTER_USE_BOTH)) {
                            DB::table($table)->where('id', $id)->update($d + $stamp);
                            $changes[] = ['field' => $grid, 'row' => $id, 'to' => $d];
                        }
                    } else {
                        $id = DB::table($table)->insertGetId($values + ['center_id' => $center, 'visit_id' => $visitId, 'family_id' => $visit->family_id, 'created_by' => $actor->id, 'created_at' => now()] + $stamp);
                        $changes[] = ['field' => $grid, 'row' => $id, 'added' => true];
                    }
                }
                foreach ($old->keys()->diff($kept) as $id) {
                    DB::table($table)->where('id', $id)->update(['deleted_at' => now()] + $stamp);
                    $changes[] = ['field' => $grid, 'row' => $id, 'removed' => true];
                }
            }

            if ($copiedFrom !== null && $visit->copied_from_visit_id === null && $changes) {
                abort_unless(($p = $this->previous($center, $visit)) && (int) $p->id === $copiedFrom, 422);
                DB::table('visits')->where('id', $visitId)->update(['copied_from_visit_id' => $copiedFrom] + $stamp);
                $changes[] = ['field' => 'copied_from_visit_id', 'to' => $copiedFrom];
            }
            if ($changes) {
                $this->audit->record($actor->id, 'visits.family_survey_saved', 'succeeded', $center, 'visits', $visitId, $this->auditChanges($changes));
            }

            return count($changes);
        });
    }

    /** The question behind a path of the form (h.rooms_count, s.aid_4.amount, grids.assets.0.address). */
    public static function label(string $path): string
    {
        $p = explode('.', $path);

        return match ($p[0]) {
            's' => __('survey.slots.'.$p[1]).' · '.__('survey.fields.'.$p[2]),
            'grids' => __('survey.grids.'.$p[1]).' '.((int) $p[2] + 1).(isset($p[3]) ? ' · '.__('survey.fields.'.$p[3]) : ''),
            default => __('survey.fields.'.$p[1]),
        };
    }

    private function clean(int $center, array $current, array $form): array
    {
        $errors = [];
        $household = [];
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $column => $kind) {
                $household[$column] = $this->value($form['h'][$column] ?? '', $kind, 'h.'.$column, $errors, $current['household'][$column] ?? null);
            }
        }
        // A follow-up answer is cleared with its "no".
        foreach (['has_generator_subscription' => ['generator_amps'], 'has_solar' => ['solar_amps'],
            'has_relatives_support' => ['relatives_support_relation_id', 'relatives_support_residence', 'relatives_support_amount', 'relatives_support_period_id']] as $flag => $follow) {
            if ($household[$flag] === false) {
                foreach ($follow as $f) {
                    $household[$f] = null;
                }
            }
        }
        $slots = [];
        foreach (self::SLOTS as $key => [$table, , , , , $fields, $retired]) {
            if ($retired) {
                continue;
            }
            foreach ($fields as $field) {
                $kind = $this->slotKind($field);
                $slots[$key][$field] = $this->value($form['s'][$key][$field] ?? '', $kind, "s.{$key}.{$field}", $errors, $current['slots'][$key][$field] ?? null);
            }
        }
        foreach (['exp_7_home' => 'has_generator_subscription', 'aid_4' => 'has_generator_subscription', 'aid_16' => 'has_solar'] as $slot => $flag) {
            if ($household[$flag] === false) {
                $slots[$slot] = array_map(fn () => null, $slots[$slot]);
            }
        }
        $grids = [];
        foreach (self::GRIDS as $grid => [, $columns]) {
            $old = collect($current['grids'][$grid])->keyBy('id');
            foreach (array_values($form['grids'][$grid] ?? []) as $i => $row) {
                $id = (int) ($row['id'] ?? 0) ?: null;
                abort_if($id !== null && ! $old->has($id), 404);
                $values = ['id' => $id];
                foreach ($columns as $column => $kind) {
                    $values[$column] = $this->value($row[$column] ?? '', $kind, "grids.{$grid}.{$i}.{$column}", $errors, $old[$id][$column] ?? null);
                }
                if ($grid === 'assets') {
                    if ($values['ownership_status'] === 'sold' && $values['sold_year'] === null && ! isset($errors["grids.{$grid}.{$i}.sold_year"])) {
                        $errors["grids.{$grid}.{$i}.sold_year"] = __('survey.errors.sold_year');
                    }
                    if ($values['ownership_status'] !== 'sold') {
                        $values['sold_year'] = null;
                    }
                }
                if ($id === null && array_filter(array_slice($values, 1), fn ($v) => $v !== null) === []) {
                    continue;
                }
                $grids[$grid][] = $values;
            }
            $grids[$grid] ??= [];
        }
        if ($household['has_other_assets'] === false && $grids['assets'] !== []) {
            $errors['h.has_other_assets'] = __('survey.errors.rows_with_no', ['section' => __('survey.grids.assets')]);
        }
        if ($household['has_car'] === false && $grids['vehicles'] !== []) {
            $errors['h.has_car'] = __('survey.errors.rows_with_no', ['section' => __('survey.grids.vehicles')]);
        }
        if ($household['has_fixed_income'] === false && $grids['incomes'] !== []) {
            $errors['h.has_fixed_income'] = __('survey.errors.rows_with_no', ['section' => __('survey.grids.incomes')]);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [$household, $slots, $grids];
    }
}
