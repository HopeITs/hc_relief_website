<?php

namespace App\Services\Families;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Support\FamilyCodes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FamilyService
{
    public function __construct(private FamilyAccess $access, private FamilyData $data, private AccountAuditTrail $audit) {}

    /** A permission-filtered projection for T08; no raw Eloquent object is returned to the browser. */
    public function profile(Account $actor, int $center, int $id): array
    {
        $this->access->authorize($actor, $center, 'families.view');
        $row = (array) $this->access->find($actor, $center, $id);
        $contacts = $this->access->canSeeContacts($actor, $center);
        if (! $contacts) {
            $row['mobile'] = $row['mobile_2'] = $row['landline'] = null;
        }
        $links = DB::table('family_cohabitations as link')->join('families as other', function ($join) use ($id) {
            $join->on('other.id', '=', DB::raw('CASE WHEN link.family_id = '.(int) $id.' THEN link.other_family_id ELSE link.family_id END'));
        })->where('link.center_id', $center)->where('other.center_id', $center)
            ->whereNull('link.deleted_at')->whereNull('other.deleted_at')
            ->where(fn ($query) => $query->where('link.family_id', $id)->orWhere('link.other_family_id', $id))
            ->orderBy('other.code')->get(['link.id', 'other.id as family_id', 'other.code', 'link.note'])->map(fn ($link) => (array) $link)->all();

        $row['full_code'] = FamilyCodes::show($row['code'] ?? null, $row['city_id'] ?? null);

        return ['family' => $row, 'can_view_contacts' => $contacts,
            'flags' => DB::table('family_status_flags')->where('center_id', $center)->where('family_id', $id)->whereNull('deleted_at')->orderBy('flag')->get()->map(fn ($flag) => (array) $flag)->all(),
            'cohabitations' => $links];
    }

    /** Active lists plus the family's unchanged inactive selections. */
    public function lookups(Account $actor, int $center, ?int $familyId = null): array
    {
        $this->access->authorize($actor, $center, 'families.manage');
        $family = $familyId === null ? null : $this->access->find($actor, $center, $familyId, 'families.manage');
        $lists = [];
        foreach (['denominations' => 'denomination_id', 'areas' => 'area_id'] as $table => $column) {
            $query = DB::table($table);
            if ($table === 'areas') {
                $query->where('center_id', $center);
            }
            $lists[$table] = $query->where(fn ($q) => $q->where('is_active', true)->when($family?->$column !== null, fn ($q) => $q->orWhere('id', $family->$column)))
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active'])->map(fn ($row) => (array) $row)->all();
        }

        $lists['cities'] = DB::table('cities')->where(fn ($q) => $q->where('is_active', true)->when($family?->city_id !== null, fn ($q) => $q->orWhere('id', $family->city_id)))->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active'])->map(fn ($row) => (array) $row)->all();

        return $lists;
    }

    /** $id = null creates a family; updates are partial and never touch transfer metadata. */
    public function save(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->access->authorize($actor, $center, 'families.manage');
        try {
            return DB::transaction(function () use ($actor, $center, $id, $input) {
                $this->access->authorize($actor, $center, 'families.manage');
                $before = $id === null ? null : $this->access->find($actor, $center, $id, 'families.manage', true);
                $data = $this->data->profile($center, $before, $input);
                foreach (['mobile', 'mobile_2', 'landline'] as $contact) {
                    if (array_key_exists($contact, $data)) {
                        abort_unless($this->access->canSeeContacts($actor, $center), 403);
                    }
                }
                if ($before && array_key_exists('lives_with_other_family', $data) && ! $data['lives_with_other_family']
                    && DB::table('family_cohabitations')->where('center_id', $center)->whereNull('deleted_at')
                        ->where(fn ($q) => $q->where('family_id', $id)->orWhere('other_family_id', $id))->lockForUpdate()->first(['id']) !== null) {
                    throw ValidationException::withMessages(['lives_with_other_family' => __('families.remove_links_first')]);
                }
                $changes = AccountAuditTrail::changes($before ?? [], $data);
                if ($before && $changes === null) {
                    return $id;
                }
                // Audit readers need to know that contacts changed, without receiving the phone numbers.
                $changes = $changes === null ? null : array_map(fn (array $change) => in_array($change['field'], ['mobile', 'mobile_2', 'landline'], true) ? ['field' => $change['field'], 'hidden' => true] : $change, $changes);
                if ($id === null) {
                    $data['city_id'] = $data['city_id'] ?? ((int) DB::table('cities')->where('is_active', true)->orderBy('id')->value('id') ?: null);
                    $data += ['center_id' => $center, 'lives_with_other_family' => false, 'created_by' => $actor->id, 'created_at' => now()];
                    $id = (int) DB::table('families')->insertGetId($data + ['updated_by' => $actor->id, 'updated_at' => now()]);
                } else {
                    DB::table('families')->where('id', $id)->where('center_id', $center)->update($data + ['updated_by' => $actor->id, 'updated_at' => now()]);
                }
                $this->audit->record($actor->id, $before ? 'families.updated' : 'families.created', 'succeeded', $center, 'families', $id, $changes);

                return $id;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['code' => __('families.validation.unique')]);
        }
    }
}
