<?php

namespace App\Services\People;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Services\Entry\DesktopRules;
use App\Support\DataScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes to a person and their place in a family, in the desktop's order: identity, education, then "inside the family" (relation,
 * receiver, status, residence, support) and marital status. Every write and its audit event share one transaction; family rows are locked
 * before the person (ascending id) so add, edit, move and delete never wait on each other in reverse. Nothing is ever hard-deleted:
 * status and marital changes add history rows, a move ends the old membership, and a deletion only archives.
 *
 * Input sections (each optional on update): person, membership, status, marital, educations[1|2].
 */
final class PersonService
{
    public function __construct(private PeopleAccess $access, private PersonData $data, private AccountAuditTrail $audit) {}

    /** Adds a person to a family; returns the person id. */
    public function create(Account $actor, int $center, int $familyId, array $input): int
    {
        $this->access->authorize($actor, $center, 'people.manage');

        return DB::transaction(function () use ($actor, $center, $familyId, $input) {
            $this->access->authorize($actor, $center, 'people.manage');
            $family = $this->access->family($center, $familyId, true);
            $person = $this->data->person(null, $input['person'] ?? []);
            $this->guardNationalNumber($actor, $center, null, $person);
            $membership = $this->data->membership(null, $input['membership'] ?? []);
            $status = $this->data->status(null, $input['status'] ?? [], true);
            $marital = $this->data->marital(null, $input['marital'] ?? []);
            $educations = [];
            foreach ([1, 2] as $position) {
                $educations[$position] = $this->data->education(null, $input['educations'][$position] ?? [], $position);
            }

            $stamp = $this->stamp($actor);
            $id = (int) DB::table('people')->insertGetId($person + ['center_id' => $center, 'is_beneficiary' => false] + $stamp);
            DB::table('family_members')->insert(['center_id' => $center, 'family_id' => $familyId, 'person_id' => $id,
                'relation_id' => $membership['relation_id'] ?? null, 'joined_on' => $membership['joined_on'] ?? now()->toDateString(), 'is_receiver' => false] + $stamp);
            $details = AccountAuditTrail::changes([], $person) ?? [];
            $details[] = ['field' => 'family_code', 'after' => $family->code];
            if ($membership['is_receiver'] ?? false) {
                $details = [...$details, ...$this->makeReceiver($actor, $center, $familyId, $id)];
            }
            $this->insertStatus($actor, $center, $familyId, $id, $status);
            $details = [...$details, ...$this->prefixed('status', AccountAuditTrail::changes([], $status) ?? [])];
            if ($marital['marital_status_id'] !== null) {
                DB::table('person_marital_history')->insert(['center_id' => $center, 'person_id' => $id, 'marital_status_id' => $marital['marital_status_id'],
                    'recorded_on' => now()->toDateString(), 'is_current' => true] + $stamp);
                $details[] = ['field' => 'marital.marital_status_id', 'after' => $marital['marital_status_id']];
            }
            foreach ($educations as $position => $education) {
                $details = [...$details, ...$this->saveEducation($actor, $center, $id, $position, $education)];
            }
            MemberCounts::snapshot($center, $familyId, 'Person added: '.PersonLabels::fullName((object) $person), $actor->id);
            $this->audit->record($actor->id, 'people.created', 'succeeded', $center, 'people', $id, $details);

            return $id;
        });
    }

    /** Partial update: only the sections present in the input change. Membership and status apply to the person's current family. */
    public function update(Account $actor, int $center, int $personId, array $input): void
    {
        $this->access->authorize($actor, $center, 'people.manage');
        DB::transaction(function () use ($actor, $center, $personId, $input) {
            $this->access->authorize($actor, $center, 'people.manage');
            $familyId = $this->currentFamilyId($center, $personId);
            if ($familyId !== null) {
                $this->access->family($center, $familyId, true);
            }
            $before = $this->access->person($actor, $center, $personId, 'people.manage', true);
            abort_if($this->currentFamilyId($center, $personId) !== $familyId, 409);
            $details = [];
            $stamp = $this->stamp($actor);
            unset($stamp['created_by'], $stamp['created_at']);

            if (array_key_exists('person', $input)) {
                $person = $this->data->person($before, $input['person']);
                $this->guardNationalNumber($actor, $center, $personId, $person);
                $changes = AccountAuditTrail::changes($before, $person);
                if ($changes !== null) {
                    DB::table('people')->where('id', $personId)->update($person + $stamp);
                    $details = [...$details, ...$changes];
                }
            }
            if ((array_key_exists('membership', $input) || array_key_exists('status', $input)) && $familyId === null) {
                throw ValidationException::withMessages(['membership' => __('people.no_current_family')]);
            }
            if (array_key_exists('membership', $input)) {
                $member = $this->membership($center, $familyId, $personId, true);
                $membership = $this->data->membership($member, $input['membership']);
                $receiver = $membership['is_receiver'] ?? null;
                unset($membership['is_receiver']);
                $changes = AccountAuditTrail::changes($member, $membership);
                if ($changes !== null) {
                    DB::table('family_members')->where('id', $member->id)->update($membership + $stamp);
                    $details = [...$details, ...$this->prefixed('membership', $changes)];
                }
                if ($receiver === true && ! $member->is_receiver) {
                    $details = [...$details, ...$this->makeReceiver($actor, $center, $familyId, $personId)];
                } elseif ($receiver === false && $member->is_receiver) {
                    DB::table('family_members')->where('id', $member->id)->update(['is_receiver' => false] + $stamp);
                    $details[] = ['field' => 'membership.is_receiver', 'before' => true, 'after' => false];
                }
            }
            if (array_key_exists('status', $input)) {
                $current = $this->currentStatus($familyId, $personId, true);
                $status = $this->data->status($current, $input['status'], $current === null || $current->person_status_id !== null);
                $changes = AccountAuditTrail::changes($current ?? [], $status);
                if ($changes !== null) {
                    $this->insertStatus($actor, $center, $familyId, $personId, $status);
                    $details = [...$details, ...$this->prefixed('status', $changes)];
                }
            }
            if (array_key_exists('marital', $input)) {
                $current = DB::table('person_marital_history')->where('person_id', $personId)->where('is_current', true)->whereNull('deleted_at')->lockForUpdate()->first();
                $marital = $this->data->marital($current, $input['marital']);
                if ($marital['marital_status_id'] !== ($current?->marital_status_id === null ? null : (int) $current->marital_status_id)) {
                    if ($current !== null) {
                        DB::table('person_marital_history')->where('id', $current->id)->update(['is_current' => false] + $stamp);
                    }
                    if ($marital['marital_status_id'] !== null) {
                        DB::table('person_marital_history')->insert(['center_id' => $center, 'person_id' => $personId, 'marital_status_id' => $marital['marital_status_id'],
                            'recorded_on' => now()->toDateString(), 'is_current' => true] + $this->stamp($actor));
                    }
                    $details[] = ['field' => 'marital.marital_status_id', 'before' => $current?->marital_status_id, 'after' => $marital['marital_status_id']];
                }
            }
            if (array_key_exists('educations', $input)) {
                foreach ([1, 2] as $position) {
                    if (array_key_exists($position, $input['educations'])) {
                        $existing = DB::table('person_educations')->where('person_id', $personId)->where('position', $position)->whereNull('deleted_at')->first();
                        $education = $this->data->education($existing, $input['educations'][$position], $position);
                        $details = [...$details, ...$this->saveEducation($actor, $center, $personId, $position, $education)];
                    }
                }
            }
            if ($details === []) {
                return;
            }
            DB::table('people')->where('id', $personId)->update($stamp);
            if ($familyId !== null && collect($details)->contains(fn ($d) => str_starts_with($d['field'], 'status.'))) {
                MemberCounts::snapshot($center, $familyId, 'Person status changed: '.PersonLabels::fullName($before), $actor->id);
            }
            $this->audit->record($actor->id, 'people.updated', 'succeeded', $center, 'people', $personId, $details);
        });
    }

    /**
     * Moves a person to another family of the same center (desktop Move_Person, keeping the history it overwrote): the old membership
     * ends today and stops being the receiver, the old current status is closed, and the person starts in the new family with the given
     * status. Both families get a size snapshot.
     */
    public function move(Account $actor, int $center, int $personId, int $toFamilyId, array $input): void
    {
        $this->access->authorize($actor, $center, 'people.manage');
        DB::transaction(function () use ($actor, $center, $personId, $toFamilyId, $input) {
            $this->access->authorize($actor, $center, 'people.manage');
            $this->access->person($actor, $center, $personId, 'people.manage');
            $fromFamilyId = $this->currentFamilyId($center, $personId);
            if ($fromFamilyId === null) {
                throw ValidationException::withMessages(['family_id' => __('people.no_current_family')]);
            }
            if ($fromFamilyId === $toFamilyId) {
                throw ValidationException::withMessages(['family_id' => __('people.same_family')]);
            }
            $families = [];
            foreach (collect([$fromFamilyId, $toFamilyId])->sort()->values() as $id) {
                $families[$id] = $this->access->family($center, $id, true);
            }
            $person = $this->access->person($actor, $center, $personId, 'people.manage', true);
            abort_if($this->currentFamilyId($center, $personId) !== $fromFamilyId, 409);
            $current = $this->currentStatus($fromFamilyId, $personId, true);
            $status = $this->data->status($current, ['person_status_id' => $input['person_status_id'] ?? null] + (array) ($current ?? []), true);
            $relation = $this->data->membership(null, ['relation_id' => $input['relation_id'] ?? null]);
            $stamp = $this->stamp($actor);
            $update = $stamp;
            unset($update['created_by'], $update['created_at']);
            $today = now()->toDateString();

            $old = $this->membership($center, $fromFamilyId, $personId, true);
            DB::table('family_members')->where('id', $old->id)->update(['left_on' => $today, 'is_receiver' => false] + $update);
            DB::table('person_status_history')->where('family_id', $fromFamilyId)->where('person_id', $personId)->where('is_current', true)
                ->update(['is_current' => false] + $update);

            $existing = DB::table('family_members')->where('family_id', $toFamilyId)->where('person_id', $personId)->lockForUpdate()->first();
            $member = ['relation_id' => $relation['relation_id'] ?? null, 'joined_on' => $today, 'left_on' => null, 'is_receiver' => false, 'deleted_at' => null];
            if ($existing !== null) {
                DB::table('family_members')->where('id', $existing->id)->update($member + $update);
            } else {
                DB::table('family_members')->insert($member + ['center_id' => $center, 'family_id' => $toFamilyId, 'person_id' => $personId] + $stamp);
            }
            $this->insertStatus($actor, $center, $toFamilyId, $personId, $status, __('people.moved_from', ['code' => $families[$fromFamilyId]->code], 'ar'));
            $name = PersonLabels::fullName($person);
            MemberCounts::snapshot($center, $fromFamilyId, 'Person moved: '.$name.' to family '.$families[$toFamilyId]->code, $actor->id);
            MemberCounts::snapshot($center, $toFamilyId, 'Person moved: '.$name.' from family '.$families[$fromFamilyId]->code, $actor->id);
            DB::table('people')->where('id', $personId)->update($update);
            $this->audit->record($actor->id, 'people.moved', 'succeeded', $center, 'people', $personId, [
                ['field' => 'family_code', 'before' => $families[$fromFamilyId]->code, 'after' => $families[$toFamilyId]->code],
                ['field' => 'membership.was_receiver', 'after' => (bool) $old->is_receiver],
                ['field' => 'status.person_status_id', 'before' => $current?->person_status_id, 'after' => $status['person_status_id']],
            ]);
        });
    }

    /** Archives the person and their current memberships (no hard delete); needs families.delete, like the desktop's admin-only delete. */
    public function delete(Account $actor, int $center, int $personId): void
    {
        $this->access->authorize($actor, $center, 'families.delete');
        DB::transaction(function () use ($actor, $center, $personId) {
            $this->access->authorize($actor, $center, 'families.delete');
            $familyIds = DB::table('family_members')->where('center_id', $center)->where('person_id', $personId)->whereNull('deleted_at')->whereNull('left_on')
                ->orderBy('family_id')->pluck('family_id')->map(fn ($id) => (int) $id)->all();
            foreach ($familyIds as $familyId) {
                $this->access->family($center, $familyId, true);
            }
            $person = $this->access->person($actor, $center, $personId, 'families.delete', true);
            $now = now();
            DB::table('people')->where('id', $personId)->update(['deleted_at' => $now, 'updated_by' => $actor->id, 'updated_at' => $now]);
            DB::table('family_members')->where('person_id', $personId)->whereNull('deleted_at')->whereNull('left_on')
                ->update(['deleted_at' => $now, 'updated_by' => $actor->id, 'updated_at' => $now]);
            foreach ($familyIds as $familyId) {
                MemberCounts::snapshot($center, $familyId, 'Person archived: '.PersonLabels::fullName($person), $actor->id);
            }
            $this->audit->record($actor->id, 'people.deleted', 'succeeded', $center, 'people', $personId,
                [['field' => 'family_ids', 'before' => implode(',', $familyIds)]]);
        });
    }

    public function currentFamilyId(int $center, int $personId): ?int
    {
        $id = DB::table('family_members as m')->join('families as f', 'f.id', '=', 'm.family_id')->where('m.center_id', $center)->where('m.person_id', $personId)
            ->whereNull('m.deleted_at')->whereNull('m.left_on')->whereNull('f.deleted_at')->orderByDesc('m.joined_on')->orderByDesc('m.id')->value('m.family_id');

        return $id === null ? null : (int) $id;
    }

    private function membership(int $center, int $familyId, int $personId, bool $lock = false): object
    {
        $query = DB::table('family_members')->where('center_id', $center)->where('family_id', $familyId)->where('person_id', $personId)
            ->whereNull('deleted_at')->whereNull('left_on');
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($row === null, 404);

        return $row;
    }

    private function currentStatus(int $familyId, int $personId, bool $lock = false): ?object
    {
        $query = DB::table('person_status_history')->where('family_id', $familyId)->where('person_id', $personId)->where('is_current', true)->whereNull('deleted_at');

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function insertStatus(Account $actor, int $center, int $familyId, int $personId, array $status, ?string $note = null): void
    {
        $now = now();
        DB::table('person_status_history')->where('family_id', $familyId)->where('person_id', $personId)->where('is_current', true)
            ->update(['is_current' => false, 'updated_by' => $actor->id, 'updated_at' => $now]);
        DB::table('person_status_history')->insert(array_intersect_key($status, array_flip(PersonData::STATUS)) + ['center_id' => $center, 'family_id' => $familyId,
            'person_id' => $personId, 'recorded_on' => $now->toDateString(), 'is_current' => true, 'note' => $note] + $this->stamp($actor));
    }

    /** Makes the person the family's one receiver, taking the role from the current one. @return list<array<string, mixed>> */
    private function makeReceiver(Account $actor, int $center, int $familyId, int $personId): array
    {
        $now = now();
        $previous = DB::table('family_members')->where('family_id', $familyId)->where('is_receiver', true)->whereNull('deleted_at')->where('person_id', '!=', $personId)->lockForUpdate()->first();
        $details = [];
        if ($previous !== null) {
            DB::table('family_members')->where('id', $previous->id)->update(['is_receiver' => false, 'updated_by' => $actor->id, 'updated_at' => $now]);
            $details[] = ['field' => 'membership.receiver_replaced', 'before' => $previous->person_id];
        }
        DB::table('family_members')->where('family_id', $familyId)->where('person_id', $personId)->whereNull('deleted_at')->whereNull('left_on')
            ->update(['is_receiver' => true, 'updated_by' => $actor->id, 'updated_at' => $now]);
        $details[] = ['field' => 'membership.is_receiver', 'before' => false, 'after' => true];

        return $details;
    }

    /** @return list<array<string, mixed>> */
    private function saveEducation(Account $actor, int $center, int $personId, int $position, array $education): array
    {
        $now = now();
        $row = DB::table('person_educations')->where('person_id', $personId)->where('position', $position)->lockForUpdate()->first();
        $empty = array_filter($education, fn ($value) => $value !== null) === [];
        $live = $row !== null && $row->deleted_at === null;
        if ($empty) {
            if (! $live) {
                return [];
            }
            DB::table('person_educations')->where('id', $row->id)->update(['deleted_at' => $now, 'updated_by' => $actor->id, 'updated_at' => $now]);

            return [['field' => 'educations.'.$position, 'before' => 'set', 'after' => null]];
        }
        $changes = AccountAuditTrail::changes($live ? $row : [], $education);
        if ($changes === null) {
            return [];
        }
        if ($row === null) {
            DB::table('person_educations')->insert($education + ['center_id' => $center, 'person_id' => $personId, 'position' => $position] + $this->stamp($actor));
        } else {
            // The (person, position) key also covers archived rows: an emptied education is restored in place.
            DB::table('person_educations')->where('id', $row->id)->update($education + ['deleted_at' => null, 'updated_by' => $actor->id, 'updated_at' => $now]);
        }

        return $this->prefixed('educations.'.$position, $changes);
    }

    private function guardNationalNumber(Account $actor, int $center, ?int $personId, array $person): void
    {
        if (! array_key_exists('national_number', $person)) {
            return;
        }
        abort_unless($this->access->canSeeContacts($actor, $center), 403);
        if ($person['national_number'] === null) {
            return;
        }
        $other = DataScope::everything(fn () => DB::table('people as p')->leftJoin('family_members as m', fn ($j) => $j->on('m.person_id', '=', 'p.id')->whereNull('m.deleted_at')->whereNull('m.left_on'))
            ->leftJoin('families as f', 'f.id', '=', 'm.family_id')->where('p.center_id', $center)->whereNull('p.deleted_at')
            ->where('p.national_number', $person['national_number'])->when($personId !== null, fn ($q) => $q->where('p.id', '!=', $personId))->first(['p.id', 'f.code']));
        if ($other !== null) {
            throw ValidationException::withMessages(['person.national_number' => DesktopRules::taken($center, $person['national_number'], $other->code ?? '—')]);
        }
    }

    /** @return list<array<string, mixed>> */
    private function prefixed(string $prefix, array $changes): array
    {
        return array_map(fn ($change) => ['field' => $prefix.'.'.$change['field']] + $change, $changes);
    }

    /** @return array<string, mixed> */
    private function stamp(Account $actor): array
    {
        $now = now();

        return ['created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now];
    }
}
