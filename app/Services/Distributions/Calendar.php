<?php

namespace App\Services\Distributions;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Payouts\PartnerScope;
use App\Services\Transfer\Transforms;
use App\Support\Filters\Multi;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The distribution calendar: appointments are `distribution_slots` rows (one per partner list and time).
 * Reading needs distributions.view; every change distributions.manage, checked in the given center on each call.
 * A partner's own staff (payouts.partner) read the appointments of their partners only.
 * The reminders are computed when a page opens: there is no scheduler and nothing is sent.
 */
final class Calendar
{
    public const UPCOMING_DAYS = 7;

    public const MAX_TIMES = 20;

    public const UNAPPROVED_DAYS = 3;

    public const OVERDUE_AFTER_DAYS = 3;

    public const OVERDUE_WINDOW_DAYS = 60;

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private PartnerScope $scope) {}

    public function authorize(Account $actor, int $center, string $capability = 'distributions.view'): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    /** The appointments this account may read. */
    private function readable(Account $actor, int $center): Builder
    {
        AccountAccess::forget();
        if ($this->access->check($actor, $center, 'distributions.view')) {
            return $this->base($center);
        }
        abort_unless($this->access->check($actor, $center, 'payouts.partner'), 403);

        return $this->base($center)->whereIn('pa.id', $this->scope->partners($actor, $center));
    }

    private function base(int $center): Builder
    {
        return DB::table('distribution_slots as s')
            ->join('distribution_partners as dp', 'dp.id', '=', 's.distribution_partner_id')
            ->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->leftJoin('programs as pr', 'pr.id', '=', DB::raw('COALESCE(pp.program_id, d.program_id)'))
            ->where('s.center_id', $center)->where('dp.center_id', $center)->where('d.center_id', $center)
            ->whereNull('s.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at');
    }

    /** @param array{program?: mixed, partner?: mixed, distribution?: mixed} $filters */
    public function slots(Account $actor, int $center, string $from, string $to, array $filters = []): Collection
    {
        [$programs, $partners, $distributions] = array_map(fn (string $key) => Multi::ids($filters[$key] ?? null), ['program', 'partner', 'distribution']);

        return $this->rows($this->readable($actor, $center)->whereBetween('s.slot_date', [$from, $to])
            ->when($programs !== [], fn (Builder $q) => $q->whereIn('pr.id', $programs))
            ->when($partners !== [], fn (Builder $q) => $q->whereIn('pa.id', $partners))
            ->when($distributions !== [], fn (Builder $q) => $q->whereIn('d.id', $distributions)));
    }

    public function slot(Account $actor, int $center, int $id): object
    {
        $row = $this->rows($this->readable($actor, $center)->where('s.id', $id))->first();
        abort_if($row === null, 404);

        return $row;
    }

    private function rows(Builder $query): Collection
    {
        return $query->orderBy('s.slot_date')->orderByRaw('s.start_time IS NULL')->orderBy('s.start_time')->orderByRaw('COALESCE(pa.name_ar, dp.title)')->orderBy('s.id')
            ->select(['s.id', 's.distribution_partner_id', 's.slot_date', 's.slot_time', 's.start_time', 's.end_time', 's.location', 's.note',
                's.cancelled_at', 's.cancel_reason', 's.postponed_from', 'd.id as distribution_id', 'd.name as distribution', 'pa.id as partner_id',
                DB::raw('COALESCE(pa.name_ar, dp.title) as name_ar'), DB::raw('COALESCE(pa.name_en, dp.title) as name_en'), 'pr.code as program_code', 'dp.list_approved', 'dp.receipt_approved'])
            ->selectSub(DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at')->selectRaw('COUNT(*)'), 'families')
            ->get()->each(function (object $s): void {
                $s->slot_date = $s->slot_date === null ? null : substr($s->slot_date, 0, 10);
                $s->state = $s->receipt_approved ? 'receipt_approved' : ($s->list_approved ? 'approved' : 'draft');
                // Outside working hours is almost always an AM/PM slip in the desktop data: shown for review, never changed.
                $s->odd_hour = $s->start_time !== null && ($s->start_time < '08:00' || $s->start_time >= '19:00');
            });
    }

    /**
     * What needs attention today.
     *
     * @return array{upcoming: Collection, unapproved: Collection, overdue: Collection}
     */
    public function reminders(Account $actor, int $center): array
    {
        $this->authorize($actor, $center);
        $today = now()->startOfDay();
        $day = fn (int $offset) => $today->copy()->addDays($offset)->toDateString();
        $open = fn () => $this->base($center)->whereNull('s.cancelled_at')->whereNotNull('s.slot_date');

        $upcoming = $this->rows($open()->whereBetween('s.slot_date', [$day(0), $day(self::UPCOMING_DAYS)]));
        $unapproved = $upcoming->filter(fn ($s) => ! $s->list_approved && $s->slot_date <= $day(self::UNAPPROVED_DAYS))
            ->unique('distribution_partner_id')->values();
        // A list is overdue by its last appointment, not by the first of several.
        $late = $open()->where('dp.receipt_approved', false)->groupBy('s.distribution_partner_id')
            ->havingRaw('MAX(s.slot_date) < ? AND MAX(s.slot_date) >= ?', [$day(-self::OVERDUE_AFTER_DAYS), $day(-self::OVERDUE_WINDOW_DAYS)])
            ->pluck('s.distribution_partner_id');
        $overdue = $late->isEmpty() ? collect() : $this->rows($open()->whereIn('s.distribution_partner_id', $late->all()))
            ->sortByDesc('slot_date')->unique('distribution_partner_id')->values();

        return ['upcoming' => $upcoming, 'unapproved' => $unapproved, 'overdue' => $overdue];
    }

    /** Lists that have families, are still open and have no date at all, from distributions of the last OVERDUE_WINDOW_DAYS on. */
    public function undated(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('dp.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('dp.receipt_approved', false)
            ->whereRaw('COALESCE(d.distributed_on, d.created_at) >= ?', [now()->subDays(self::OVERDUE_WINDOW_DAYS)->toDateString()])
            ->whereExists(fn ($e) => $e->selectRaw('1')->from('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at'))
            ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('distribution_slots as s')->whereColumn('s.distribution_partner_id', 'dp.id')->whereNull('s.deleted_at')->whereNull('s.cancelled_at'))
            ->orderByDesc('d.distributed_on')->orderBy('dp.id')
            ->selectRaw('dp.id, d.id as distribution_id, d.name as distribution, COALESCE(pa.name_ar, dp.title) as name_ar, COALESCE(pa.name_en, dp.title) as name_en')->get();
    }

    /** Lists with something to do or coming up, across the account's centers: the sidebar counter. */
    public function badge(Account $actor): int
    {
        return $this->access->centers($actor, 'distributions.view')
            ->sum(fn ($center) => collect($this->reminders($actor, (int) $center->id))->flatten(1)->unique('distribution_partner_id')->count());
    }

    /** Recent distributions that have partner lists, for the add form and the filter. */
    public function distributions(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return DB::table('distributions as d')->where('d.center_id', $center)->whereNull('d.deleted_at')
            ->whereExists(fn ($e) => $e->from('distribution_partners as dp')->whereColumn('dp.distribution_id', 'd.id')->whereNull('dp.deleted_at'))
            ->orderByRaw('d.distributed_on IS NULL')->orderByDesc('d.distributed_on')->orderByDesc('d.id')->limit(60)->get(['d.id', 'd.name']);
    }

    public function lists(Account $actor, int $center, int $distribution): Collection
    {
        $this->authorize($actor, $center);

        return DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->leftJoin('programs as pr', 'pr.id', '=', DB::raw('COALESCE(pp.program_id, d.program_id)'))
            ->where('dp.center_id', $center)->where('dp.distribution_id', $distribution)->whereNull('dp.deleted_at')
            ->orderByRaw('COALESCE(pa.name_ar, dp.title)')->orderBy('dp.id')
            ->selectRaw('dp.id, COALESCE(pa.name_ar, dp.title) as name_ar, COALESCE(pa.name_en, dp.title) as name_en, pr.code as program_code')->get();
    }

    /** A distribution's appointments, grouped by partner list: what each partner already has. */
    public function dates(Account $actor, int $center, int $distribution): Collection
    {
        $this->authorize($actor, $center);

        return $this->rows($this->base($center)->where('d.id', $distribution)->whereNull('s.cancelled_at'))->groupBy('distribution_partner_id');
    }

    /**
     * The given times for each chosen list (normally one list). With several lists, each is `gap` minutes after the one before.
     *
     * @param  array<string, mixed>  $input  distribution, lists[], times[] of {date, start, end} (or one date/start/end), location, note, gap
     */
    public function add(Account $actor, int $center, array $input): int
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $rows = isset($input['times']) ? array_values((array) $input['times']) : [array_intersect_key($input, ['date' => 1, 'start' => 1, 'end' => 1])];
        if ($rows === [] || count($rows) > self::MAX_TIMES) {
            throw ValidationException::withMessages(['times' => __('calendar.errors.times', ['max' => self::MAX_TIMES])]);
        }
        $times = $errors = [];
        foreach ($rows as $n => $row) {
            try {
                $times[$n] = $this->clean((array) $row + ['location' => $input['location'] ?? '', 'note' => $input['note'] ?? '']);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $key => $messages) {
                    $errors[in_array($key, ['location', 'note'], true) || ! isset($input['times']) ? $key : "times.$n.$key"] = $messages[0];
                }
            }
        }
        $ids = array_values(array_unique(array_map('intval', array_filter((array) ($input['lists'] ?? [])))));
        $gap = (int) ($input['gap'] ?? 0);
        $allowed = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->where('d.id', (int) ($input['distribution'] ?? 0))->where('d.center_id', $center)->where('dp.center_id', $center)
            ->whereNull('d.deleted_at')->whereNull('dp.deleted_at')->whereIn('dp.id', $ids ?: [0])->pluck('dp.id');
        if ($ids === [] || $allowed->count() !== count($ids)) {
            $errors['lists'] = __('calendar.errors.lists');
        }
        if ($gap < 0 || $gap > 240) {
            $errors['gap'] = __('calendar.errors.gap');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        foreach ($times as $v) {
            $last = max($this->minutes($v['start_time']), $this->minutes($v['end_time'] ?? $v['start_time']));
            if ($last + $gap * (count($ids) - 1) >= 24 * 60) {
                throw ValidationException::withMessages(['gap' => __('calendar.errors.past_midnight')]);
            }
        }

        return DB::transaction(function () use ($actor, $center, $ids, $gap, $times): int {
            $added = 0;
            foreach ($times as $n => $v) {
                foreach ($ids as $i => $list) {
                    $data = $v;
                    $data['start_time'] = $this->clock($this->minutes($v['start_time']) + $gap * $i);
                    $data['end_time'] = $v['end_time'] === null ? null : $this->clock($this->minutes($v['end_time']) + $gap * $i);
                    $data['slot_time'] = self::label($data['start_time']);
                    // The same partner twice at the same moment is a double entry, also between two rows of this form.
                    if (DB::table('distribution_slots')->where('distribution_partner_id', $list)->where('slot_date', $data['slot_date'])
                        ->where('start_time', $data['start_time'])->whereNull('deleted_at')->whereNull('cancelled_at')->exists()) {
                        throw ValidationException::withMessages(["times.$n.start" => __('calendar.errors.duplicate')]);
                    }
                    $id = (int) DB::table('distribution_slots')->insertGetId($data + ['center_id' => $center, 'distribution_partner_id' => $list,
                        'created_at' => now(), 'created_by' => $actor->id, 'updated_at' => now(), 'updated_by' => $actor->id]);
                    $this->audit->record($actor->id, 'distributions.slot_added', 'succeeded', $center, 'distribution_slots', $id, AccountAuditTrail::changes([], $data));
                    $added++;
                }
            }

            return $added;
        });
    }

    /** @param array<string, mixed> $input date, start, end, location, note */
    public function update(Account $actor, int $center, int $slot, array $input): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $this->change($actor, $center, $slot, function (object $before) use ($input): array {
            // A desktop time the calendar could not read may stay empty while the rest is edited.
            $data = $this->clean($input, $before->start_time === null);
            if ($data['start_time'] !== null && $data['start_time'] !== $before->start_time) {
                $data['slot_time'] = self::label($data['start_time']);
            }

            return $data + $this->postponed($before, $data['slot_date']);
        });
    }

    /** Drag and drop: the same appointment on another day. */
    public function move(Account $actor, int $center, int $slot, string $date): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $this->date($date, 'date');
        $this->change($actor, $center, $slot, fn (object $before): array => ['slot_date' => $date] + $this->postponed($before, $date));
    }

    public function cancel(Account $actor, int $center, int $slot, string $reason): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('calendar.errors.reason')]);
        }
        $this->change($actor, $center, $slot, fn (): array => ['cancelled_at' => now(), 'cancel_reason' => $reason]);
    }

    public function restore(Account $actor, int $center, int $slot): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $this->change($actor, $center, $slot, fn (): array => ['cancelled_at' => null, 'cancel_reason' => null]);
    }

    /** "10:00 AM", the desktop's way of writing a time (printed lists and reports read this text). */
    public static function label(string $clock): string
    {
        return date('h:i A', strtotime($clock));
    }

    private function change(Account $actor, int $center, int $slot, callable $data): void
    {
        DB::transaction(function () use ($actor, $center, $slot, $data): void {
            $before = $this->base($center)->where('s.id', $slot)->lockForUpdate()->first(['s.*']);
            abort_if($before === null, 404);
            $before->slot_date = $before->slot_date === null ? null : substr($before->slot_date, 0, 10);
            $new = $data($before);
            $changes = AccountAuditTrail::changes($before, $new);
            if ($changes === null) {
                return;
            }
            DB::table('distribution_slots')->where('id', $slot)->update($new + ['updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'distributions.slot_updated', 'succeeded', $center, 'distribution_slots', $slot, $changes);
        });
    }

    private function postponed(object $before, string $date): array
    {
        return $before->slot_date === null || $before->slot_date === $date ? [] : ['postponed_from' => $before->slot_date];
    }

    private function date(string $date, string $key): void
    {
        [$value, $problem] = Transforms::apply('date', $date);
        if ($value !== $date || $problem !== null || $date < '2000-01-01' || $date > '2100-12-31') {
            throw ValidationException::withMessages([$key => __('calendar.errors.date')]);
        }
    }

    /** @return array{slot_date: string, start_time: ?string, end_time: ?string, location: ?string, note: ?string} */
    private function clean(array $input, bool $startOptional = false): array
    {
        $text = fn (string $key) => trim(preg_replace('/\s+/u', ' ', (string) ($input[$key] ?? '')));
        [$date, $start, $end] = [$text('date'), $text('start'), $text('end')];
        $this->date($date, 'date');
        $from = Transforms::clock($start);
        $to = Transforms::clock($end);
        $errors = [];
        if ($from === null && ! ($startOptional && $start === '')) {
            $errors['start'] = __('calendar.errors.start');
        }
        if ($end !== '' && ($to === null || ($from !== null && $to <= $from))) {
            $errors['end'] = __('calendar.errors.end');
        }
        foreach (['location' => 150, 'note' => 255] as $key => $max) {
            if (mb_strlen($text($key)) > $max) {
                $errors[$key] = __('calendar.errors.too_long', ['max' => $max]);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['slot_date' => $date, 'start_time' => $from, 'end_time' => $to, 'location' => $text('location') ?: null, 'note' => $text('note') ?: null];
    }

    private function minutes(string $clock): int
    {
        return (int) substr($clock, 0, 2) * 60 + (int) substr($clock, 3, 2);
    }

    private function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
