<?php

namespace App\Services\Visits;

use App\Models\Account;
use App\Services\Families\FamilyAccess;
use App\Services\People\PersonLabels;
use App\Support\FamilyCodes;
use Illuminate\Support\Facades\DB;

/** R12: what does not change from visit to visit, as one line above the visit: whose visit it is, so nobody fills the wrong family. */
final class FixedLine
{
    public function __construct(private FamilyAccess $families) {}

    /** Null when the account may not open families, or the family was removed: the visit itself stays readable. @return array{code: string, name: ?string, facts: array<string, string>, can_edit: bool}|null */
    public function family(Account $actor, int $center, int $id): ?array
    {
        $family = $this->families->can($actor, $center, 'families.view') ? DB::table('families')->where('center_id', $center)->where('id', $id)->whereNull('deleted_at')->first() : null;
        if ($family === null) {
            return null;
        }
        $named = fn (string $table, ?int $key) => $key === null || ! ($row = DB::table($table)->where('id', $key)->first(['name_ar', 'name_en'])) ? null : PersonLabels::name($row->name_ar, $row->name_en);
        $members = DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->where('m.center_id', $center)->where('m.family_id', $id)
            ->whereNull('m.left_on')->whereNull('m.deleted_at')->whereNull('p.deleted_at');
        $receiver = (clone $members)->where('m.is_receiver', true)->orderBy('m.id')->first(['p.first_name', 'p.father_name', 'p.last_name', 'p.first_name_en', 'p.father_name_en', 'p.last_name_en']);

        $name = $receiver !== null && app()->getLocale() === 'en' ? PersonLabels::fullName($receiver, true) : '';
        if ($receiver !== null && $name === '') {
            $name = PersonLabels::fullName($receiver);
        }

        return [
            'code' => FamilyCodes::show($family->code, $family->city_id),
            'name' => $name === '' ? null : $name,
            'facts' => array_filter([
                __('families.fields.address') => implode(__('visits.comma'), array_filter([$named('cities', $family->city_id), $named('areas', $family->area_id), $family->address])),
                __('families.fields.mobile') => $this->families->canSeeContacts($actor, $center) ? ($family->mobile ?: $family->mobile_2) : null,
                __('record.members') => (string) $members->count(),
            ], fn ($value) => $value !== null && $value !== ''),
            'can_edit' => $this->families->can($actor, $center, 'families.manage'),
        ];
    }
}
