<?php

namespace App\Services\People;

use Illuminate\Support\Facades\DB;

/**
 * The family size snapshot the desktop wrote after every add, move, delete and status change (familymembersnumber): current members, and
 * the beneficiaries among them — members whose current status in that family counts as an active member.
 */
final class MemberCounts
{
    /** @return array{members: int, beneficiaries: int} */
    public static function count(int $familyId): array
    {
        $members = DB::table('family_members as fm')->where('fm.family_id', $familyId)->whereNull('fm.deleted_at')->whereNull('fm.left_on');
        $beneficiaries = (clone $members)->join('person_status_history as s', function ($join) {
            $join->on('s.person_id', '=', 'fm.person_id')->on('s.family_id', '=', 'fm.family_id')
                ->where('s.is_current', true)->whereNull('s.deleted_at');
        })->join('person_statuses as ps', 'ps.id', '=', 's.person_status_id')->where('ps.is_active_member', true)
            ->join('people as p', 'p.id', '=', 'fm.person_id')->whereNull('p.deleted_at');

        return [
            'members' => (clone $members)->join('people as p', 'p.id', '=', 'fm.person_id')->whereNull('p.deleted_at')->count(),
            'beneficiaries' => $beneficiaries->count(),
        ];
    }

    public static function snapshot(int $center, int $familyId, string $note, int $actor): void
    {
        $counts = self::count($familyId);
        $now = now();
        DB::table('family_member_count_snapshots')->insert([
            'center_id' => $center, 'family_id' => $familyId, 'members_count' => min($counts['members'], 32767),
            'beneficiaries_count' => min($counts['beneficiaries'], 32767), 'note' => mb_substr($note, 0, 255), 'recorded_on' => $now->toDateString(),
            'created_by' => $actor, 'updated_by' => $actor, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
