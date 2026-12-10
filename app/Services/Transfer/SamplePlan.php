<?php

namespace App\Services\Transfer;

use Illuminate\Database\Query\Builder;

/**
 * Deterministic family sample, with the people and visits needed by those families. A null limit is the whole source, unfiltered
 * (T28: the full inventory), with nothing excluded.
 */
final class SamplePlan
{
    public array $families;

    public array $people;

    public array $visits;

    public array $excludedFamilies = [];

    private bool $full = false;

    public function __construct(private LegacySource $source, ?int $limit = 500)
    {
        if ($limit === null) {
            $this->full = true;
            $this->families = $source->table('family')->orderBy('id')->pluck('id')->all();
            $this->people = $source->table('person')->orderBy('id')->pluck('id')->all();
            $this->visits = $source->table('family_visit')->orderBy('id')->pluck('id')->all();

            return;
        }
        // Owner decision (2026-12-08): select complete families for M3, rather than dropping
        // orphan rows from a selected family's history. The full migration will still need repairs.
        $incomplete = $source->table('signature_list')->leftJoin('partner_distribution', 'partner_distribution.id', '=', 'signature_list.partner_distribution_id')
            ->leftJoin('distribution', 'distribution.id', '=', 'partner_distribution.distribution_id')
            ->leftJoin('partner_donor', 'partner_donor.id', '=', 'partner_distribution.partner_donor_id')
            ->leftJoin('partner', 'partner.id', '=', 'partner_donor.partner_id')
            ->leftJoin('donor', 'donor.id', '=', 'partner_donor.donor_id')
            ->where(fn ($q) => $q->whereNull('partner_distribution.id')->orWhereNull('distribution.id')->orWhereNull('partner_donor.id')->orWhereNull('partner.id')->orWhereNull('donor.id')
                ->orWhereNotExists(function ($q): void {
                    $q->selectRaw('1')->from('segmentsgroup_details as complete_step')->whereColumn('complete_step.segmentsgroup_id', 'distribution.segmentsgroup_id')
                        ->whereNotNull('complete_step.amount')->where(fn ($q) => $q->whereColumn('complete_step.NumberOfMembers', 'signature_list.NumberOfBeneficiaries')
                        ->orWhereRaw('complete_step.NumberOfMembers = (SELECT MAX(last_step.NumberOfMembers) FROM segmentsgroup_details last_step WHERE last_step.segmentsgroup_id = distribution.segmentsgroup_id) AND signature_list.NumberOfBeneficiaries >= complete_step.NumberOfMembers'));
                }))
            ->distinct()->pluck('signature_list.family_id')->all();
        $this->excludedFamilies = array_values(array_filter($incomplete, fn ($id) => $id !== null));
        foreach (['family_visitdetails' => ['family_visit_id'], 'person_visitdetails' => ['family_visit_id', 'person_id']] as $table => $keys) {
            $visits = $source->table($table)->select($keys)->groupBy($keys)->havingRaw('COUNT(*) > 1')->pluck('family_visit_id')->all();
            $families = $source->table('family_visit')->whereIn('id', $visits)->pluck('family_id')->all();
            $this->excludedFamilies = array_merge($this->excludedFamilies, $families);
        }
        foreach ([['family_partner', ['family_id'], 'IsActive'], ['person_family', ['family_id'], 'isReceiver'], ['person_state', ['family_id', 'person_id'], 'current_state']] as [$table, $keys, $flag]) {
            $families = $source->table($table)->where($flag, 1)->select($keys)->groupBy($keys)->havingRaw('COUNT(*) > 1')->pluck('family_id')->all();
            $this->excludedFamilies = array_merge($this->excludedFamilies, $families);
        }
        $this->excludedFamilies = array_values(array_unique($this->excludedFamilies));
        sort($this->excludedFamilies, SORT_NUMERIC);
        $this->families = $source->table('family')->whereNotIn('id', $this->excludedFamilies)->orderBy('id')->limit($limit)->pluck('id')->all();
        $this->visits = $source->table('family_visit')->whereIn('family_id', $this->families)->orderBy('id')->pluck('id')->all();
        $people = $source->table('person_family')->whereIn('family_id', $this->families)->pluck('person_id')->all();
        foreach (['person_visitdetails' => 'family_visit_id', 'person_workexp' => 'visit_id', 'person_mp_aid' => 'visit_id', 'person_disease' => 'visit_id'] as $table => $column) {
            $people = array_merge($people, $source->table($table)->whereIn($column, $this->visits)->pluck('person_id')->all());
        }
        $this->people = array_values(array_unique(array_filter($people, fn ($id) => $id !== null)));
        sort($this->people, SORT_NUMERIC);
    }

    public function query(string $table): Builder
    {
        $q = $this->source->table($table);
        $cols = $this->source->columns[$table];
        if ($this->full) {
            return $q;
        }
        if ($table === 'family') {
            $q->whereIn('id', $this->families);
        } elseif ($table === 'person') {
            $q->whereIn('id', $this->people);
        } elseif ($table === 'family_livingwith') {
            $q->whereIn('family_id1', $this->families)->whereIn('family_id2', $this->families);
        } elseif ($table === 'tmarks') {
            $q->whereIn('Visit_ID', $this->visits);
        } elseif (in_array('family_id', $cols, true)) {
            $q->whereIn('family_id', $this->families);
        } elseif (in_array('family_visit_id', $cols, true)) {
            $q->whereIn('family_visit_id', $this->visits);
        } elseif (in_array('visit_id', $cols, true) && in_array('person_id', $cols, true)) {
            $q->where(fn ($q) => $q->whereIn('visit_id', $this->visits)->orWhere(fn ($q) => $q->whereNull('visit_id')->whereIn('person_id', $this->people)));
        } elseif (in_array('person_id', $cols, true)) {
            $q->whereIn('person_id', $this->people);
        }

        return $q;
    }

    public function summary(): array
    {
        if ($this->full) {
            return ['selection' => 'the whole source', 'families' => count($this->families), 'people' => count($this->people), 'visits' => count($this->visits),
                'family_ids_sha256' => hash('sha256', json_encode($this->families))];
        }

        return ['selection' => 'first complete family IDs ascending; exclude missing payout ancestry or scale steps, duplicate visit records and conflicting active/receiver/current guards (owner decision 2026-12-08)', 'families' => count($this->families), 'people' => count($this->people), 'visits' => count($this->visits),
            'excluded_incomplete_families' => count($this->excludedFamilies), 'excluded_family_ids' => $this->excludedFamilies,
            'family_ids_sha256' => hash('sha256', json_encode($this->families)),
            'scope' => 'Selected families, related people and visits; complete lookup, partner, distribution, scoring-rule and audit archives. Cohabitations require both families in the sample.'];
    }
}
