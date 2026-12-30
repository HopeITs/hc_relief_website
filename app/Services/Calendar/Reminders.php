<?php

namespace App\Services\Calendar;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Payouts\PartnerScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reminders and meetings (R23). A private one is seen by its writer only; one for the team by every account of the center except a
 * partner's own staff. The writer changes it; a team one also by who manages the accounts, so it does not outlive a leaver.
 */
final class Reminders
{
    public const REPEATS = ['weekly', 'monthly'];

    /** Writing for everybody needs one of these: an account that only reads keeps reminders for itself. */
    private const TEAM = ['families.manage', 'visits.manage', 'distributions.manage', 'complaints.manage', 'payouts.approve', 'accounts.manage'];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private PartnerScope $scope) {}

    public function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        abort_unless($this->access->anyCenters($actor)->contains('id', $center), 403);
    }

    public function mayTell(Account $actor, int $center): bool
    {
        return collect(self::TEAM)->contains(fn (string $c) => $this->access->check($actor, $center, $c));
    }

    private function visible(Account $actor, int $center): Builder
    {
        $partner = $this->scope->restricted($actor, $center);

        return DB::table('calendar_reminders as r')->leftJoin('accounts as a', 'a.id', '=', 'r.account_id')->where('r.center_id', $center)->whereNull('r.deleted_at')
            ->where(fn (Builder $q) => $q->where('r.account_id', $actor->id)->when(! $partner, fn (Builder $w) => $w->orWhere('r.audience', 'team')))
            ->select('r.*', 'a.name as writer');
    }

    private function prepared(Account $actor, int $center, object $row): object
    {
        foreach (['remind_on', 'repeat_until'] as $key) {
            $row->$key = $row->$key === null ? null : substr($row->$key, 0, 10);
        }
        $row->own = (int) $row->account_id === (int) $actor->id || ($row->audience === 'team' && $this->access->check($actor, $center, 'accounts.manage'));

        return $row;
    }

    public function find(Account $actor, int $center, int $id): object
    {
        $this->authorize($actor, $center);
        $row = $this->visible($actor, $center)->where('r.id', $id)->first();
        abort_if($row === null, 404);

        return $this->prepared($actor, $center, $row);
    }

    /** One row for each day a reminder falls on, `on` being that day. @return Collection<int, object> */
    public function between(Account $actor, int $center, string $from, string $to): Collection
    {
        $this->authorize($actor, $center);
        $rows = $this->visible($actor, $center)->where('r.remind_on', '<=', $to)
            ->where(fn (Builder $q) => $q->where('r.remind_on', '>=', $from)->orWhere(fn (Builder $w) => $w->whereNotNull('r.repeats')
                ->where(fn (Builder $u) => $u->whereNull('r.repeat_until')->orWhere('r.repeat_until', '>=', $from))))->orderBy('r.id')->get();

        return $rows->flatMap(function (object $row) use ($actor, $center, $from, $to): array {
            $row = $this->prepared($actor, $center, $row);

            return array_map(fn (string $day) => (object) ((array) $row + ['on' => $day]), self::days($row, $from, $to));
        })->values();
    }

    /** @return list<string> */
    private static function days(object $row, string $from, string $to): array
    {
        if ($row->repeats === null) {
            return $row->remind_on >= $from && $row->remind_on <= $to ? [$row->remind_on] : [];
        }
        $first = CarbonImmutable::parse($row->remind_on);
        $start = CarbonImmutable::parse(max($from, $row->remind_on));
        $last = min($to, $row->repeat_until ?? $to);
        // Counted from the first day, so the 31st stays the 31st after a shorter month.
        $n = $row->repeats === 'weekly' ? intdiv((int) $first->diffInDays($start), 7) : max(0, ($start->year - $first->year) * 12 + $start->month - $first->month);
        $days = [];
        while (true) {
            $day = ($row->repeats === 'weekly' ? $first->addDays(7 * $n) : $first->addMonthsNoOverflow($n))->toDateString();
            if ($day > $last) {
                return $days;
            }
            if ($day >= $from) {
                $days[] = $day;
            }
            $n++;
        }
    }

    /** @param array<string, mixed> $input title, date, start, note, repeats, until, audience */
    public function save(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center);
        $data = $this->clean($actor, $center, $input);

        return DB::transaction(function () use ($actor, $center, $id, $data): int {
            $stamp = ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($id === null) {
                $id = (int) DB::table('calendar_reminders')->insertGetId($data + $stamp + ['center_id' => $center, 'account_id' => $actor->id, 'created_at' => now(), 'created_by' => $actor->id]);
                $this->log($actor, $center, 'calendar.reminder_added', $id, null, $data);

                return $id;
            }
            $before = $this->mine($actor, $center, $id);
            DB::table('calendar_reminders')->where('id', $id)->update($data + $stamp);
            $this->log($actor, $center, 'calendar.reminder_updated', $id, $before, $data);

            return $id;
        });
    }

    /** Dragged to another day. One that repeats is changed from its own window, where the whole series is seen. */
    public function move(Account $actor, int $center, int $id, string $date): void
    {
        $this->authorize($actor, $center);
        DB::transaction(function () use ($actor, $center, $id, $date): void {
            $before = $this->mine($actor, $center, $id);
            if (! self::isDay($date) || $before->repeats !== null) {
                throw ValidationException::withMessages(['date' => __($before->repeats === null ? 'calendar.errors.date' : 'calendar.errors.repeated')]);
            }
            DB::table('calendar_reminders')->where('id', $id)->update(['remind_on' => $date, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->log($actor, $center, 'calendar.reminder_updated', $id, $before, ['remind_on' => $date]);
        });
    }

    public function delete(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center);
        DB::transaction(function () use ($actor, $center, $id): void {
            $before = $this->mine($actor, $center, $id);
            DB::table('calendar_reminders')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->log($actor, $center, 'calendar.reminder_deleted', $id, $before, []);
        });
    }

    private function mine(Account $actor, int $center, int $id): object
    {
        DB::table('calendar_reminders')->where('id', $id)->lockForUpdate()->first(['id']);
        $row = $this->find($actor, $center, $id);
        abort_unless($row->own, 403);

        return $row;
    }

    /** What a private reminder says stays private: the record keeps that it was written, not its words. */
    private function log(Account $actor, int $center, string $event, int $id, ?object $before, array $data): void
    {
        $team = ($before->audience ?? 'team') === 'team' && ($data['audience'] ?? 'team') === 'team';
        $this->audit->record($actor->id, $event, 'succeeded', $center, 'calendar_reminders', $id, $team && $data !== [] ? AccountAuditTrail::changes($before ?? [], $data) : null);
    }

    public static function isDay(string $date): bool
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $day !== false && $day->format('Y-m-d') === $date && $date >= '2000-01-01' && $date <= '2100-12-31';
    }

    private function clean(Account $actor, int $center, array $input): array
    {
        $text = fn (string $key) => trim((string) preg_replace('/\s+/u', ' ', is_scalar($input[$key] ?? '') ? (string) ($input[$key] ?? '') : ''));
        [$title, $note, $date, $time, $repeats, $until] = array_map($text, ['title', 'note', 'date', 'start', 'repeats', 'until']);
        $errors = [];
        if ($title === '' || mb_strlen($title) > 150) {
            $errors['title'] = __($title === '' ? 'calendar.errors.title' : 'calendar.errors.too_long', ['max' => 150]);
        }
        if (mb_strlen($note) > 255) {
            $errors['note'] = __('calendar.errors.too_long', ['max' => 255]);
        }
        if (! self::isDay($date)) {
            $errors['date'] = __('calendar.errors.date');
        }
        if ($time !== '' && preg_match('/\A([01]\d|2[0-3]):[0-5]\d\z/', $time) !== 1) {
            $errors['start'] = __('calendar.errors.time');
        }
        if ($repeats !== '' && ! in_array($repeats, self::REPEATS, true)) {
            $errors['repeats'] = __('calendar.errors.choice');
        }
        if ($repeats !== '' && $until !== '' && (! self::isDay($until) || $until < $date)) {
            $errors['until'] = __('calendar.errors.until');
        }
        $audience = $text('audience') === 'team' ? 'team' : 'me';
        if ($audience === 'team' && ! $this->mayTell($actor, $center)) {
            $errors['audience'] = __('calendar.errors.choice');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['title' => $title, 'note' => $note ?: null, 'remind_on' => $date, 'start_time' => $time ?: null, 'repeats' => $repeats ?: null,
            'repeat_until' => $repeats !== '' && $until !== '' ? $until : null, 'audience' => $audience];
    }
}
