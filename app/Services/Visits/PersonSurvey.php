<?php

namespace App\Services\Visits;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The person page of the visit questionnaire (T13 stage 3), one per family member, in the desktop order: health, work,
 * micro-projects, military allowance, education, community needs, notes. Saving writes only what changed, in one
 * transaction, audited; removed rows (and their aid/expense rows) are soft-deleted.
 */
final class PersonSurvey
{
    use SurveyValues;

    public const SECTIONS = ['health', 'work', 'microprojects', 'military', 'education', 'needs', 'notes'];

    /** Questions on person_visit_records. */
    public const FIELDS = [
        'health' => ['has_disease' => 'bool', 'has_chronic_medicine' => 'bool', 'receives_medicine_aid' => 'bool', 'operation_name' => 'text:150', 'operation_cost' => 'money',
            'operation_supplies' => 'text:150', 'operation_supplies_cost' => 'money'],
        'work' => ['has_work' => 'bool'],
        'microprojects' => ['has_microproject' => 'bool'],
        'education' => ['is_student' => 'bool'],
        'needs' => ['special_courses_note' => 'text:150', 'other_needs_note' => 'text:100'],
        'notes' => ['note' => 'text:65000'],
    ];

    /** Kept on save and shown read-only when answered (no question on the new form asks it). */
    public const KEPT = ['extra_note'];

    /** Person slots of visit_aids / visit_expenses: key => [table, desktop id, section, fields]. */
    public const SLOTS = [
        'exp_9' => ['visit_expenses', 9, 'health', ['amount', 'frequency']],
        'exp_4' => ['visit_expenses', 4, 'health', ['amount', 'frequency']],
        'exp_5' => ['visit_expenses', 5, 'health', ['amount', 'frequency']],
        'exp_24' => ['visit_expenses', 24, 'health', ['amount', 'frequency']],
        'aid_21' => ['visit_aids', 21, 'health', ['aid_source_id', 'amount', 'aid_period_id']],
        'aid_1' => ['visit_aids', 1, 'health', ['is_received', 'aid_source_id', 'amount', 'aid_period_id']],
        'aid_13' => ['visit_aids', 13, 'health', ['is_received', 'aid_source_id', 'amount', 'aid_period_id']],
        'aid_6' => ['visit_aids', 6, 'health', ['is_received', 'aid_source_id', 'amount', 'aid_period_id']],
        'aid_8' => ['visit_aids', 8, 'health', ['is_received', 'aid_source_id', 'amount', 'aid_period_id']],
        'aid_10' => ['visit_aids', 10, 'military', ['is_received', 'aid_source_id', 'amount', 'aid_period_id']],
        'exp_8' => ['visit_expenses', 8, 'education', ['amount', 'frequency']],
        'exp_2' => ['visit_expenses', 2, 'education', ['amount', 'frequency']],
        'aid_2' => ['visit_aids', 2, 'education', ['aid_source_id', 'amount', 'aid_period_id']],
        'aid_23' => ['visit_aids', 23, 'education', ['aid_source_id', 'amount', 'aid_period_id']],
    ];

    /** Aid / expense rows of each work or micro-project row. */
    public const ROW_SLOTS = [
        'work' => [
            'exp_6' => ['visit_expenses', 6, ['amount', 'frequency']],
            'exp_7' => ['visit_expenses', 7, ['is_used', 'quantity', 'amount']],
            'exp_15' => ['visit_expenses', 15, ['is_used', 'amount', 'frequency']],
            'exp_16' => ['visit_expenses', 16, ['is_used', 'amount', 'frequency']],
            'exp_17' => ['visit_expenses', 17, ['is_used', 'amount', 'frequency']],
            'exp_23' => ['visit_expenses', 23, ['is_used', 'amount', 'frequency']],
        ],
        'microprojects' => [
            'aid_5_mp' => ['visit_aids', 5, ['aid_source_id', 'amount', 'aid_period_id']],
            'aid_17_mp' => ['visit_aids', 17, ['aid_source_id', 'amount', 'aid_period_id']],
            'aid_22_mp' => ['visit_aids', 22, ['aid_source_id', 'amount', 'aid_period_id']],
            'exp_12_mp' => ['visit_expenses', 12, ['amount', 'frequency']],
        ],
    ];

    /** Rows of a person on a visit: grid => [table, columns, link column of its aid/expense rows, context]. */
    public const GRIDS = [
        'diseases' => ['person_visit_diseases', ['disease_id' => 'list:diseases', 'severity' => 'severity', 'is_recovered' => 'bool', 'note' => 'text:255'], null, null],
        'work' => ['person_work_records', ['work_kind_id' => 'list:work_kinds', 'work_position_id' => 'list:work_positions', 'work_sector_id' => 'list:work_sectors',
            'employment_type_id' => 'list:employment_types', 'experience_level_id' => 'list:experience_levels', 'work_place_id' => 'list:work_places',
            'monthly_wage' => 'money', 'business_name' => 'text:150', 'note' => 'text:65000'], 'work_record_id', 'work'],
        'microprojects' => ['person_microproject_records', ['fund_year' => 'year'], 'microproject_record_id', 'microproject'],
    ];

    public const SEVERITY = ['mild', 'moderate', 'severe', 'complete'];

    /** A "no" clears these answers. */
    private const FOLLOW = ['receives_medicine_aid' => ['aid_21'], 'is_student' => ['exp_8', 'exp_2', 'aid_2', 'aid_23']];

    public function __construct(private VisitService $visits, private FamilySurvey $family, private AccountAuditTrail $audit) {}

    private function type(int $center, string $table, int $legacy): ?int
    {
        return $table === 'visit_aids' ? $this->legacyType($center, 'aid', $legacy, 'aid_types') : $this->legacyType($center, 'expenses', $legacy, 'expense_types');
    }

    private function typeColumn(string $table): string
    {
        return $table === 'visit_aids' ? 'aid_type_id' : 'expense_type_id';
    }

    /** Family members at the visit (current members, plus anyone who already has answers on it), with whether they have answers. */
    public function people(Account $actor, int $center, int $visitId): array
    {
        $visit = $this->visits->find($actor, $center, $visitId);
        $answered = DB::table('person_visit_records')->where('center_id', $center)->where('visit_id', $visitId)->whereNull('deleted_at')->pluck('person_id')->map(fn ($id) => (int) $id)->all();
        $ids = DB::table('family_members')->where('center_id', $center)->where('family_id', $visit->family_id)->whereNull('deleted_at')->whereNull('left_on')
            ->pluck('person_id')->map(fn ($id) => (int) $id)->merge($answered)->unique()->all();
        $ar = app()->getLocale() === 'ar';

        return DB::table('people as p')->leftJoin('family_members as m', fn ($j) => $j->on('m.person_id', '=', 'p.id')->where('m.family_id', $visit->family_id)->whereNull('m.deleted_at'))
            ->leftJoin('relations as r', 'r.id', '=', 'm.relation_id')->where('p.center_id', $center)->whereIn('p.id', $ids ?: [0])->whereNull('p.deleted_at')
            ->orderByDesc('m.is_receiver')->orderBy('r.sort_order')->orderBy('p.birth_date')->orderBy('p.id')
            ->get(['p.id', 'p.first_name', 'p.father_name', 'p.last_name', 'p.first_name_en', 'p.last_name_en', 'p.sex', 'p.birth_date', 'r.name_ar as rel_ar', 'r.name_en as rel_en'])
            ->unique('id')->map(fn ($p) => ['id' => (int) $p->id, 'sex' => $p->sex, 'birth' => $p->birth_date, 'answered' => in_array((int) $p->id, $answered, true),
                'name' => $ar || ! $p->first_name_en ? trim($p->first_name.' '.$p->father_name.' '.$p->last_name) : trim($p->first_name_en.' '.$p->last_name_en),
                'relation' => $ar ? $p->rel_ar : ($p->rel_en ?: $p->rel_ar)])->values()->all();
    }

    private function person(Account $actor, int $center, int $visitId, int $personId): void
    {
        abort_unless(in_array($personId, array_column($this->people($actor, $center, $visitId), 'id'), true), 404);
    }

    /** Stored answers of one person on one visit. */
    public function load(Account $actor, int $center, int $visitId, int $personId): array
    {
        $visit = $this->visits->find($actor, $center, $visitId);
        $this->person($actor, $center, $visitId, $personId);
        $record = DB::table('person_visit_records')->where('center_id', $center)->where('visit_id', $visitId)->where('person_id', $personId)->first();
        $slots = [];
        foreach (self::SLOTS as $key => [$table, $legacy, , $fields]) {
            $slots[$key] = $this->slot($center, $visitId, $personId, $table, 'person', $legacy, $fields, null, null);
        }
        $grids = [];
        foreach (self::GRIDS as $grid => [$table, $columns, $link, $context]) {
            $grids[$grid] = DB::table($table)->where('center_id', $center)->where('visit_id', $visitId)->where('person_id', $personId)->whereNull('deleted_at')->orderBy('id')
                ->get(['id', ...array_keys($columns)])->map(function ($r) use ($grid, $center, $visitId, $personId, $link, $context) {
                    $row = (array) $r;
                    foreach (self::ROW_SLOTS[$grid] ?? [] as $key => [$table, $legacy, $fields]) {
                        $row['x'][$key] = $this->slot($center, $visitId, $personId, $table, $context, $legacy, $fields, $link, (int) $r->id);
                    }

                    return $row;
                })->all();
        }
        $needs = $record && $record->deleted_at === null ? DB::table('person_visit_needs')->where('person_visit_record_id', $record->id)->whereNull('deleted_at')->pluck('need_type_id')->map(fn ($id) => (int) $id)->all() : [];

        return ['visit' => (array) $visit, 'record' => $record && $record->deleted_at === null ? (array) $record : null, 'record_id' => $record?->id,
            'slots' => $slots, 'grids' => $grids, 'needs' => $needs];
    }

    private function slot(int $center, int $visitId, int $personId, string $table, string $context, int $legacy, array $fields, ?string $link, ?int $linkId): ?array
    {
        $type = $this->type($center, $table, $legacy);
        if ($type === null) {
            return null;
        }
        $row = DB::table($table)->where('center_id', $center)->where('visit_id', $visitId)->where('person_id', $personId)->where('context', $context)
            ->where($this->typeColumn($table), $type)->whereNull('deleted_at')
            ->when($link, fn ($q) => $q->where($link, $linkId))->orderBy('id')->first();

        return $row ? array_intersect_key((array) $row, array_flip(['id', ...$fields])) : null;
    }

    public function answered(array $data): bool
    {
        return $data['record'] !== null || array_filter($data['slots']) !== [] || array_filter($data['grids']) !== [];
    }

    /** The form shape: every value a string; ids dropped when copying. */
    public function form(array $data, bool $withIds = true): array
    {
        $form = ['r' => [], 's' => [], 'needs' => [], 'grids' => []];
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $column => $kind) {
                $form['r'][$column] = $this->text($data['record'][$column] ?? null, $kind);
            }
        }
        foreach (self::SLOTS as $key => [, , , $fields]) {
            $form['s'][$key] = $this->slotForm($data['slots'][$key] ?? null, $fields);
        }
        foreach (DB::table('need_types')->pluck('id') as $id) {
            $form['needs'][(string) $id] = in_array((int) $id, $data['needs'], true);
        }
        foreach (self::GRIDS as $grid => [, $columns]) {
            $form['grids'][$grid] = array_map(function ($row) use ($grid, $columns, $withIds) {
                $out = ['id' => $withIds ? (string) $row['id'] : ''];
                foreach ($columns as $column => $kind) {
                    $out[$column] = $this->text($row[$column] ?? null, $kind);
                }
                foreach (self::ROW_SLOTS[$grid] ?? [] as $key => [, , $fields]) {
                    $out['x'][$key] = $this->slotForm($row['x'][$key] ?? null, $fields);
                }

                return $out;
            }, $data['grids'][$grid]);
        }

        return $form;
    }

    private function slotForm(?array $row, array $fields): array
    {
        $out = [];
        foreach ($fields as $field) {
            $out[$field] = $this->text($row[$field] ?? null, in_array($field, ['is_received', 'is_used'], true) ? 'bool' : 'x');
        }

        return $out;
    }

    /** The answers of a member on a visit that is not recorded yet, in the shape of load(). */
    public static function blank(): array
    {
        return ['record' => null, 'record_id' => null, 'slots' => array_fill_keys(array_keys(self::SLOTS), null), 'grids' => array_fill_keys(array_keys(self::GRIDS), []), 'needs' => []];
    }

    /** An empty grid row of the form. */
    public function blankRow(string $grid): array
    {
        $row = ['id' => ''] + array_fill_keys(array_keys(self::GRIDS[$grid][1]), '');
        foreach (self::ROW_SLOTS[$grid] ?? [] as $key => [, , $fields]) {
            $row['x'][$key] = array_fill_keys($fields, '');
        }

        return $row;
    }

    /** The latest earlier visit where this person has answers. */
    public function previous(int $center, object $visit, int $personId): ?object
    {
        $date = $visit->visited_on ?? $visit->scheduled_on;

        return DB::table('visits as v')->join('person_visit_records as r', 'r.visit_id', '=', 'v.id')->where('v.center_id', $center)->where('r.person_id', $personId)
            ->where('v.id', '!=', $visit->id)->whereNull('v.deleted_at')->whereNull('r.deleted_at')
            ->when($date, fn ($q) => $q->whereRaw('(COALESCE(v.visited_on, v.scheduled_on) < ? OR (COALESCE(v.visited_on, v.scheduled_on) = ? AND v.id < ?))', [$date, $date, $visit->id]))
            ->orderByRaw('COALESCE(v.visited_on, v.scheduled_on) DESC')->orderByDesc('v.id')->first(['v.id', 'v.name', 'v.visited_on', 'v.scheduled_on']);
    }

    public function save(Account $actor, int $center, int $visitId, int $personId, array $form, ?int $copiedFrom = null): int
    {
        return DB::transaction(function () use ($actor, $center, $visitId, $personId, $form, $copiedFrom) {
            $visit = $this->visits->find($actor, $center, $visitId, 'visits.manage', true);
            abort_unless($this->family->editable($actor, $center, $visit), 403);
            $current = $this->load($actor, $center, $visitId, $personId);
            [$record, $slots, $needs, $grids] = $this->clean($current, $form);
            $now = now();
            $stamp = ['updated_by' => $actor->id, 'updated_at' => $now];
            $new = ['center_id' => $center, 'visit_id' => $visitId, 'person_id' => $personId, 'created_by' => $actor->id, 'created_at' => $now] + $stamp;
            $changes = [];

            // The record row (restored if it was soft-deleted: one row per visit and person).
            $before = $current['record'] ?? [];
            $diff = array_filter($record, fn ($v, $k) => ! $this->same($before[$k] ?? null, $v), ARRAY_FILTER_USE_BOTH);
            $recordId = $current['record_id'];
            $needsChanged = array_filter($needs, fn ($on, $id) => $on !== in_array($id, $current['needs'], true), ARRAY_FILTER_USE_BOTH) !== [];
            foreach ($diff as $k => $v) {
                $changes[] = ['field' => $k, 'from' => $before[$k] ?? null, 'to' => $v];
            }
            if ($recordId === null && ($diff || $needsChanged)) {
                $recordId = DB::table('person_visit_records')->insertGetId($record + $new);
            } elseif ($recordId !== null && $current['record'] === null && ($diff || $needsChanged)) {
                DB::table('person_visit_records')->where('id', $recordId)->update($record + ['deleted_at' => null] + $stamp);
            } elseif ($diff) {
                DB::table('person_visit_records')->where('id', $recordId)->update($diff + $stamp);
            }

            if ($recordId !== null) {
                foreach ($needs as $id => $on) {
                    $was = in_array($id, $current['needs'], true);
                    if ($on === $was) {
                        continue;
                    }
                    $row = DB::table('person_visit_needs')->where('person_visit_record_id', $recordId)->where('need_type_id', $id)->first(['id']);
                    if ($on) {
                        $row ? DB::table('person_visit_needs')->where('id', $row->id)->update(['deleted_at' => null] + $stamp)
                            : DB::table('person_visit_needs')->insert(['center_id' => $center, 'person_visit_record_id' => $recordId, 'need_type_id' => $id, 'created_by' => $actor->id, 'created_at' => $now] + $stamp);
                    } else {
                        DB::table('person_visit_needs')->where('id', $row->id)->update(['deleted_at' => $now] + $stamp);
                    }
                    $changes[] = ['field' => 'need', 'need_type_id' => $id, 'to' => $on];
                }
            }

            foreach ($slots as $key => $values) {
                [$table, $legacy] = self::SLOTS[$key];
                $this->writeSlot($center, $table, 'person', $legacy, $current['slots'][$key], $values, $new, $stamp, $key, $changes);
            }

            foreach ($grids as $grid => $rows) {
                [$table, , $link, $context] = self::GRIDS[$grid];
                $old = collect($current['grids'][$grid])->keyBy('id');
                $kept = [];
                foreach ($rows as $values) {
                    $id = $values['id'];
                    $extra = $values['x'] ?? [];
                    unset($values['id'], $values['x']);
                    if ($id !== null) {
                        $kept[] = $id;
                        if ($d = array_filter($values, fn ($v, $k) => ! $this->same($old[$id][$k] ?? null, $v), ARRAY_FILTER_USE_BOTH)) {
                            DB::table($table)->where('id', $id)->update($d + $stamp);
                            $changes[] = ['field' => $grid, 'row' => $id, 'to' => $d];
                        }
                    } else {
                        $id = DB::table($table)->insertGetId($values + $new);
                        $changes[] = ['field' => $grid, 'row' => $id, 'added' => true];
                    }
                    foreach ($extra as $key => $slotValues) {
                        [$slotTable, $legacy] = self::ROW_SLOTS[$grid][$key];
                        $this->writeSlot($center, $slotTable, $context, $legacy, $old[$id]['x'][$key] ?? null, $slotValues, $new + [$link => $id], $stamp, "{$grid}.{$id}.{$key}", $changes);
                    }
                }
                foreach ($old->keys()->diff($kept) as $id) {
                    DB::table($table)->where('id', $id)->update(['deleted_at' => $now] + $stamp);
                    if ($link) {
                        foreach (array_unique(array_column(self::ROW_SLOTS[$grid], 0)) as $slotTable) {
                            DB::table($slotTable)->where($link, $id)->whereNull('deleted_at')->update(['deleted_at' => $now] + $stamp);
                        }
                    }
                    $changes[] = ['field' => $grid, 'row' => $id, 'removed' => true];
                }
            }

            // Slot-only and grid-only answers also need a record for history/copy and the answered indicator.
            if ($changes && ($recordId === null || ($current['record'] === null && ! $diff && ! $needsChanged))) {
                if ($recordId === null) {
                    DB::table('person_visit_records')->insert($record + $new);
                } else {
                    DB::table('person_visit_records')->where('id', $recordId)->update($record + ['deleted_at' => null] + $stamp);
                }
            }

            if ($copiedFrom !== null && $changes) {
                abort_unless(($p = $this->previous($center, $visit, $personId)) && (int) $p->id === $copiedFrom, 422);
                if ($visit->copied_from_visit_id === null) {
                    DB::table('visits')->where('id', $visitId)->update(['copied_from_visit_id' => $copiedFrom] + $stamp);
                }
                $changes[] = ['field' => 'copied_from_visit_id', 'to' => $copiedFrom];
            }
            if ($changes) {
                $this->audit->record($actor->id, 'visits.person_survey_saved', 'succeeded', $center, 'visits', $visitId,
                    [['field' => 'person_id', 'after' => $personId], ...$this->auditChanges($changes)]);
            }

            return count($changes);
        });
    }

    private function writeSlot(int $center, string $table, string $context, int $legacy, ?array $old, array $values, array $new, array $stamp, string $label, array &$changes): void
    {
        $type = $this->type($center, $table, $legacy);
        $empty = array_filter($values, fn ($v) => $v !== null) === [];
        if ($type === null && ! $empty) {
            throw ValidationException::withMessages([$label => __('survey.errors.list')]);
        }
        if ($type === null || ($old === null && $empty)) {
            return;
        }
        if ($old !== null && $empty) {
            DB::table($table)->where('id', $old['id'])->update(['deleted_at' => now()] + $stamp);
            $changes[] = ['field' => $label, 'removed' => true];
        } elseif ($old === null) {
            DB::table($table)->insert($values + $new + ['context' => $context, $this->typeColumn($table) => $type]);
            $changes[] = ['field' => $label, 'to' => $values];
        } elseif ($d = array_filter($values, fn ($v, $k) => ! $this->same($old[$k] ?? null, $v), ARRAY_FILTER_USE_BOTH)) {
            DB::table($table)->where('id', $old['id'])->update($d + $stamp);
            $changes[] = ['field' => $label, 'to' => $d];
        }
    }

    /** The question behind a path of the form (r.has_work, s.exp_9.amount, needs.3, grids.work.0.x.exp_6.amount). */
    public static function label(string $path): string
    {
        $p = explode('.', $path);
        $field = fn (string $f) => __((in_array($f, ['is_used', 'quantity'], true) ? 'survey.person.fields.' : 'survey.fields.').$f);
        if ($p[0] === 'needs') {
            $need = DB::table('need_types')->where('id', (int) $p[1])->first(['name_ar', 'name_en']);

            return __('survey.person.sections.needs').' · '.(app()->getLocale() === 'ar' ? $need?->name_ar : ($need?->name_en ?: $need?->name_ar));
        }
        if ($p[0] === 'grids') {
            $row = __('survey.person.grids.'.$p[1]).' '.((int) $p[2] + 1);

            return $row.match (true) {
                ! isset($p[3]) => '', $p[3] === 'x' => ' · '.__('survey.person.slots.'.$p[4]).' · '.$field($p[5]), default => ' · '.__('survey.person.fields.'.$p[3]),
            };
        }

        return $p[0] === 's' ? __('survey.person.slots.'.$p[1]).' · '.$field($p[2]) : __('survey.person.fields.'.$p[1]);
    }

    private function clean(array $current, array $form): array
    {
        $errors = [];
        $record = [];
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $column => $kind) {
                $record[$column] = $this->value($form['r'][$column] ?? '', $kind, 'r.'.$column, $errors, $current['record'][$column] ?? null);
            }
        }
        $slots = [];
        foreach (self::SLOTS as $key => [, , , $fields]) {
            foreach ($fields as $field) {
                $slots[$key][$field] = $this->value($form['s'][$key][$field] ?? '', $this->slotKind($field), "s.{$key}.{$field}", $errors, $current['slots'][$key][$field] ?? null);
            }
        }
        foreach (self::FOLLOW as $flag => $keys) {
            if ($record[$flag] === false) {
                foreach ($keys as $key) {
                    $slots[$key] = array_map(fn () => null, $slots[$key]);
                }
            }
        }
        $needs = [];
        $valid = DB::table('need_types')->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($form['needs'] ?? [] as $id => $on) {
            abort_unless(ctype_digit((string) $id) && in_array($on, [true, false, 0, 1, '0', '1'], true), 422);
            $on = (bool) $on;
            abort_if($on && ! in_array((int) $id, $valid, true) && ! in_array((int) $id, $current['needs'], true), 422);
            $needs[(int) $id] = $on;
        }
        $grids = [];
        foreach (self::GRIDS as $grid => [, $columns]) {
            $old = collect($current['grids'][$grid])->keyBy('id');
            $grids[$grid] = [];
            $seen = [];
            foreach (array_values($form['grids'][$grid] ?? []) as $i => $row) {
                abort_unless(is_array($row) && (($row['id'] ?? '') === '' || ctype_digit((string) $row['id'])), 422);
                $id = (int) ($row['id'] ?? 0) ?: null;
                abort_if($id !== null && ! $old->has($id), 404);
                abort_if($id !== null && isset($seen[$id]), 422);
                if ($id !== null) {
                    $seen[$id] = true;
                }
                $values = ['id' => $id];
                foreach ($columns as $column => $kind) {
                    $values[$column] = $this->value($row[$column] ?? '', $kind, "grids.{$grid}.{$i}.{$column}", $errors, $old[$id][$column] ?? null);
                }
                foreach (self::ROW_SLOTS[$grid] ?? [] as $key => [, , $fields]) {
                    foreach ($fields as $field) {
                        $values['x'][$key][$field] = $this->value($row['x'][$key][$field] ?? '', $this->slotKind($field), "grids.{$grid}.{$i}.x.{$key}.{$field}", $errors, $old[$id]['x'][$key][$field] ?? null);
                    }
                }
                $filled = array_filter(array_diff_key($values, ['id' => 1, 'x' => 1]), fn ($v) => $v !== null) !== []
                    || array_filter(array_merge(...array_values($values['x'] ?? [[]])), fn ($v) => $v !== null) !== [];
                if ($id === null && ! $filled) {
                    continue;
                }
                if ($grid === 'diseases' && $values['disease_id'] === null && ! isset($errors["grids.diseases.{$i}.disease_id"])) {
                    $errors["grids.diseases.{$i}.disease_id"] = __('survey.errors.disease');
                }
                $grids[$grid][] = $values;
            }
        }
        foreach (['has_disease' => 'diseases', 'has_work' => 'work', 'has_microproject' => 'microprojects'] as $flag => $grid) {
            if ($record[$flag] === false && $grids[$grid] !== []) {
                $errors['r.'.$flag] = __('survey.errors.rows_with_no', ['section' => __('survey.person.grids.'.$grid)]);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [$record, $slots, $needs, $grids];
    }
}
