<?php

namespace App\Services\Desk;

use App\Models\Complaint;
use App\Models\Distribution;
use App\Models\Family;
use App\Models\FamilyEnrollment;
use App\Models\Person;
use App\Models\PersonStatusHistory;
use App\Models\Program;
use App\Models\Visit;

/**
 * The numbers on the home page, read through the center models (so the CenterScope limits them to the
 * account's centers). M4 replaces this with "My desk" cards, as in Micro Projects.
 */
final class HomeFacts
{
    /** @return array<string, int> */
    public function counts(): array
    {
        return [
            'families' => Family::count(),
            'active_families' => FamilyEnrollment::where('is_active', true)->distinct()->count('family_id'),
            'people' => Person::count(),
            'beneficiaries' => PersonStatusHistory::where('is_current', true)
                ->whereHas('personStatus', fn ($q) => $q->where('is_active_member', true))->distinct()->count('person_id'),
            'visits' => Visit::where('state', 'done')->count(),
            'visits_scheduled' => Visit::where('state', 'scheduled')->count(),
            'distributions' => Distribution::count(),
            'open_complaints' => Complaint::whereIn('status', ['new', 'under_review'])->count(),
        ];
    }

    /** @return list<object{name: string, logo: ?string}> */
    public function programs(): array
    {
        return Program::where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn (Program $p) => (object) ['name' => app()->getLocale() === 'en' && filled($p->name_en) ? $p->name_en : $p->name_ar, 'code' => $p->code])->all();
    }
}
