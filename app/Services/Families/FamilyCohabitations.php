<?php

namespace App\Services\Families;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FamilyCohabitations
{
    public function __construct(private FamilyAccess $access, private AccountAuditTrail $audit) {}

    /** One canonical pair. Unlink soft-deletes; re-link restores that same row and its import metadata. */
    public function set(Account $actor, int $center, int $familyId, int $otherId, array $input): ?int
    {
        $this->access->authorize($actor, $center, 'families.manage');

        return DB::transaction(function () use ($actor, $center, $familyId, $otherId, $input) {
            $data = FamilyData::validate($input, ['is_on' => ['required', 'boolean'], 'note' => ['sometimes', 'nullable', 'string', 'max:65535']]);
            if ($familyId === $otherId) {
                throw ValidationException::withMessages(['other_family_id' => __('families.self_cohabitation')]);
            }
            $ids = [$familyId, $otherId];
            sort($ids, SORT_NUMERIC);
            // Always lock the two families in ascending order, before their pair.
            $families = [];
            foreach ($ids as $id) {
                $families[] = $this->access->find($actor, $center, $id, 'families.manage', true);
            }
            $query = DB::table('family_cohabitations')->where('center_id', $center)->where('family_id', $ids[0])->where('other_family_id', $ids[1]);
            $before = $query->lockForUpdate()->first();
            $wasOn = $before !== null && $before->deleted_at === null;
            if (! $data['is_on'] && ! $wasOn) {
                return $before?->id;
            }
            $write = ['updated_by' => $actor->id, 'updated_at' => now(), 'deleted_at' => $data['is_on'] ? null : now()];
            if (array_key_exists('note', $data)) {
                $write['note'] = $data['note'];
            }
            $changes = AccountAuditTrail::changes(['is_on' => $wasOn, 'note' => $before?->note],
                ['is_on' => (bool) $data['is_on'], 'note' => array_key_exists('note', $write) ? $write['note'] : $before?->note]);
            if ($before) {
                $id = (int) $before->id;
                if ($changes !== null) {
                    $query->update($write);
                }
            } else {
                $id = (int) DB::table('family_cohabitations')->insertGetId($write + [
                    'center_id' => $center, 'family_id' => $ids[0], 'other_family_id' => $ids[1],
                    'created_by' => $actor->id, 'created_at' => now(),
                ]);
            }
            foreach ($families as $family) {
                $hasLinks = DB::table('family_cohabitations')->where('center_id', $center)->whereNull('deleted_at')
                    ->where(fn ($q) => $q->where('family_id', $family->id)->orWhere('other_family_id', $family->id))->lockForUpdate()->first(['id']) !== null;
                if ((bool) $family->lives_with_other_family !== $hasLinks) {
                    DB::table('families')->where('id', $family->id)->update(['lives_with_other_family' => $hasLinks, 'updated_by' => $actor->id, 'updated_at' => now()]);
                    $this->audit->record($actor->id, 'families.updated', 'succeeded', $center, 'families', $family->id,
                        AccountAuditTrail::changes($family, ['lives_with_other_family' => $hasLinks]));
                }
            }
            if ($changes !== null) {
                $this->audit->record($actor->id, 'families.cohabitation_changed', 'succeeded', $center, 'family_cohabitations', $id,
                    [...$changes, ['field' => 'family_id', 'before' => $ids[0], 'after' => $ids[0]], ['field' => 'other_family_id', 'before' => $ids[1], 'after' => $ids[1]]]);
            }

            return $id;
        });
    }
}
