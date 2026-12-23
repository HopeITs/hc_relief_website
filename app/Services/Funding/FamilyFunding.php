<?php

namespace App\Services\Funding;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use App\Services\Families\FamilyAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * T11: which partner/program funds a family (family_enrollments over partner_programs), and when.
 * A family may be linked to several programs over time but is active in one only: checked here under a lock on the
 * family, and again by the unique active_guard column. Each activation is its own row (activated_on → deactivated_on),
 * so history is never rewritten. Imported rows keep their inferred dates and are reported as "derived"; dates of new
 * activations are entered by staff and reported as "stored".
 */
final class FamilyFunding
{
    public function __construct(private FamilyAccess $families, private AccountAuditTrail $audit) {}

    private function enrollments(int $center, int $family): Builder
    {
        return DB::table('family_enrollments as fe')->join('partner_programs as pp', 'pp.id', '=', 'fe.partner_program_id')
            ->join('partners as p', 'p.id', '=', 'pp.partner_id')->join('programs as g', 'g.id', '=', 'pp.program_id')
            ->where('fe.center_id', $center)->where('fe.family_id', $family)->whereNull('fe.deleted_at');
    }

    /**
     * @return array{active: ?object, history: Collection<int, object>, options: Collection<int, object>, can_manage: bool}
     */
    public function overview(Account $actor, int $center, int $family): array
    {
        $this->families->find($actor, $center, $family);
        $rows = $this->enrollments($center, $family)
            ->select(['fe.id', 'fe.legacy_id', 'fe.partner_program_id', 'fe.is_active', 'fe.activated_on', 'fe.first_received_on', 'fe.deactivated_on', 'fe.created_at',
                'p.name_ar as partner_ar', 'p.name_en as partner_en', 'g.code as program_code', 'g.name_ar as program_ar', 'g.name_en as program_en'])
            ->orderByDesc('fe.is_active')->orderByRaw('fe.activated_on IS NULL')->orderByDesc('fe.activated_on')->orderByDesc('fe.id')->get();
        foreach ($rows as $row) {
            $row->is_active = (bool) $row->is_active;
            // Imported dates were inferred by the transfer from the first received payout; new ones are what staff entered.
            $row->activated_source = $row->activated_on === null ? null : ($row->legacy_id !== null ? 'derived' : 'stored');
            $row->first_received_source = $row->first_received_on === null ? null : ($row->legacy_id !== null ? 'derived' : 'stored');
        }

        return [
            'active' => $rows->firstWhere('is_active', true),
            'history' => $rows,
            'options' => $this->options($center),
            'can_manage' => $this->canManage($actor, $center),
        ];
    }

    public function canManage(Account $actor, int $center): bool
    {
        try {
            $this->families->authorize($actor, $center, 'families.manage');

            return true;
        } catch (HttpException) {
            return false;
        }
    }

    /** Links a family can be activated on: active link, active partner, active program, in the same center. */
    public function options(int $center): Collection
    {
        return $this->usableLinks($center)
            ->select(['pp.id', 'p.name_ar as partner_ar', 'p.name_en as partner_en', 'g.code as program_code', 'g.name_ar as program_ar', 'g.name_en as program_en'])
            ->orderBy('g.sort_order')->orderBy('g.id')->orderBy('p.name_ar')->get();
    }

    private function usableLinks(int $center): Builder
    {
        return DB::table('partner_programs as pp')->join('partners as p', 'p.id', '=', 'pp.partner_id')->join('programs as g', 'g.id', '=', 'pp.program_id')
            ->where('pp.center_id', $center)->where('pp.is_active', true)->whereNull('pp.deleted_at')
            ->where('p.is_active', true)->whereNull('p.deleted_at')->where('g.is_active', true);
    }

    /** A date entered by staff: required, real, not in the future, not before 2000. */
    private function date(mixed $value, string $field, ?string $notBefore = null): string
    {
        $rules = ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.today()->toDateString()];
        if ($notBefore !== null) {
            $rules[] = 'after_or_equal:'.$notBefore;
        }
        Validator::make([$field => $value], [$field => $rules], [
            "{$field}.required" => __('funding.errors.date'), "{$field}.date_format" => __('funding.errors.date'),
            "{$field}.after_or_equal" => $notBefore ? __('funding.errors.before_activation', ['date' => $notBefore]) : __('funding.errors.date'),
            "{$field}.before_or_equal" => __('funding.errors.future'),
        ])->validate();

        return (string) $value;
    }

    /**
     * Activates the family on a partner/program link. When it is active elsewhere the call is refused, naming the current
     * funding (error key "conflict"), unless $switch is true: then the current funding ends on the same date, atomically.
     */
    public function activate(Account $actor, int $center, int $family, mixed $link, mixed $activatedOn = null, bool $switch = false): int
    {
        $this->families->authorize($actor, $center, 'families.manage');
        Validator::make(['partner_program_id' => $link], ['partner_program_id' => ['required', 'integer']], ['partner_program_id.*' => __('funding.errors.link')])->validate();
        $date = $this->date($activatedOn ?? today()->toDateString(), 'activated_on');

        try {
            return DB::transaction(function () use ($actor, $center, $family, $link, $date, $switch) {
                $this->families->find($actor, $center, $family, 'families.manage', true);
                if (! $this->usableLinks($center)->where('pp.id', (int) $link)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['partner_program_id' => __('funding.errors.link')]);
                }
                $current = $this->enrollments($center, $family)->where('fe.is_active', true)->lockForUpdate()
                    ->first(['fe.id', 'fe.partner_program_id', 'fe.activated_on', 'p.name_ar as partner_ar', 'g.name_ar as program_ar', 'g.code as program_code']);
                if ($current && (int) $current->partner_program_id === (int) $link) {
                    throw ValidationException::withMessages(['partner_program_id' => __('funding.errors.already_here')]);
                }
                if ($current && ! $switch) {
                    throw ValidationException::withMessages(['conflict' => __('funding.errors.active_elsewhere', [
                        'program' => $current->program_ar, 'code' => $current->program_code, 'partner' => $current->partner_ar])]);
                }
                if ($current) {
                    $this->end($actor, $center, $current, $date);
                }
                $id = (int) DB::table('family_enrollments')->insertGetId([
                    'center_id' => $center, 'family_id' => $family, 'partner_program_id' => (int) $link, 'is_active' => true, 'activated_on' => $date,
                    'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->audit->record($actor->id, 'funding.activated', 'succeeded', $center, 'family_enrollments', $id, [
                    ['field' => 'family_id', 'before' => null, 'after' => $family], ['field' => 'partner_program_id', 'before' => $current?->partner_program_id, 'after' => (int) $link],
                    ['field' => 'activated_on', 'before' => null, 'after' => $date],
                ]);

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            // Another request activated the family in the meantime; the database guard kept it to one.
            throw ValidationException::withMessages(['concurrent' => __('funding.errors.concurrent')]);
        }
    }

    /** Ends the active funding of a family on the given date (not before it started, not in the future). */
    public function deactivate(Account $actor, int $center, int $enrollment, mixed $deactivatedOn = null): void
    {
        $this->families->authorize($actor, $center, 'families.manage');
        DB::transaction(function () use ($actor, $center, $enrollment, $deactivatedOn) {
            $row = DB::table('family_enrollments')->where('center_id', $center)->where('id', $enrollment)->whereNull('deleted_at')->first(['family_id']);
            abort_if($row === null, 404);
            $this->families->find($actor, $center, (int) $row->family_id, 'families.manage', true);
            $current = DB::table('family_enrollments')->where('id', $enrollment)->lockForUpdate()->first();
            if (! $current->is_active) {
                throw ValidationException::withMessages(['enrollment' => __('funding.errors.not_active')]);
            }
            $this->end($actor, $center, $current, $deactivatedOn ?? today()->toDateString());
        });
    }

    private function end(Account $actor, int $center, object $current, mixed $on): void
    {
        $date = $this->date($on, 'deactivated_on', $current->activated_on ? Carbon::parse($current->activated_on)->toDateString() : null);
        DB::table('family_enrollments')->where('id', $current->id)->update(['is_active' => false, 'deactivated_on' => $date, 'updated_at' => now(), 'updated_by' => $actor->id]);
        $this->audit->record($actor->id, 'funding.deactivated', 'succeeded', $center, 'family_enrollments', (int) $current->id, [
            ['field' => 'is_active', 'before' => true, 'after' => false], ['field' => 'deactivated_on', 'before' => null, 'after' => $date],
        ]);
    }

    /**
     * For the receipt flow (T17/T18), inside its own transaction: stores the first received date on the active funding
     * of that link, once. Imported first-receipt dates are never overwritten.
     */
    public function noteReceipt(int $center, int $family, int $link, string $date): void
    {
        DB::table('family_enrollments')->where('center_id', $center)->where('family_id', $family)->where('partner_program_id', $link)
            ->where('is_active', true)->whereNull('deleted_at')->whereNull('first_received_on')->update(['first_received_on' => $date, 'updated_at' => now()]);
    }

    /** A receipt of that date was taken back: if it was the first one, the first receipt becomes the earliest that is left, or none. */
    public function forgetReceipt(int $center, int $family, int $link, string $date): void
    {
        $left = DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->where('pl.center_id', $center)->where('pl.family_id', $family)
            ->where('dp.partner_program_id', $link)->where('pl.is_received', true)->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')->min('pl.received_at');
        DB::table('family_enrollments')->where('center_id', $center)->where('family_id', $family)->where('partner_program_id', $link)
            ->where('is_active', true)->whereNull('deleted_at')->whereDate('first_received_on', $date)->update(['first_received_on' => $left === null ? null : substr((string) $left, 0, 10), 'updated_at' => now()]);
    }
}
