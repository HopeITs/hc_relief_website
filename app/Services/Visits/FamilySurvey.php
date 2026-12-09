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
        $id = DB::table('lookup_legacy_map')->where('lookup_table', $source)->where('legacy_id', $legacy)->where('target_table', $target)
            ->orderByRaw('center_id = ? DESC', [$center])->value('target_value');

        return $id === null ? null : (int) $id;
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
            ->when($date, fn ($q) => $q->whereRaw('COALESCE(v.visited_on, v.scheduled_on) <= ?', [$date]))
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
                $this->audit->record($actor->id, 'visits.family_survey_saved', 'succeeded', $center, 'visits', $visitId, $changes);
            }

            return count($changes);
        });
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
                $kind = match ($field) {
                    'is_received' => 'bool', 'aid_source_id' => 'list:aid_sources', 'aid_period_id' => 'list:aid_periods', 'frequency' => 'frequency', 'note' => 'text:255', default => 'money',
                };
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

    /** One answer: '' is "not answered" (NULL), the desktop's -1 included. */
    private function value(mixed $raw, string $kind, string $key, array &$errors, mixed $old): mixed
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        [$type, $arg] = array_pad(explode(':', $kind, 2), 2, null);
        $number = fn (float $max, int $decimals) => is_numeric($raw) && (float) $raw >= 0 && (float) $raw <= $max && preg_match('/^\d+(\.\d{1,'.$decimals.'})?$/', $raw);
        $ok = match ($type) {
            'bool' => in_array($raw, ['0', '1'], true),
            'int' => ctype_digit($raw) && (int) $raw <= 999,
            'amps' => $number(99999, 1),
            'money' => $number(9999999999999, 2),
            'year' => ctype_digit($raw) && (int) $raw >= 1900 && (int) $raw <= (int) date('Y') + 1,
            'text' => true,
            'frequency' => in_array($raw, ['monthly', 'yearly'], true),
            'usage' => in_array($raw, ['public', 'private'], true),
            'ownership' => in_array($raw, self::OWNERSHIP, true),
            'list' => ctype_digit($raw) && ((string) $old === $raw || DB::table($arg)->where('id', (int) $raw)->where('is_active', true)->exists()),
            default => false,
        };
        if (! $ok) {
            $errors[$key] = __('survey.errors.'.$type);

            return null;
        }

        return match ($type) {
            'bool' => $raw === '1',
            'int', 'year', 'list' => (int) $raw,
            'text' => mb_substr($raw, 0, (int) ($arg ?? 255)),
            'amps', 'money' => $raw,
            default => $raw,
        };
    }

    private function text(mixed $value, string $kind): string
    {
        if ($value === null) {
            return '';
        }
        if ($kind === 'bool') {
            return $value ? '1' : '0';
        }
        if (is_string($value) && preg_match('/^-?\d+\.\d+$/', $value)) {
            return rtrim(rtrim($value, '0'), '.');
        }

        return (string) $value;
    }

    private function same(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (is_bool($b) || is_bool($a)) {
            return (bool) $a === (bool) $b;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a === (float) $b;
        }

        return (string) $a === (string) $b;
    }
}
