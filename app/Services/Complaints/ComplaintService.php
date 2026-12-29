<?php

namespace App\Services\Complaints;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Eligibility\EligibilityEvaluator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * T23: complaints of families. A complaint has a status (new, under review, closed), a decision on whether the family is within the
 * criteria (not studied, yes, no) that starts from the EligibilityEvaluator's suggestion and is set by staff, an optional priority, an
 * assignee, an outcome ("benefited after the complaint") and a timeline of updates (complaint_updates).
 *
 * Rules:
 *  - view needs complaints.view, every change complaints.manage, both in the complaint's center; the family must be in that center.
 *  - transitions: new -> under review | closed, under review -> closed, closed -> under review (reopening). Closing needs a note (the
 *    documented decision) and a studied "within criteria" answer; closing records resolved_at and resolved_by, reopening clears them.
 *  - a closed complaint is read-only except for reopening.
 *  - the assignee must be an active account holding complaints.manage in the center.
 *  - an open complaint may carry a follow-up date (follow_up_on), not before the day it was received; it is shown as late once passed.
 *  - every change writes a timeline row and an audit event, and runs in one transaction with the row locked.
 * System lines of the timeline are stored as `sys:<what>:<value>` and translated when shown, so they follow the reader's language.
 */
final class ComplaintService
{
    public const STATUSES = ['new', 'under_review', 'closed'];

    public const WITHIN = ['not_studied', 'yes', 'no'];

    private const TRANSITIONS = ['new' => ['under_review', 'closed'], 'under_review' => ['closed'], 'closed' => ['under_review']];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private EligibilityEvaluator $eligibility) {}

    private function authorize(Account $actor, int $center, string $capability): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    public function can(Account $actor, int $center, string $capability = 'complaints.manage'): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, $capability);
    }

    public function find(Account $actor, int $center, int $id, string $capability = 'complaints.view', bool $lock = false): object
    {
        $this->authorize($actor, $center, $capability);
        $query = DB::table('complaints as c')->join('families as f', 'f.id', '=', 'c.family_id')->leftJoin('accounts as a', 'a.id', '=', 'c.assigned_to')
            ->where('c.center_id', $center)->where('c.id', $id)->whereNull('c.deleted_at');
        $row = ($lock ? $query->lockForUpdate() : $query)->first(['c.*', 'f.code as family_code', 'a.name as assignee_name']);
        abort_if($row === null, 404);

        return $row;
    }

    /** What the evaluator suggests for the family; not_studied when there is no active criterion. */
    public function suggest(Account $actor, int $center, int $familyId): string
    {
        $this->authorize($actor, $center, 'complaints.view');
        abort_unless($this->familyExists($center, $familyId), 404);
        if ($this->eligibility->currentYear() === null) {
            return 'not_studied';
        }

        return $this->eligibility->evaluate($actor, $center, [$familyId])[$familyId]['eligible'] ? 'yes' : 'no';
    }

    private function familyExists(int $center, int $familyId): bool
    {
        return DB::table('families')->where('id', $familyId)->where('center_id', $center)->whereNull('deleted_at')->exists();
    }

    /** @return Collection<int, object> accounts that can take a complaint of the center */
    public function assignees(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center, 'complaints.view');

        return DB::table('accounts as a')->join('account_center_capabilities as g', 'g.account_id', '=', 'a.id')
            ->where('g.center_id', $center)->where('g.capability', 'complaints.manage')->whereNull('g.revoked_at')->where('a.is_active', true)
            ->orderBy('a.name')->get(['a.id', 'a.name']);
    }

    private function validate(array $input, bool $creating): array
    {
        $rules = [
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:5000'],
            'is_priority' => ['boolean'],
            'within_criteria' => ['nullable', 'in:'.implode(',', self::WITHIN)],
            'outcome' => ['nullable', 'string', 'max:255'],
        ] + ($creating ? ['follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:received_on', 'before:2100-01-01']] : []);
        $data = Validator::make($input, $rules, ['follow_up_on.*' => __('complaints.error_follow_up')], [
            'received_on' => __('complaints.received_on'), 'description' => __('complaints.description'), 'outcome' => __('complaints.outcome'),
        ])->validate();
        if ($creating) {
            $data['follow_up_on'] = $data['follow_up_on'] ?? null ?: null;
        }
        $data['is_priority'] = (bool) ($data['is_priority'] ?? false);
        $data['description'] = trim($data['description']);
        $data['outcome'] = isset($data['outcome']) && trim($data['outcome']) !== '' ? trim($data['outcome']) : null;

        return $data;
    }

    private function timeline(int $center, int $complaint, ?int $actor, string $note, ?string $status = null): void
    {
        DB::table('complaint_updates')->insert(['center_id' => $center, 'complaint_id' => $complaint, 'note' => $note, 'status' => $status, 'account_id' => $actor,
            'occurred_at' => now(), 'created_by' => $actor, 'updated_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param array{family_id: int, received_on?: string, description?: string, is_priority?: bool, within_criteria?: ?string, outcome?: ?string, assigned_to?: ?int} $input */
    public function create(Account $actor, int $center, array $input): int
    {
        $this->authorize($actor, $center, 'complaints.manage');
        $family = (int) ($input['family_id'] ?? 0);
        abort_unless($this->familyExists($center, $family), 404);
        $data = $this->validate($input, true);
        $data['within_criteria'] ??= $this->suggest($actor, $center, $family);
        $assignee = $this->assignee($actor, $center, $input['assigned_to'] ?? null);

        return DB::transaction(function () use ($actor, $center, $family, $data, $assignee) {
            $id = (int) DB::table('complaints')->insertGetId($data + ['center_id' => $center, 'family_id' => $family, 'status' => 'new', 'assigned_to' => $assignee,
                'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->timeline($center, $id, $actor->id, 'sys:created', 'new');
            $assignee && $this->timeline($center, $id, $actor->id, 'sys:assigned:'.DB::table('accounts')->where('id', $assignee)->value('name'));
            $this->audit->record($actor->id, 'complaints.created', 'succeeded', $center, 'complaints', $id, AccountAuditTrail::changes([], ['family_id' => $family, 'status' => 'new', 'within_criteria' => $data['within_criteria'], 'is_priority' => $data['is_priority'], 'follow_up_on' => $data['follow_up_on']]));

            return $id;
        });
    }

    /** @param array<string, mixed> $input */
    public function update(Account $actor, int $center, int $id, array $input): void
    {
        $this->authorize($actor, $center, 'complaints.manage');
        $data = $this->validate($input, false);
        DB::transaction(function () use ($actor, $center, $id, $data) {
            $row = $this->find($actor, $center, $id, 'complaints.manage', lock: true);
            abort_if($row->status === 'closed', 422);
            $data['within_criteria'] ??= $row->within_criteria;
            DB::table('complaints')->where('id', $id)->update($data + ['updated_by' => $actor->id, 'updated_at' => now()]);
            if ($data['within_criteria'] !== $row->within_criteria) {
                $this->timeline($center, $id, $actor->id, 'sys:within:'.$data['within_criteria']);
            }
            $this->audit->record($actor->id, 'complaints.updated', 'succeeded', $center, 'complaints', $id, AccountAuditTrail::changes($row, $data));
        });
    }

    public function transition(Account $actor, int $center, int $id, string $status, string $note): void
    {
        $this->authorize($actor, $center, 'complaints.manage');
        $note = trim($note);
        abort_unless(in_array($status, self::STATUSES, true), 422);
        DB::transaction(function () use ($actor, $center, $id, $status, $note) {
            $row = $this->find($actor, $center, $id, 'complaints.manage', lock: true);
            abort_unless(in_array($status, self::TRANSITIONS[$row->status], true), 422);
            $errors = [];
            if ($status === 'closed' && $note === '') {
                $errors['note'] = __('complaints.error_close_note');
            }
            if ($status === 'closed' && $row->within_criteria === 'not_studied') {
                $errors['within_criteria'] = __('complaints.error_close_studied');
            }
            if ($status === 'under_review' && $row->status === 'closed' && $note === '') {
                $errors['note'] = __('complaints.error_reopen_note');
            }
            if (mb_strlen($note) > 2000) {
                $errors['note'] = __('complaints.error_note');
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $closing = $status === 'closed';
            DB::table('complaints')->where('id', $id)->update(['status' => $status, 'resolved_at' => $closing ? now() : null, 'resolved_by' => $closing ? $actor->id : null,
                'updated_by' => $actor->id, 'updated_at' => now()]);
            $this->timeline($center, $id, $actor->id, $note === '' ? 'sys:status' : $note, $status);
            $this->audit->record($actor->id, 'complaints.status_changed', 'succeeded', $center, 'complaints', $id, AccountAuditTrail::changes(['status' => $row->status], ['status' => $status]));
        });
    }

    public function addNote(Account $actor, int $center, int $id, string $note): void
    {
        $this->authorize($actor, $center, 'complaints.manage');
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 2000) {
            throw ValidationException::withMessages(['note' => __('complaints.error_note')]);
        }
        DB::transaction(function () use ($actor, $center, $id, $note) {
            $row = $this->find($actor, $center, $id, 'complaints.manage', lock: true);
            abort_if($row->status === 'closed', 422);
            $this->timeline($center, $id, $actor->id, $note);
            DB::table('complaints')->where('id', $id)->update(['updated_by' => $actor->id, 'updated_at' => now()]);
            $this->audit->record($actor->id, 'complaints.note_added', 'succeeded', $center, 'complaints', $id);
        });
    }

    private function assignee(Account $actor, int $center, mixed $accountId): ?int
    {
        if (blank($accountId)) {
            return null;
        }
        if (! $this->assignees($actor, $center)->contains('id', (int) $accountId)) {
            throw ValidationException::withMessages(['assigned_to' => __('complaints.error_assignee')]);
        }

        return (int) $accountId;
    }

    public function assign(Account $actor, int $center, int $id, mixed $accountId): void
    {
        $this->authorize($actor, $center, 'complaints.manage');
        $assignee = $this->assignee($actor, $center, $accountId);
        DB::transaction(function () use ($actor, $center, $id, $assignee) {
            $row = $this->find($actor, $center, $id, 'complaints.manage', lock: true);
            abort_if($row->status === 'closed', 422);
            if ($row->assigned_to === $assignee) {
                return;
            }
            DB::table('complaints')->where('id', $id)->update(['assigned_to' => $assignee, 'updated_by' => $actor->id, 'updated_at' => now()]);
            $this->timeline($center, $id, $actor->id, $assignee === null ? 'sys:unassigned' : 'sys:assigned:'.DB::table('accounts')->where('id', $assignee)->value('name'));
            $this->audit->record($actor->id, 'complaints.assigned', 'succeeded', $center, 'complaints', $id, AccountAuditTrail::changes(['assigned_to' => $row->assigned_to], ['assigned_to' => $assignee]));
        });
    }

    /** Sets or clears the day to follow the complaint up. */
    public function followUp(Account $actor, int $center, int $id, ?string $date): void
    {
        $this->authorize($actor, $center, 'complaints.manage');
        $date = blank($date) ? null : $date;
        DB::transaction(function () use ($actor, $center, $id, $date) {
            $row = $this->find($actor, $center, $id, 'complaints.manage', lock: true);
            abort_if($row->status === 'closed', 422);
            $day = $date === null ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($date !== null && (! $day || $day->format('Y-m-d') !== $date || $date < (string) $row->received_on || $date >= '2100-01-01')) {
                throw ValidationException::withMessages(['follow_up_on' => __('complaints.error_follow_up')]);
            }
            $changes = AccountAuditTrail::changes(['follow_up_on' => $row->follow_up_on], ['follow_up_on' => $date]);
            if ($changes === null) {
                return;
            }
            DB::table('complaints')->where('id', $id)->update(['follow_up_on' => $date, 'updated_by' => $actor->id, 'updated_at' => now()]);
            $this->audit->record($actor->id, 'complaints.follow_up_set', 'succeeded', $center, 'complaints', $id, $changes);
        });
    }

    /** @return Collection<int, object> the timeline, oldest first */
    public function updates(Account $actor, int $center, int $id): Collection
    {
        $this->find($actor, $center, $id);

        return DB::table('complaint_updates as u')->leftJoin('accounts as a', 'a.id', '=', 'u.account_id')->where('u.center_id', $center)->where('u.complaint_id', $id)->whereNull('u.deleted_at')
            ->orderBy('u.occurred_at')->orderBy('u.id')->get(['u.id', 'u.note', 'u.status', 'u.occurred_at', 'a.name as account_name']);
    }
}
