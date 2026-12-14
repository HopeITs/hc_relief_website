<?php

namespace App\Services\Audit;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Exports\SpreadsheetWriter;
use App\Support\Filters\Multi;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * T25: read and filter the new audit trail (account_audit_events) and the archived desktop log (legacy_audit_log).
 * Read only: events are written by the module that does the work (AccountAuditTrail). Needs audit.view in the center;
 * the file export also needs reports.export and is itself audited (`exports.audit`).
 */
final class AuditLog
{
    public const SOURCES = ['events', 'legacy'];

    public const OUTCOMES = ['succeeded', 'denied', 'failed'];

    public const MAX_EXPORT = 50000;

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private SpreadsheetWriter $writer) {}

    public function canView(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'audit.view');
    }

    public function canExport(Account $actor, int $center): bool
    {
        return $this->canView($actor, $center) && $this->access->check($actor, $center, 'reports.export');
    }

    /** @return list<string> the modules (first part of the event name) found in the center's events */
    public function modules(Account $actor, int $center): array
    {
        abort_unless($this->canView($actor, $center), 403);

        return $this->events($center)->selectRaw("DISTINCT SUBSTRING_INDEX(e.event_type, '.', 1) as module")->orderBy('module')->pluck('module')->all();
    }

    /** @return Collection<int, object{id:int, name:string}> accounts that appear in the center's events or legacy log */
    public function actors(Account $actor, int $center)
    {
        abort_unless($this->canView($actor, $center), 403);
        $ids = $this->events($center)->whereNotNull('e.account_id')->distinct()->pluck('e.account_id')
            // asked from the side of the few accounts: reading the distinct accounts of the whole desktop log took seconds
            ->merge(DB::table('accounts as a')->whereRaw('(SELECT l.id FROM legacy_audit_log l WHERE l.account_id = a.id AND l.center_id = ? LIMIT 1) IS NOT NULL', [$center])->pluck('a.id'))->unique()->values();

        return DB::table('accounts')->whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
    }

    /** @param array<string, mixed> $f source, from, to, module, outcome, account, q */
    public function page(Account $actor, int $center, array $f, int $perPage = 25): LengthAwarePaginator
    {
        abort_unless($this->canView($actor, $center), 403);

        return $this->query($center, $f)->paginate($perPage);
    }

    /** The rows the export writes: same filters as the screen, capped. */
    public function rows(Account $actor, int $center, array $f): array
    {
        abort_unless($this->canView($actor, $center), 403);

        return $this->query($center, $f)->limit(self::MAX_EXPORT + 1)->get()->all();
    }

    public function download(Account $actor, int $center, array $f, string $format): StreamedResponse
    {
        if (! $this->canExport($actor, $center)) {
            $this->audit->record($actor->id, 'exports.audit', 'denied', $center);
            abort(403);
        }
        $legacy = ($f['source'] ?? 'events') === 'legacy';
        // Counted before anything is read: the desktop log alone is far larger than a file may be.
        $query = $this->query($center, $f);
        $count = (clone $query)->reorder()->count();
        if ($count > self::MAX_EXPORT) {
            $this->audit->record($actor->id, 'exports.audit', 'failed', $center);
            abort(422, __('tables.export_too_large', ['max' => number_format(self::MAX_EXPORT)]));
        }
        $this->audit->record($actor->id, 'exports.audit', 'succeeded', $center, null, null, [['field' => 'source', 'after' => $legacy ? 'legacy' : 'events'], ['field' => 'rows', 'after' => $count]]);
        // the desktop's raw SQL text is long and is not part of the file
        $legacy && $query->select('l.occurred_on', 'l.legacy_username', 'l.screen', 'l.action', 'l.affected_id', 'l.details', 'l.additional_details', 'a.name as account_name');

        $heads = $legacy
            ? [__('audit.date'), __('audit.legacy_user'), __('audit.account'), __('audit.screen'), __('audit.action'), __('audit.affected'), __('audit.details')]
            : [__('audit.when'), __('audit.account'), __('audit.event'), __('audit.outcome'), __('audit.subject'), __('audit.details'), 'IP'];
        $body = (function () use ($query, $legacy) {
            foreach ($query->cursor() as $r) {
                yield $legacy
                    ? [$r->occurred_on, $r->legacy_username, $r->account_name, $r->screen, $r->action, $r->affected_id, trim($r->details.' '.$r->additional_details)]
                    : [$r->occurred_at, $r->account_name, $r->event_type, $r->outcome, $r->subject_type ? $r->subject_type.' #'.$r->subject_id : '', $this->summary($r->details), $r->ip];
            }
        })();

        return $this->writer->stream($format, 'audit-'.($legacy ? 'legacy' : 'events'), __('audit.title'), $heads, $body, rightToLeft: app()->getLocale() === 'ar');
    }

    /** One line for a details JSON: "field: before → after". */
    public function summary(?string $json): string
    {
        $items = $json === null ? [] : (json_decode($json, true) ?: []);
        $parts = [];
        foreach ($items as $i) {
            $parts[] = ($i['field'] ?? '').(($i['hidden'] ?? false) ? ': *' : (array_key_exists('after', $i) || array_key_exists('before', $i) ? ': '.($i['before'] ?? '—').' → '.($i['after'] ?? '—') : ''));
        }

        return implode('; ', $parts);
    }

    /** Events of the center, plus sign-ins (no center) of accounts that hold any grant in it. */
    private function events(int $center): Builder
    {
        $members = DB::table('account_center_capabilities')->where('center_id', $center)->select('account_id');

        return DB::table('account_audit_events as e')->leftJoin('accounts as a', 'a.id', '=', 'e.account_id')
            ->where(fn ($q) => $q->where('e.center_id', $center)->orWhere(fn ($n) => $n->whereNull('e.center_id')->whereIn('e.account_id', $members)));
    }

    private function query(int $center, array $f): Builder
    {
        $like = fn (string $v) => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr(trim($v), 0, 100)).'%';
        $from = $this->date($f['from'] ?? null);
        $to = $this->date($f['to'] ?? null);
        $accounts = Multi::ids($f['account'] ?? null);
        $modules = Multi::clean($f['module'] ?? null);
        $outcomes = array_values(array_intersect(Multi::clean($f['outcome'] ?? null), self::OUTCOMES));
        $q = trim((string) ($f['q'] ?? ''));

        if (($f['source'] ?? 'events') === 'legacy') {
            $query = DB::table('legacy_audit_log as l')->leftJoin('accounts as a', 'a.id', '=', 'l.account_id')->where('l.center_id', $center)
                ->select('l.id', 'l.occurred_on', 'l.legacy_username', 'l.screen', 'l.action', 'l.affected_id', 'l.details', 'l.additional_details', 'l.sql_text', 'a.name as account_name');
            $from && $query->where('l.occurred_on', '>=', $from);
            $to && $query->where('l.occurred_on', '<=', $to);
            $accounts !== [] && $query->whereIn('l.account_id', $accounts);
            $modules !== [] && $query->whereIn('l.screen', $modules);
            $q !== '' && $query->where(fn ($w) => $w->where('l.screen', 'like', $like($q))->orWhere('l.action', 'like', $like($q))->orWhere('l.legacy_username', 'like', $like($q))
                ->orWhere('l.affected_id', 'like', $like($q))->orWhere('l.details', 'like', $like($q))->orWhere('l.additional_details', 'like', $like($q)));

            return $query->orderByDesc('l.occurred_on')->orderByDesc('l.id');
        }

        $query = $this->events($center)->select('e.id', 'e.occurred_at', 'e.event_type', 'e.outcome', 'e.subject_type', 'e.subject_id', 'e.details', 'e.ip', 'a.name as account_name');
        $from && $query->where('e.occurred_at', '>=', $from.' 00:00:00');
        $to && $query->where('e.occurred_at', '<=', $to.' 23:59:59');
        $accounts !== [] && $query->whereIn('e.account_id', $accounts);
        $modules !== [] && $query->where(function ($w) use ($modules) {
            foreach ($modules as $module) {
                $w->orWhere('e.event_type', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $module).'.%');
            }
        });
        $outcomes !== [] && $query->whereIn('e.outcome', $outcomes);
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('e.event_type', 'like', $like($q))->orWhere('a.name', 'like', $like($q))->orWhere('e.subject_type', 'like', $like($q))
                ->when(ctype_digit($q), fn ($x) => $x->orWhere('e.subject_id', (int) $q)));
        }

        return $query->orderByDesc('e.occurred_at')->orderByDesc('e.id');
    }

    private function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $v) === 1 && strtotime($v) !== false ? $v : null;
    }
}
