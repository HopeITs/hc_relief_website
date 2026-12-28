<?php

namespace App\Services\Forms;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Families\FamilyAccess;
use App\Support\Text;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The forms filled for one family (or for one of its members). A question that was not answered has no row, so it reads as "not asked".
 * Reading needs families.view, writing families.manage. Answers of a medical form are named in the audit trail without their values.
 */
final class FamilyForms
{
    public function __construct(private AccountAccess $access, private FamilyAccess $families, private AccountAuditTrail $audit) {}

    public function canFill(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'families.view') && $this->access->check($actor, $center, 'families.manage');
    }

    /** The forms that can be filled now. */
    public function available(Account $actor, int $center): Collection
    {
        $this->families->authorize($actor, $center, 'families.view');

        return DB::table('forms')->where('center_id', $center)->whereNull('deleted_at')->where('is_active', true)->orderBy('kind')->orderBy('name')->get(['id', 'name', 'kind', 'target', 'description']);
    }

    /** @return Collection<int, object> newest first; `answers` is a list of {question, type, values} in the order of the form */
    public function of(Account $actor, int $center, int $family): Collection
    {
        $this->families->find($actor, $center, $family);
        $rows = DB::table('form_submissions as s')->join('forms as f', 'f.id', '=', 's.form_id')->leftJoin('people as p', 'p.id', '=', 's.person_id')
            ->leftJoin('distributions as d', 'd.id', '=', 's.distribution_id')->leftJoin('accounts as a', 'a.id', '=', 's.created_by')
            ->where('s.center_id', $center)->where('s.family_id', $family)->whereNull('s.deleted_at')
            ->orderByDesc('s.filled_on')->orderBy('f.kind')->orderByDesc('s.id')
            ->get(['s.id', 's.form_id', 's.person_id', 's.distribution_id', 's.filled_on', 's.filled_by_name', 'f.name as form_name', 'f.kind', 'f.target', 'd.name as distribution_name', 'a.name as account_name',
                DB::raw("TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) as person_name")]);
        $questions = Forms::questions($rows->pluck('form_id')->unique()->all(), true);
        $answers = DB::table('form_answers')->whereIn('form_submission_id', $rows->pluck('id')->all() ?: [0])->orderBy('id')->get(['form_submission_id', 'form_question_id', 'value'])->groupBy('form_submission_id');
        foreach ($rows as $row) {
            $mine = ($answers[$row->id] ?? collect())->groupBy('form_question_id');
            $row->answers = $questions->where('form_id', $row->form_id)->filter(fn ($q) => isset($mine[$q->id]))
                ->map(fn ($q) => (object) ['id' => (int) $q->id, 'question' => $q->label, 'type' => $q->type, 'values' => $mine[$q->id]->pluck('value')->all()])->values();
        }

        return $rows;
    }

    /** The current members, for a form about one person. */
    public function members(Account $actor, int $center, int $family): Collection
    {
        $this->families->find($actor, $center, $family);

        return DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->where('m.center_id', $center)->where('m.family_id', $family)
            ->whereNull('m.deleted_at')->whereNull('m.left_on')->whereNull('p.deleted_at')->orderByDesc('m.is_receiver')->orderBy('m.id')
            ->get(['p.id', DB::raw("TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) as name")]);
    }

    /** The distributions this family is on a list of; empty without distributions.view. */
    public function distributions(Account $actor, int $center, int $family): Collection
    {
        $this->families->find($actor, $center, $family);
        if (! $this->access->check($actor, $center, 'distributions.view')) {
            return collect();
        }

        return DB::table('distributions as d')->where('d.center_id', $center)->whereNull('d.deleted_at')
            ->whereIn('d.id', fn ($q) => $q->select('dp.distribution_id')->from('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')
                ->where('pl.family_id', $family)->whereNull('pl.deleted_at')->whereNull('dp.deleted_at'))
            ->orderByDesc('d.distributed_on')->orderByDesc('d.id')->get(['d.id', 'd.name']);
    }

    /**
     * The questions that show for these answers: a question that waits for an answer shows once its lead shows and has it.
     *
     * @param  Collection<int, object>  $questions  @param array<int|string, mixed> $answers question id => value or list
     * @return list<int>
     */
    public static function visible(Collection $questions, array $answers): array
    {
        $shown = [];
        foreach ($questions as $q) {
            $lead = $q->show_if_question_id === null ? null : (int) $q->show_if_question_id;
            if ($lead !== null && $questions->has($lead) && (! isset($shown[$lead]) || ! in_array($q->show_if_value, array_map('strval', array_filter((array) ($answers[$lead] ?? []), 'is_scalar')), true))) {
                continue;
            }
            $shown[(int) $q->id] = true;
        }

        return array_keys($shown);
    }

    /** @param array<string, mixed> $input filled_on, filled_by_name, person_id, distribution_id, answers[question id] */
    public function save(Account $actor, int $center, int $family, int $form, ?int $id, array $input): int
    {
        $this->families->authorize($actor, $center, 'families.view');

        return DB::transaction(function () use ($actor, $center, $family, $form, $id, $input) {
            $this->families->find($actor, $center, $family, 'families.manage', true);
            $before = $id === null ? null : DB::table('form_submissions')->where('id', $id)->where('center_id', $center)->where('family_id', $family)->where('form_id', $form)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            $definition = DB::table('forms')->where('id', $form)->where('center_id', $center)->whereNull('deleted_at')->when($before === null, fn ($q) => $q->where('is_active', true))->first();
            abort_if($definition === null, 404);
            $questions = Forms::questions([$form]);
            $stored = $before === null ? collect() : DB::table('form_answers')->where('form_submission_id', $id)->orderBy('id')->get(['form_question_id', 'value'])->groupBy('form_question_id')->map(fn ($g) => $g->pluck('value')->all());

            $errors = [];
            $on = trim((string) ($input['filled_on'] ?? ''));
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $on);
            if ($date === false || $date->format('Y-m-d') !== $on || $on < '2000-01-01' || $on > now()->toDateString()) {
                $errors['filled_on'] = __('forms.errors.filled_on');
            }
            $by = Text::line($input['filled_by_name'] ?? null);
            if (mb_strlen($by) > 100) {
                $errors['filled_by_name'] = __('forms.errors.filled_by');
            }
            $person = $definition->target === 'person' && filled($input['person_id'] ?? null) ? (int) $input['person_id'] : null;
            if ($definition->target === 'person' && ($person === null || ($person !== (int) $before?->person_id && ! $this->members($actor, $center, $family)->contains('id', $person)))) {
                $errors['person_id'] = __('forms.errors.person');
            }
            $distribution = filled($input['distribution_id'] ?? null) ? (int) $input['distribution_id'] : null;
            if ($distribution !== null && $distribution !== (int) $before?->distribution_id && ! $this->distributions($actor, $center, $family)->contains('id', $distribution)) {
                $errors['distribution_id'] = __('forms.errors.distribution');
            }

            $given = is_array($input['answers'] ?? null) ? $input['answers'] : [];
            $clean = [];
            foreach (self::visible($questions, $given) as $qid) {
                $clean[$qid] = $this->answer($questions[$qid], $given[$qid] ?? null, $stored[$qid] ?? [], $errors);
            }
            if ($errors === [] && array_filter($clean) === []) {
                $errors['answers'] = __('forms.errors.empty');
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $values = ['person_id' => $person, 'distribution_id' => $distribution, 'filled_on' => $on, 'filled_by_name' => $by === '' ? null : $by];
            $changes = AccountAuditTrail::changes($before ?? [], $values) ?? [];
            $write = [];
            // A question that no longer shows loses its answer; one retired from the form keeps it.
            foreach ($questions as $qid => $q) {
                $old = $stored[$qid] ?? [];
                $new = $clean[$qid] ?? [];
                if ($old !== $new) {
                    $write[$qid] = $new;
                    $changes[] = ['field' => 'answer.q'.$qid] + ($definition->kind === 'medical' ? ['hidden' => true] : ['before' => implode('، ', $old), 'after' => implode('، ', $new)]);
                }
            }
            if ($before !== null && $changes === []) {
                return $id;
            }
            $stamp = ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($before === null) {
                $id = (int) DB::table('form_submissions')->insertGetId($values + $stamp + ['center_id' => $center, 'form_id' => $form, 'family_id' => $family, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('form_submissions')->where('id', $id)->update($values + $stamp);
                DB::table('form_answers')->where('form_submission_id', $id)->whereIn('form_question_id', array_keys($write) ?: [0])->delete();
            }
            $rows = [];
            foreach ($write as $qid => $list) {
                foreach ($list as $value) {
                    $rows[] = ['center_id' => $center, 'form_submission_id' => $id, 'form_question_id' => $qid, 'value' => $value, 'created_at' => now(), 'updated_at' => now()];
                }
            }
            DB::table('form_answers')->insert($rows);
            $this->audit->record($actor->id, $before ? 'forms.answers_updated' : 'forms.filled', 'succeeded', $center, 'form_submissions', $id,
                [['field' => 'form', 'after' => $definition->name], ['field' => 'family_id', 'after' => $family], ...$changes]);

            return $id;
        });
    }

    /** @param list<string> $stored what the form holds now: a choice since taken off the list stays valid there @return list<string> */
    private function answer(object $q, mixed $value, array $stored, array &$errors): array
    {
        $key = 'answers.'.$q->id;
        $list = $q->type === 'multiple' ? array_values(array_filter((array) $value, 'is_scalar')) : (is_scalar($value) ? [$value] : []);
        $list = array_values(array_unique(array_filter(array_map(fn ($v) => $q->type === 'long_text' ? trim((string) $v) : Text::line((string) $v), $list), fn ($v) => $v !== '')));
        if ($list === []) {
            if ($q->is_required) {
                $errors[$key] = __('forms.errors.required');
            }

            return [];
        }
        $one = $list[0];
        $problem = match ($q->type) {
            'text' => mb_strlen($one) > 500 ? 'too_long' : null,
            'long_text' => mb_strlen($one) > 5000 ? 'too_long' : null,
            'number' => preg_match('/\A-?\d{1,12}(\.\d{1,2})?\z/', $one) === 1 ? null : 'number',
            'date' => ($d = \DateTimeImmutable::createFromFormat('!Y-m-d', $one)) !== false && $d->format('Y-m-d') === $one ? null : 'date',
            default => array_diff($list, Forms::choices($q->type, $q->options), $stored) === [] ? null : 'choose',
        };
        if ($problem !== null) {
            $errors[$key] = __('forms.errors.'.$problem);

            return [];
        }

        return $list;
    }

    public function delete(Account $actor, int $center, int $family, int $id): void
    {
        DB::transaction(function () use ($actor, $center, $family, $id) {
            $this->families->find($actor, $center, $family, 'families.manage', true);
            $row = DB::table('form_submissions as s')->join('forms as f', 'f.id', '=', 's.form_id')->where('s.id', $id)->where('s.center_id', $center)->where('s.family_id', $family)->whereNull('s.deleted_at')->first(['s.id', 'f.name']);
            abort_if($row === null, 404);
            DB::table('form_submissions')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'forms.answers_deleted', 'succeeded', $center, 'form_submissions', $id, [['field' => 'form', 'before' => $row->name], ['field' => 'family_id', 'before' => $family]]);
        });
    }

    /** An answer as people read it. */
    public static function text(string $type, string $value): string
    {
        return $type === 'yes_no' && in_array($value, ['yes', 'no'], true) ? __('tables.'.$value) : $value;
    }
}
