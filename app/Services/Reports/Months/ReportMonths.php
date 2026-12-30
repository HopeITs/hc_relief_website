<?php

declare(strict_types=1);

namespace App\Services\Reports\Months;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\DataScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kept months (R25): the counted members of a finished month, as of its last day, which nothing changes afterwards. The month that has
 * just ended is kept by itself the first time someone opens the site in the new month (the host runs no timed jobs). An administrator
 * may keep an older month, or correct one: that is a new version with its reason, and the earlier version stays.
 */
final class ReportMonths
{
    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    /** Administrators whose account sees all data. */
    public function canKeep(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'accounts.manage') && $this->access->check($actor, $center, 'reports.view');
    }

    /** @return Collection<int, object> newest month first, its last version first; people is what this account may see of it */
    public function list(Account $actor, int $center): Collection
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'reports.view'), 403);
        $people = DB::table('report_month_people')->where('center_id', $center)->groupBy('report_month_id')->selectRaw('report_month_id, COUNT(DISTINCT COALESCE(person_id, -CAST(id AS SIGNED))) as n')->pluck('n', 'report_month_id');

        return DB::table('report_months as rm')->leftJoin('accounts as a', 'a.id', '=', 'rm.created_by')->where('rm.center_id', $center)->orderByDesc('rm.month')->orderByDesc('rm.version')
            ->get(['rm.id', 'rm.month', 'rm.version', 'rm.as_of', 'rm.reason', 'rm.created_at', 'a.name as by'])->each(fn ($m) => $m->people = (int) ($people[$m->id] ?? 0));
    }

    /** The last 24 finished months, newest first: key => name. A kept month by its last version, another by its last day. @return array<string, string> */
    public function choices(int $center): array
    {
        $kept = DB::table('report_months')->where('center_id', $center)->orderBy('version')->get(['id', 'month'])->pluck('id', 'month');
        $out = [];
        for ($i = 1, $month = now()->startOfMonth(); $i <= 24; $i++) {
            $month = $month->copy()->subMonth();
            $id = $kept[$month->format('Y-m')] ?? null;
            $name = ReportMoment::monthName($month->format('Y-m'));
            $out[$id === null ? $month->copy()->endOfMonth()->toDateString() : 'm:'.$id] = $name.($id === null ? '' : ' ('.__('months.kept').')');
        }

        return $out;
    }

    /** Keeps a finished month, or a corrected version of one already kept, which needs a reason. @return int the version */
    public function keep(Account $actor, int $center, string $month, string $reason = ''): int
    {
        abort_unless($this->canKeep($actor, $center), 403);
        $reason = trim($reason);
        if (preg_match('/\A20\d{2}-(0[1-9]|1[0-2])\z/', $month) !== 1 || $month >= now()->format('Y-m')) {
            throw ValidationException::withMessages(['keepMonth' => __('months.not_finished')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['keepReason' => __('validation.max.string', ['attribute' => __('months.reason'), 'max' => 255])]);
        }

        return $this->locked($center, function () use ($actor, $center, $month, $reason): int {
            $last = (int) DB::table('report_months')->where('center_id', $center)->where('month', $month)->max('version');
            if ($last > 0 && mb_strlen($reason) < 3) {
                throw ValidationException::withMessages(['keepReason' => __('months.reason_needed')]);
            }
            $this->write($center, $month, $last + 1, $reason === '' ? null : $reason, $actor);

            return $last + 1;
        });
    }

    /** Keeps the month that has just ended, once, in every center that has families. Called when someone opens the site. */
    public function keepLastMonth(): void
    {
        $month = now()->startOfMonth()->subDay()->format('Y-m');
        if (Cache::get($flag = 'report-month-kept:'.$month) !== null) {
            return;
        }
        foreach (DB::table('centers')->pluck('id') as $center) {
            if (DataScope::everything(fn () => DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->doesntExist())) {
                continue;
            }
            $this->locked((int) $center, fn () => DB::table('report_months')->where('center_id', $center)->where('month', $month)->exists() || $this->write((int) $center, $month, 1, null, null));
        }
        Cache::put($flag, true, now()->addDay());
    }

    /** Two people at once never make two versions of the same month. */
    private function locked(int $center, \Closure $do): mixed
    {
        return Cache::lock('report-month:'.$center, 120)->block(30, $do);
    }

    private function write(int $center, string $month, int $version, ?string $reason, ?Account $actor): bool
    {
        $day = Carbon::parse($month.'-01')->endOfMonth()->toDateString();
        // The whole center, whoever is signed in: what each account may see of it is decided when it is read.
        DataScope::everything(fn () => DB::transaction(function () use ($center, $month, $version, $reason, $actor, $day) {
            $id = DB::table('report_months')->insertGetId(['center_id' => $center, 'month' => $month, 'version' => $version, 'as_of' => $day, 'reason' => $reason, 'created_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]);
            $moment = ReportMoment::parse($center, $day);
            $rows = DB::table('report_month_people')->insertUsing(['report_month_id', 'center_id', 'person_id', 'family_id', 'sex', 'birth_date', 'age', 'person_status_id', 'partner_program_id', 'city_id'],
                DB::query()->fromSub(Members::at($center, $moment), 'k')->selectRaw('?, ?, k.person_id, k.family_id, k.sex, k.birth_date, k.age, k.person_status_id, k.partner_program_id, k.city_id', [$id, $center]));
            $this->audit->record($actor?->id, 'reports.month_kept', 'succeeded', $center, 'report_months', (int) $id, array_values(array_filter([
                ['field' => 'month', 'after' => $month], ['field' => 'version', 'after' => $version], ['field' => 'rows', 'after' => $rows], $reason === null ? null : ['field' => 'reason', 'after' => $reason],
            ])));
        }));

        return true;
    }
}
