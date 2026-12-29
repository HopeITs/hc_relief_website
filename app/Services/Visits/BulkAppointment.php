<?php

namespace App\Services\Visits;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Support\FamilyCodes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** One appointment date for several families: a scheduled visit for each, saved like any visit. A family that cannot have it is left out with the reason. */
final class BulkAppointment
{
    public const MAX = 200;

    public function __construct(private AccountAccess $access, private VisitService $visits) {}

    /**
     * @param  list<int|string>  $families
     * @param  array{type: string|int, date: string, time: string}  $form
     * @return array{saved: int, left: array<string, list<string>>} left: reason => family codes
     */
    public function save(Account $actor, array $families, array $form): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($families, 'is_numeric'))));
        abort_if($ids === [], 422);
        if (count($ids) > self::MAX) {
            throw ValidationException::withMessages(['type' => __('family-ui.appointment_max', ['max' => self::MAX])]);
        }
        $centers = $this->access->centers($actor, 'visits.manage')->pluck('id')->all();
        abort_if($centers === [], 403);
        $type = DB::table('visit_types')->where('is_active', true)->find((int) $form['type'], ['id', 'code']);
        if ($type === null) {
            throw ValidationException::withMessages(['type' => __('visits.errors.type')]);
        }
        $saved = 0;
        $left = [];
        foreach (DB::table('families')->whereIn('id', $ids)->whereIn('center_id', $centers)->whereNull('deleted_at')->orderBy('code')->get(['id', 'center_id', 'code', 'city_id']) as $family) {
            $reason = null;
            $round = '';
            $visits = DB::table('visits')->where('center_id', $family->center_id)->where('family_id', $family->id)->where('visit_type_id', $type->id)->whereNull('deleted_at');
            if ((clone $visits)->where('state', 'scheduled')->exists()) {
                $reason = __('family-ui.appointment_has');
            } elseif ($type->code === 'me') {
                $last = (clone $visits)->max('me_round');
                $round = $last === null ? 0 : (int) $last + 1;
                $reason = in_array($round, VisitService::ME_ROUNDS, true) ? null : __('family-ui.appointment_rounds');
            }
            if ($reason === null) {
                try {
                    $this->visits->save($actor, (int) $family->center_id, null, ['family_id' => (int) $family->id, 'visit_type_id' => $type->id, 'me_round' => (string) $round,
                        'state' => 'scheduled', 'scheduled_on' => $form['date'], 'scheduled_time' => $form['time']]);
                    $saved++;
                } catch (ValidationException $e) {
                    $reason = (string) collect($e->errors())->flatten()->first();
                }
            }
            if ($reason !== null) {
                $left[$reason][] = FamilyCodes::show($family->code, $family->city_id === null ? null : (int) $family->city_id);
            }
        }

        return ['saved' => $saved, 'left' => $left];
    }
}
