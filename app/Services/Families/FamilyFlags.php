<?php

namespace App\Services\Families;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class FamilyFlags
{
    public const FLAGS = ['evaluation', 'approval', 'pdm', 'pvm'];

    public function __construct(private FamilyAccess $access, private AccountAuditTrail $audit) {}

    public function history(Account $actor, int $center, int $familyId): LengthAwarePaginator
    {
        $this->access->find($actor, $center, $familyId);

        return DB::table('family_status_events')->where('center_id', $center)->where('family_id', $familyId)
            ->whereNull('deleted_at')->orderByDesc('occurred_at')->orderByDesc('id')->paginate(25);
    }

    /** Set the desired state, not an inverted client copy; retries do not duplicate events. */
    public function set(Account $actor, int $center, int $familyId, array $input): int
    {
        $this->access->authorize($actor, $center, 'families.manage');

        return DB::transaction(function () use ($actor, $center, $familyId, $input) {
            $this->access->find($actor, $center, $familyId, 'families.manage', true);
            $data = FamilyData::validate($input, [
                'flag' => ['required', 'string', Rule::in(self::FLAGS)],
                'is_on' => ['required', 'boolean'],
                'note' => ['sometimes', 'nullable', 'string', 'max:65535'],
            ]);
            // Includes soft-deleted rows because the approved unique key retains their identity.
            $before = DB::table('family_status_flags')->where('center_id', $center)->where('family_id', $familyId)
                ->where('flag', $data['flag'])->lockForUpdate()->first();
            $toggled = $before === null || $before->deleted_at !== null || (bool) $before->is_on !== (bool) $data['is_on'];
            $changes = AccountAuditTrail::changes($before ?? [], $data);
            if (! $toggled && $changes === null) {
                return (int) $before->id;
            }
            $write = $data + ['updated_by' => $actor->id, 'updated_at' => now(), 'deleted_at' => null];
            if ($toggled) {
                $write += ['set_by_account_id' => $actor->id, 'set_on' => today()->toDateString()];
            }
            if ($before) {
                $id = (int) $before->id;
                DB::table('family_status_flags')->where('id', $id)->update($write);
            } else {
                $id = (int) DB::table('family_status_flags')->insertGetId($write + [
                    'center_id' => $center, 'family_id' => $familyId, 'created_by' => $actor->id, 'created_at' => now(),
                ]);
            }
            if ($toggled) {
                DB::table('family_status_events')->insert([
                    'center_id' => $center, 'family_id' => $familyId, 'flag' => $data['flag'], 'is_on' => $data['is_on'],
                    'note' => array_key_exists('note', $data) ? $data['note'] : $before?->note, 'account_id' => $actor->id, 'occurred_at' => now(),
                    'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->audit->record($actor->id, 'families.flag_changed', 'succeeded', $center, 'family_status_flags', $id,
                $changes ?? [['field' => 'restored', 'before' => false, 'after' => true]]);

            return $id;
        });
    }
}
