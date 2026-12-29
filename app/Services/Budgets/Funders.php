<?php

namespace App\Services\Budgets;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * R16: the funders (programs) of a center with what each gave and the partners it works with. The figures are those of Budgets, added
 * up per currency; a funder itself is added and changed through LookupEditor, as in the helper lists.
 */
final class Funders
{
    public function __construct(private AccountAccess $access, private Budgets $budgets, private AttachmentStore $attachments) {}

    public function can(Account $actor, int $center, string $capability): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, $capability);
    }

    /** Whoever reads budgets, and whoever keeps the list of funders. */
    public function authorize(Account $actor, int $center): void
    {
        abort_unless($this->can($actor, $center, 'balances.view') || $this->can($actor, $center, 'lookups.manage'), 403);
    }

    /** @return Collection<int, object> the centers whose funders the account may open */
    public function centers(Account $actor): Collection
    {
        return $this->access->centers($actor, 'balances.view')->concat($this->access->centers($actor, 'lookups.manage'))->unique('id')->values();
    }

    /**
     * @return array{funders: Collection<int, object>, others: Collection<int, object>} each funder with `budgets` (all), `current` (their
     *                                                                                  period holds today), `totals` of the current ones by currency, and `partners`; `others` are the budgets given by no listed funder.
     *                                                                                  Money is null for an account that may not read it, and so are the partners.
     */
    public function all(Account $actor, int $center): array
    {
        $this->authorize($actor, $center);
        $money = $this->can($actor, $center, 'balances.view');
        $budgets = $money ? $this->budgets->list($actor, $center) : collect();
        $today = now()->toDateString();
        $current = fn (object $b) => substr($b->starts_on, 0, 10) <= $today && ($b->ends_on === null || substr($b->ends_on, 0, 10) >= $today);
        $partners = ! $this->can($actor, $center, 'partners.view') ? null : DB::table('partner_programs as pp')->join('partners as p', 'p.id', '=', 'pp.partner_id')
            ->where('p.center_id', $center)->whereNull('p.deleted_at')->whereNull('pp.deleted_at')->where('pp.is_active', true)->where('p.is_active', true)
            ->orderBy('p.name_ar')->get(['pp.program_id', 'p.id', 'p.name_ar', 'p.name_en'])->groupBy('program_id');
        $rows = DB::table('programs')->orderByDesc('is_active')->orderBy('sort_order')->orderBy('id')->get();
        $files = $this->can($actor, $center, 'lookups.manage') ? $this->attachments->counts($actor, $center, 'program', $rows->pluck('id')->all()) : [];

        return [
            'funders' => $rows->map(function ($f) use ($money, $budgets, $current, $partners, $files) {
                $f->budgets = $money ? $budgets->where('program_id', $f->id)->values() : null;
                $f->current = $f->budgets?->filter($current)->values();
                $f->totals = $f->current?->groupBy('currency')->map(fn ($g) => ['amount' => $g->sum('amount_cents'), 'delivered' => $g->sum('delivered'), 'remaining' => $g->sum('remaining')]);
                $f->partners = $partners === null ? null : $partners->get($f->id, collect());
                $f->files = $files[$f->id] ?? 0;

                return $f;
            }),
            'others' => $budgets->whereNull('program_id')->values(),
        ];
    }
}
