<?php

namespace App\Services\Visits;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Families\FamilyAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Visit records (T13): scheduling, cancelling and completing a visit with the desktop's rules, its two volunteers plus other
 * visitors, up to three links and the story. Every write is checked against the visit's center and audited.
 */
final class VisitService
{
    public const STATES = ['scheduled', 'done', 'cancelled', 'cancelled_final'];

    /** M&E rounds offered for new visits (the desktop's "M&E - 0..3"); older rounds stay readable. */
    public const ME_ROUNDS = [0, 1, 2, 3];

    public const LINKS = 3;

    public function __construct(private AccountAccess $access, private FamilyAccess $families, private AccountAuditTrail $audit) {}

    public function authorize(Account $actor, int $center, string $capability): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    public function find(Account $actor, int $center, int $id, string $capability = 'visits.view', bool $lock = false): object
    {
        $this->authorize($actor, $center, $capability);
        $query = DB::table('visits')->where('center_id', $center)->where('id', $id)->whereNull('deleted_at');
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($row === null, 404);

        return $row;
    }

    /** A read projection for the visit page: no Eloquent object reaches the browser. */
    public function profile(Account $actor, int $center, int $id): array
    {
        $visit = (array) $this->find($actor, $center, $id);
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
        $type = DB::table('visit_types')->where('id', $visit['visit_type_id'])->first(['id', 'code', 'name_ar', 'name_en']);
        $family = DB::table('families')->where('center_id', $center)->where('id', $visit['family_id'])->first(['id', 'code', 'deleted_at']);
        $visitors = DB::table('visit_visitors as vv')->join('visitors as v', 'v.id', '=', 'vv.visitor_id')->where('vv.center_id', $center)
            ->where('vv.visit_id', $id)->whereNull('vv.deleted_at')->orderBy('vv.position')->get(['vv.position', 'v.id', 'v.name_ar', 'v.name_en'])
            ->map(fn ($r) => ['position' => (int) $r->position, 'id' => (int) $r->id, 'name' => $r->$name ?: $r->name_ar])->all();
        $links = DB::table('visit_links')->where('center_id', $center)->where('visit_id', $id)->whereNull('deleted_at')->orderBy('position')
            ->get(['position', 'url'])->map(fn ($r) => ['position' => (int) $r->position, 'url' => $r->url])->all();
        $copied = $visit['copied_from_visit_id'] ? DB::table('visits')->where('center_id', $center)->where('id', $visit['copied_from_visit_id'])->value('name') : null;

        return ['visit' => $visit, 'type' => $type ? (array) $type + ['name' => $type->$name ?: $type->name_ar] : null,
            'family' => $family ? (array) $family : null, 'visitors' => $visitors, 'links' => $links, 'copied_from' => $copied];
    }

    /** Active visit types and volunteers, plus inactive ones the visit already uses so they stay selectable. */
    public function lookups(Account $actor, int $center, ?object $visit = null): array
    {
        $this->authorize($actor, $center, 'visits.manage');
        $used = $visit ? DB::table('visit_visitors')->where('center_id', $center)->where('visit_id', $visit->id)->whereNull('deleted_at')->pluck('visitor_id')->all() : [];

        return [
            'types' => DB::table('visit_types')->where(fn ($q) => $q->where('is_active', true)->when($visit, fn ($q) => $q->orWhere('id', $visit->visit_type_id)))
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_ar', 'name_en', 'is_active'])->map(fn ($r) => (array) $r)->all(),
            'visitors' => DB::table('visitors')->where('center_id', $center)->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $used ?: [0]))
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /** The form values of a saved visit, in the shape save() accepts. */
    public function form(Account $actor, int $center, int $id): array
    {
        $p = $this->profile($actor, $center, $id);
        $v = $p['visit'];
        $visitors = collect($p['visitors'])->keyBy('position');
        $links = collect($p['links'])->keyBy('position');

        return ['family_id' => (int) $v['family_id'], 'visit_type_id' => (int) $v['visit_type_id'], 'name' => (string) $v['name'],
            'me_round' => $v['me_round'] === null ? '' : (string) $v['me_round'], 'state' => $v['state'],
            'scheduled_on' => (string) $v['scheduled_on'], 'scheduled_time' => (string) $v['scheduled_time'],
            'visited_on' => (string) $v['visited_on'], 'cancel_reason' => (string) $v['cancel_reason'], 'story' => (string) $v['story'],
            'visitor_1' => (string) ($visitors[1]['id'] ?? ''), 'visitor_2' => (string) ($visitors[2]['id'] ?? ''), 'other_visitors' => (string) $v['other_visitors'],
            'link_1' => (string) ($links[1]['url'] ?? ''), 'link_2' => (string) ($links[2]['url'] ?? ''), 'link_3' => (string) ($links[3]['url'] ?? '')];
    }

    /** $id = null schedules a new visit for $input['family_id']. Returns the visit id. */
    public function save(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center, 'visits.manage');

        return DB::transaction(function () use ($actor, $center, $id, $input) {
            $before = $id === null ? null : $this->find($actor, $center, $id, 'visits.manage', true);
            $familyId = $before ? (int) $before->family_id : (int) ($input['family_id'] ?? 0);
            if (! $before) {
                abort_if($familyId <= 0, 422);
                $this->families->find($actor, $center, $familyId, 'families.view', true);
            }
            [$data, $visitors, $links] = $this->clean($center, $familyId, $before, $input);
            $oldVisitors = $before ? DB::table('visit_visitors')->where('center_id', $center)->where('visit_id', $id)->whereNull('deleted_at')->pluck('visitor_id', 'position')->all() : [];
            $oldLinks = $before ? DB::table('visit_links')->where('center_id', $center)->where('visit_id', $id)->whereNull('deleted_at')->pluck('url', 'position')->all() : [];
            $changes = AccountAuditTrail::changes($before ? (array) $before : [], $data) ?? [];
            foreach ([1, 2] as $p) {
                if ((int) ($oldVisitors[$p] ?? 0) !== (int) ($visitors[$p] ?? 0)) {
                    $changes[] = ['field' => 'visitor_'.$p, 'from' => $oldVisitors[$p] ?? null, 'to' => $visitors[$p] ?? null];
                }
            }
            foreach (range(1, self::LINKS) as $p) {
                if (($oldLinks[$p] ?? null) !== ($links[$p] ?? null)) {
                    $changes[] = ['field' => 'link_'.$p, 'from' => $oldLinks[$p] ?? null, 'to' => $links[$p] ?? null];
                }
            }
            if ($before && $changes === []) {
                return $id;
            }
            $stamp = ['updated_by' => $actor->id, 'updated_at' => now()];
            if ($id === null) {
                $id = (int) DB::table('visits')->insertGetId($data + ['center_id' => $center, 'family_id' => $familyId, 'created_by' => $actor->id, 'created_at' => now()] + $stamp);
            } else {
                DB::table('visits')->where('center_id', $center)->where('id', $id)->update($data + $stamp);
            }
            $this->syncVisitors($center, $id, $actor, $visitors);
            $this->sync('visit_links', 'url', $center, $id, $actor, $oldLinks, $links);
            $this->audit->record($actor->id, $before ? 'visits.updated' : 'visits.created', 'succeeded', $center, 'visits', $id, $changes ?: null);

            return $id;
        });
    }

    /** Soft delete: the visit and everything recorded in it stay in the database. */
    public function delete(Account $actor, int $center, int $id): void
    {
        DB::transaction(function () use ($actor, $center, $id) {
            $visit = $this->find($actor, $center, $id, 'visits.delete', true);
            DB::table('visits')->where('center_id', $center)->where('id', $id)->update(['deleted_at' => now(), 'updated_by' => $actor->id, 'updated_at' => now()]);
            $this->audit->record($actor->id, 'visits.deleted', 'succeeded', $center, 'visits', $id, ['family_id' => (int) $visit->family_id, 'name' => $visit->name]);
        });
    }

    /** Validates with the desktop's rules; only the visit's own fields are written. */
    private function clean(int $center, int $familyId, ?object $before, array $input): array
    {
        $text = fn (string $key, int $max) => ($v = trim((string) ($input[$key] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $errors = [];
        $typeId = (int) ($input['visit_type_id'] ?? ($before->visit_type_id ?? 0));
        $type = DB::table('visit_types')->where('id', $typeId)->first(['id', 'code', 'is_active']);
        if (! $type || (! $type->is_active && (int) ($before->visit_type_id ?? 0) !== $typeId)) {
            $errors['visit_type_id'] = __('visits.errors.type');
        }
        $state = (string) ($input['state'] ?? 'scheduled');
        if (! in_array($state, self::STATES, true)) {
            $errors['state'] = __('visits.errors.state');
        }
        $date = function (string $key) use ($input, &$errors) {
            $v = trim((string) ($input[$key] ?? ''));
            if ($v === '') {
                return null;
            }
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            if (! $d || $d->format('Y-m-d') !== $v || $v < '1990-01-01' || $v > now()->addYears(5)->format('Y-m-d')) {
                $errors[$key] = __('visits.errors.date');

                return null;
            }

            return $v;
        };
        $scheduled = $date('scheduled_on');
        $visited = $date('visited_on');
        $time = trim((string) ($input['scheduled_time'] ?? ''));
        // A time typed in the desktop stays as it was unless it is changed.
        if ($time !== '' && $time !== (string) ($before->scheduled_time ?? '') && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $errors['scheduled_time'] = __('visits.errors.time');
        }
        if ($scheduled === null && ! isset($errors['scheduled_on'])) {
            $errors['scheduled_on'] = __('visits.errors.scheduled_required');
        }
        $reason = $text('cancel_reason', 255);
        if (in_array($state, ['scheduled', 'cancelled', 'cancelled_final'], true) && $visited !== null) {
            $errors['visited_on'] = __('visits.errors.no_visit_date');
        }
        if (in_array($state, ['cancelled', 'cancelled_final'], true) && $reason === null) {
            $errors['cancel_reason'] = __('visits.errors.reason_required');
        }
        if ($state === 'done') {
            if ($visited === null && ! isset($errors['visited_on'])) {
                $errors['visited_on'] = __('visits.errors.visit_date_required');
            } elseif ($visited !== null && $scheduled !== null && $visited < $scheduled) {
                $errors['visited_on'] = __('visits.errors.before_schedule');
            } elseif ($visited !== null && $visited > now()->format('Y-m-d')) {
                $errors['visited_on'] = __('visits.errors.future_visit');
            }
        }
        $round = null;
        $name = $text('name', 60);
        if ($type?->code === 'me') {
            $raw = trim((string) ($input['me_round'] ?? ''));
            $kept = $before && $before->me_round !== null && (string) $before->me_round === $raw;
            if ($raw === '' || ! ctype_digit($raw) || (! in_array((int) $raw, self::ME_ROUNDS, true) && ! $kept)) {
                $errors['me_round'] = __('visits.errors.round');
            } else {
                $round = (int) $raw;
                $name = 'M&E - '.$round;
                $taken = DB::table('visits')->where('center_id', $center)->where('family_id', $familyId)->where('visit_type_id', $type->id)
                    ->where('me_round', $round)->whereNull('deleted_at')->when($before, fn ($q) => $q->where('id', '!=', $before->id))->exists();
                if ($taken && ! ($before && (int) $before->me_round === $round)) {
                    $errors['me_round'] = __('visits.errors.round_taken');
                }
            }
        } elseif ($name === null && $type) {
            $name = DB::table('visit_types')->where('id', $type->id)->value('name_en');
        }
        $visitors = [];
        foreach ([1, 2] as $p) {
            $v = (int) ($input['visitor_'.$p] ?? 0);
            if ($v > 0) {
                $ok = DB::table('visitors')->where('center_id', $center)->where('id', $v)->where(fn ($q) => $q->where('is_active', true)
                    ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('visit_visitors')->where('visit_id', $before->id ?? 0)->whereColumn('visitor_id', 'visitors.id')->whereNull('deleted_at')))->exists();
                $ok ? $visitors[$p] = $v : $errors['visitor_'.$p] = __('visits.errors.visitor');
            }
        }
        if (isset($visitors[1], $visitors[2]) && $visitors[1] === $visitors[2]) {
            $errors['visitor_2'] = __('visits.errors.same_visitor');
        }
        $links = [];
        foreach (range(1, self::LINKS) as $p) {
            $url = $text('link_'.$p, 500);
            if ($url !== null) {
                $valid = filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
                $valid ? $links[$p] = $url : $errors['link_'.$p] = __('visits.errors.link');
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [['visit_type_id' => $type->id, 'name' => $name, 'me_round' => $round, 'state' => $state, 'scheduled_on' => $scheduled,
            'scheduled_time' => $time === '' ? null : $time, 'visited_on' => $visited, 'cancel_reason' => $reason,
            'story' => $text('story', 65000), 'other_visitors' => $text('other_visitors', 150)], $visitors, $links];
    }

    /** visit_visitors is unique per (visit, volunteer): a removed volunteer's row is soft-deleted and comes back if they are chosen again. */
    private function syncVisitors(int $center, int $visit, Account $actor, array $new): void
    {
        $rows = DB::table('visit_visitors')->where('center_id', $center)->where('visit_id', $visit)->get(['id', 'visitor_id', 'position', 'deleted_at'])->keyBy('visitor_id');
        $stamp = ['updated_by' => $actor->id, 'updated_at' => now()];
        foreach ($rows as $row) {
            if ($row->deleted_at === null && ! in_array((int) $row->visitor_id, $new, true)) {
                DB::table('visit_visitors')->where('id', $row->id)->update(['deleted_at' => now()] + $stamp);
            }
        }
        foreach ($new as $position => $visitor) {
            $row = $rows[$visitor] ?? null;
            if ($row === null) {
                DB::table('visit_visitors')->insert(['center_id' => $center, 'visit_id' => $visit, 'visitor_id' => $visitor, 'position' => $position, 'created_by' => $actor->id, 'created_at' => now()] + $stamp);
            } elseif ($row->deleted_at !== null || (int) $row->position !== $position) {
                DB::table('visit_visitors')->where('id', $row->id)->update(['position' => $position, 'deleted_at' => null] + $stamp);
            }
        }
    }

    /** Position rows: a changed or cleared position soft-deletes its old row, so history stays. */
    private function sync(string $table, string $column, int $center, int $visit, Account $actor, array $old, array $new): void
    {
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $position) {
            if (($old[$position] ?? null) == ($new[$position] ?? null)) {
                continue;
            }
            if (isset($old[$position])) {
                DB::table($table)->where('center_id', $center)->where('visit_id', $visit)->where('position', $position)->whereNull('deleted_at')
                    ->update(['deleted_at' => now(), 'updated_by' => $actor->id, 'updated_at' => now()]);
            }
            if (isset($new[$position])) {
                DB::table($table)->insert(['center_id' => $center, 'visit_id' => $visit, 'position' => $position, $column => $new[$position],
                    'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}
