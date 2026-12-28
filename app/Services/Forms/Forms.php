<?php

namespace App\Services\Forms;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\DataScope;
use App\Support\Filters\Multi;
use App\Support\Text;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The forms a center asks its families (relief, medical, coupon…): their questions, and which question shows after which answer.
 * Reading needs families.view, filling families.manage, building lookups.manage; checked on every call. A question is never hard-deleted,
 * so answers given to it stay readable; once answered, its type is fixed.
 */
final class Forms
{
    public const KINDS = ['relief', 'medical', 'coupon', 'other'];

    public const TARGETS = ['family', 'person'];

    public const TYPES = ['text', 'long_text', 'number', 'date', 'yes_no', 'single', 'multiple'];

    /** Types answered from a list written with the question. */
    public const WITH_OPTIONS = ['single', 'multiple'];

    /** Types another question can depend on. */
    public const CAN_LEAD = ['yes_no', 'single', 'multiple'];

    public const MAX_QUESTIONS = 100;

    public const MAX_OPTIONS = 60;

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    public function authorize(Account $actor, int $center, string $capability = 'families.view'): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    public function canManage(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'families.view') && $this->access->check($actor, $center, 'lookups.manage');
    }

    /** @param array{search?: string, kind?: mixed} $filters */
    public function list(Account $actor, int $center, array $filters = []): Collection
    {
        $this->authorize($actor, $center);
        $kinds = array_values(array_intersect(Multi::clean($filters['kind'] ?? null), self::KINDS));
        $search = Text::line($filters['search'] ?? '');

        return DB::table('forms as f')->where('f.center_id', $center)->whereNull('f.deleted_at')
            ->when($kinds !== [], fn ($q) => $q->whereIn('f.kind', $kinds))
            ->when($search !== '', fn ($q) => $q->where('f.name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->select('f.id', 'f.name', 'f.kind', 'f.target', 'f.description', 'f.is_active')
            ->selectSub(DB::table('form_questions as q')->whereColumn('q.form_id', 'f.id')->whereNull('q.deleted_at')->selectRaw('COUNT(*)'), 'questions')
            ->selectSub(DB::table('form_submissions as s')->whereColumn('s.form_id', 'f.id')->whereNull('s.deleted_at')->selectRaw('COUNT(*)'), 'filled')
            ->orderByDesc('f.is_active')->orderBy('f.kind')->orderBy('f.name')->get();
    }

    /** One form with its live questions, in order. */
    public function find(Account $actor, int $center, int $id): object
    {
        $this->authorize($actor, $center);
        $form = DB::table('forms')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->first();
        abort_if($form === null, 404);
        $form->questions = self::questions([$id]);

        return $form;
    }

    /** @param list<int> $forms @return Collection<int, object> keyed by question id, `options` as a list */
    public static function questions(array $forms, bool $retired = false): Collection
    {
        return DB::table('form_questions')->whereIn('form_id', $forms ?: [0])->when(! $retired, fn ($q) => $q->whereNull('deleted_at'))->orderBy('sort_order')->orderBy('id')->get()
            ->each(function ($q) {
                $q->options = $q->options === null ? [] : (json_decode($q->options, true) ?: []);
            })->keyBy('id');
    }

    /** The answers a question can wait for. @return list<string> */
    public static function choices(string $type, array $options): array
    {
        return $type === 'yes_no' ? ['yes', 'no'] : (in_array($type, self::WITH_OPTIONS, true) ? $options : []);
    }

    /** @return list<string> the lines of the options box, without empty or repeated ones */
    public static function lines(mixed $text): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($l) => Text::line($l), preg_split('/\R/u', is_string($text) ? $text : '') ?: []), fn ($l) => $l !== '')));
    }

    /**
     * @param  array<string, mixed>  $input  name, kind, target, description, is_active, questions[]: uid, id (null = new), label, hint, type, options (text, one per line),
     *                                       is_required, show_if (uid of an earlier question or ''), show_if_value
     */
    public function save(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center);
        $this->authorize($actor, $center, 'lookups.manage');
        $errors = [];
        $name = Text::line($input['name'] ?? null);
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = __('forms.errors.name');
        }
        $description = Text::line($input['description'] ?? null);
        if (mb_strlen($description) > 500) {
            $errors['description'] = __('forms.errors.description');
        }
        foreach (['kind' => self::KINDS, 'target' => self::TARGETS] as $field => $allowed) {
            if (! in_array($input[$field] ?? null, $allowed, true)) {
                $errors[$field] = __('forms.errors.choose');
            }
        }
        $values = ['name' => $name, 'kind' => $input['kind'] ?? null, 'target' => $input['target'] ?? null, 'description' => $description === '' ? null : $description, 'is_active' => (bool) ($input['is_active'] ?? true)];
        $questions = $this->clean(is_array($input['questions'] ?? null) ? array_values($input['questions']) : [], $errors);

        return DB::transaction(function () use ($actor, $center, $id, $errors, $values, $questions) {
            $before = $id === null ? null : DB::table('forms')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            // The name stays taken after a deletion, like budget and distribution names.
            if ($values['name'] !== '' && DB::table('forms')->where('center_id', $center)->where('name', $values['name'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                $errors['name'] = __('forms.errors.duplicate');
            }
            if ($before && $before->target !== $values['target'] && DataScope::everything(fn () => DB::table('form_submissions')->where('form_id', $id)->exists())) {
                $errors['target'] = __('forms.errors.target_fixed');
            }
            $existing = $id === null ? collect() : self::questions([$id]);
            $answered = $existing->isEmpty() ? [] : DataScope::everything(fn () => DB::table('form_questions as q')->whereIn('q.id', $existing->keys())
                ->whereExists(fn ($e) => $e->selectRaw('1')->from('form_answers as a')->whereColumn('a.form_question_id', 'q.id'))->pluck('q.id')->flip()->all());
            foreach ($questions as $i => $q) {
                if ($q['id'] === null) {
                    continue;
                }
                $old = $existing->get($q['id']);
                abort_if($old === null, 404);
                if (isset($answered[$q['id']]) && $old->type !== $q['type']) {
                    $errors["questions.$i.type"] = __('forms.errors.type_fixed');
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $stamp = ['updated_at' => now(), 'updated_by' => $actor->id];
            $new = $stamp + ['center_id' => $center, 'created_at' => now(), 'created_by' => $actor->id];
            $changes = AccountAuditTrail::changes($before ?? [], $values) ?? [];
            if ($before === null) {
                $id = (int) DB::table('forms')->insertGetId($values + $new);
            } elseif ($changes !== []) {
                DB::table('forms')->where('id', $id)->update($values + $stamp);
            }
            $ids = [];
            foreach ($questions as $i => $q) {
                $row = ['label' => $q['label'], 'hint' => $q['hint'], 'type' => $q['type'], 'options' => $q['options'] === [] ? null : json_encode($q['options'], JSON_UNESCAPED_UNICODE),
                    'is_required' => $q['is_required'], 'sort_order' => $i + 1, 'show_if_question_id' => $q['show_if'] === null ? null : $ids[$q['show_if']], 'show_if_value' => $q['show_if_value']];
                if ($q['id'] === null) {
                    $ids[$q['uid']] = (int) DB::table('form_questions')->insertGetId($row + ['form_id' => $id] + $new);
                    $changes[] = ['field' => 'question.added', 'after' => $q['label']];

                    continue;
                }
                $ids[$q['uid']] = $q['id'];
                $old = clone $existing->get($q['id']);
                $old->options = $old->options === [] ? null : json_encode($old->options, JSON_UNESCAPED_UNICODE);
                $diff = AccountAuditTrail::changes($old, $row);
                if ($diff !== null) {
                    DB::table('form_questions')->where('id', $q['id'])->update($row + $stamp);
                    foreach ($diff as $d) {
                        $changes[] = ['field' => 'question'.$q['id'].'.'.$d['field']] + $d;
                    }
                }
            }
            foreach ($existing->whereNotIn('id', array_filter(array_column($questions, 'id'))) as $gone) {
                DB::table('form_questions')->where('id', $gone->id)->update(['deleted_at' => now()] + $stamp);
                $changes[] = ['field' => 'question.removed', 'before' => $gone->label];
            }
            if ($changes !== []) {
                $this->audit->record($actor->id, $before ? 'forms.updated' : 'forms.created', 'succeeded', $center, 'forms', $id, $changes);
            }

            return $id;
        });
    }

    /** @return list<array<string, mixed>> the questions as they will be stored; `show_if` is the uid of an earlier one */
    private function clean(array $input, array &$errors): array
    {
        if ($input === [] || count($input) > self::MAX_QUESTIONS) {
            $errors['questions'] = __($input === [] ? 'forms.errors.no_questions' : 'forms.errors.too_many', ['max' => self::MAX_QUESTIONS]);

            return [];
        }
        $out = [];
        $seen = [];
        foreach ($input as $i => $q) {
            $q = is_array($q) ? $q : [];
            $label = Text::line($q['label'] ?? null);
            $hint = Text::line($q['hint'] ?? null);
            $type = $q['type'] ?? null;
            if ($label === '' || mb_strlen($label) > 200) {
                $errors["questions.$i.label"] = __('forms.errors.label');
            }
            if (mb_strlen($hint) > 300) {
                $errors["questions.$i.hint"] = __('forms.errors.hint');
            }
            if (! in_array($type, self::TYPES, true)) {
                $errors["questions.$i.type"] = __('forms.errors.choose');
                $type = 'text';
            }
            $options = in_array($type, self::WITH_OPTIONS, true) ? self::lines($q['options'] ?? null) : [];
            if (in_array($type, self::WITH_OPTIONS, true) && (count($options) < 2 || count($options) > self::MAX_OPTIONS || max(array_map('mb_strlen', $options ?: [''])) > 150)) {
                $errors["questions.$i.options"] = __('forms.errors.options', ['max' => self::MAX_OPTIONS]);
            }
            $uid = is_scalar($q['uid'] ?? null) ? (string) $q['uid'] : 'row'.$i;
            abort_if(isset($seen[$uid]), 422);
            $lead = filled($q['show_if'] ?? null) ? (string) $q['show_if'] : null;
            $value = null;
            if ($lead !== null) {
                $value = Text::line($q['show_if_value'] ?? null);
                if (! isset($seen[$lead])) {
                    $errors["questions.$i.show_if"] = __('forms.errors.show_if');
                } elseif (! in_array($value, $seen[$lead], true)) {
                    $errors["questions.$i.show_if_value"] = __('forms.errors.show_if_value');
                }
            }
            $seen[$uid] = self::choices($type, $options);
            $out[] = ['uid' => $uid, 'id' => filled($q['id'] ?? null) ? (int) $q['id'] : null, 'label' => $label, 'hint' => $hint === '' ? null : $hint, 'type' => $type, 'options' => $options,
                'is_required' => (bool) ($q['is_required'] ?? false), 'show_if' => $lead, 'show_if_value' => $value];
        }

        return $out;
    }

    /** Only a form nobody filled can be deleted; a filled one is switched off instead. */
    public function delete(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center);
        $this->authorize($actor, $center, 'lookups.manage');
        DB::transaction(function () use ($actor, $center, $id) {
            $form = DB::table('forms')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($form === null, 404);
            if (DataScope::everything(fn () => DB::table('form_submissions')->where('form_id', $id)->whereNull('deleted_at')->exists())) {
                throw ValidationException::withMessages(['record' => __('forms.errors.filled')]);
            }
            DB::table('forms')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'forms.deleted', 'succeeded', $center, 'forms', $id, [['field' => 'name', 'before' => $form->name]]);
        });
    }
}
