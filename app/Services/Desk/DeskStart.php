<?php

namespace App\Services\Desk;

use App\Models\Account;
use App\Services\Calendar\UnifiedCalendar;
use Illuminate\Support\Collection;

/**
 * "Start here" at the top of the desk: up to three things this account can do now, each with its reason, and the dates of today and
 * tomorrow. It only picks from the task list and the calendar; everything else stays in its card or page.
 */
final class DeskStart
{
    private const TASKS = 3;

    /** Only an announcement of a date; the dates have their own column. */
    private const DATES = ['visit_soon', 'slot_soon'];

    public function __construct(private UnifiedCalendar $calendar) {}

    /**
     * The most urgent task of each kind first, then the next urgent ones, shown by urgency. `more` = how many others of its kind wait.
     *
     * @param  list<array<string, mixed>>  $tasks  by urgency
     * @return list<array<string, mixed>>
     */
    public function tasks(array $tasks): array
    {
        // The same list can wait for two reasons; the more urgent one is enough.
        $mine = collect($tasks)->filter(fn ($t) => $t['mine'] && ! in_array($t['kind'], self::DATES, true))->unique('url');
        $first = $mine->unique('kind');

        return $first->union($mine)->take(self::TASKS)->sortKeys()
            ->map(fn ($t, $i) => $t + ['why' => self::why($t), 'more' => $first->has($i) && $first->count() >= self::TASKS ? $mine->where('kind', $t['kind'])->count() - 1 : 0])->values()->all();
    }

    private static function why(array $t): string
    {
        $ago = $t['days'] === null ? null : trans_choice('ago.days', $t['days'], ['count' => $t['days']]);

        return match ($t['kind']) {
            'visit_due' => $t['days'] === 0 ? __('desk.why_visit_today') : __('desk.why_visit_late', ['ago' => $ago]),
            'complaint_mine', 'complaint_unassigned' => match (true) {
                $t['follow_up'] !== null => __('desk.why_follow_up', ['date' => $t['follow_up']]),
                $ago === null => __('desk.why_complaint'),
                default => __('desk.why_complaint_since', ['ago' => $ago]),
            },
            'slot_overdue' => __('desk.why_slot_overdue', ['ago' => $ago]),
            'slot_unapproved' => __('desk.why_slot_unapproved', ['date' => $t['date']]),
            'receive' => __('desk.why_receive', ['n' => number_format($t['left'])]),
            default => __('desk.why_'.$t['kind']),
        };
    }

    /** @return array<string, Collection<int, object>> today and tomorrow (Y-m-d) => their dates, without what was cancelled */
    public function dates(Account $actor, int $center): array
    {
        $days = [now()->toDateString(), now()->addDay()->toDateString()];
        $events = $this->calendar->events($actor, $center, ...$days)->where('off', false)->groupBy('date');

        return array_combine($days, array_map(fn (string $day) => $events->get($day, collect()), $days));
    }
}
