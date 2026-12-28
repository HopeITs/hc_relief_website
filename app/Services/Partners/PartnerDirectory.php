<?php

namespace App\Services\Partners;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\DataScope;
use App\Support\Filters\Multi;
use App\Support\TableTools\ArabicSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * T09: partners (desktop Partner_Form) and their program links (desktop partner_donor, edited in Categories_Form).
 * Programs themselves and partner groups are shared lists edited in T04; logos go through T05.
 * Every call checks partners.view / partners.manage in the given center again. Rows are never hard-deleted, and nothing
 * that family funding (family_enrollments) or distributions rely on can be switched off or removed here.
 */
final class PartnerDirectory
{
    public const STATUSES = ['active', 'inactive', 'all'];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    public function authorize(Account $actor, int $center, string $capability = 'partners.view'): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    public function canManage(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'partners.manage');
    }

    private function partners(int $center): Builder
    {
        return DB::table('partners')->where('partners.center_id', $center)->whereNull('partners.deleted_at');
    }

    /** Families funded now through each partner (active enrollments on any of its links). */
    private function activeFamilies(): Builder
    {
        return DB::table('family_enrollments as fe')->join('partner_programs as pp', 'pp.id', '=', 'fe.partner_program_id')
            ->whereColumn('pp.partner_id', 'partners.id')->where('fe.is_active', true)->whereNull('fe.deleted_at')->selectRaw('COUNT(*)');
    }

    /** @param array{search?: string, group?: int|string|null, program?: int|string|null, status?: string} $filters */
    public function list(Account $actor, int $center, array $filters = []): LengthAwarePaginator
    {
        $this->authorize($actor, $center);
        $search = trim((string) ($filters['search'] ?? ''));
        // one of the two narrows the list; both, none or "all" show every partner
        $statuses = array_values(array_intersect(Multi::clean($filters['status'] ?? 'active'), ['active', 'inactive']));
        $groups = Multi::ids($filters['group'] ?? null);
        $programs = Multi::ids($filters['program'] ?? null);
        $page = $this->partners($center)->leftJoin('partner_groups as g', 'g.id', '=', 'partners.partner_group_id')
            ->select(['partners.id', 'partners.name_ar', 'partners.name_en', 'partners.logo_path', 'partners.is_active', 'partners.legacy_id', 'partners.partner_group_id', 'g.name_ar as group_ar', 'g.name_en as group_en'])
            ->selectSub($this->activeFamilies(), 'active_families')
            ->when($search !== '', function (Builder $query) use ($search) {
                $term = '%'.ArabicSearch::fold($search).'%';
                $query->where(fn (Builder $q) => $q->where(ArabicSearch::column('partners.name_ar'), 'like', $term)->orWhere('partners.name_en', 'like', '%'.$search.'%'));
            })
            ->when($groups !== [], fn (Builder $q) => $q->whereIn('partners.partner_group_id', $groups))
            ->when($programs !== [], fn (Builder $q) => $q->whereExists(fn (Builder $e) => $e->from('partner_programs')
                ->whereColumn('partner_programs.partner_id', 'partners.id')->whereIn('partner_programs.program_id', $programs)->whereNull('partner_programs.deleted_at')))
            ->when(count($statuses) === 1, fn (Builder $q) => $q->where('partners.is_active', $statuses[0] === 'active'))
            ->orderBy('partners.name_ar')->orderBy('partners.id')->paginate(25);
        $links = $this->links(collect($page->items())->pluck('id')->all());
        foreach ($page->items() as $row) {
            $row->programs = $links->get($row->id, collect());
        }

        return $page;
    }

    /** @param list<int> $partners @return Collection<int, Collection<int, object>> */
    private function links(array $partners): Collection
    {
        return DB::table('partner_programs as pp')->join('programs as p', 'p.id', '=', 'pp.program_id')
            ->whereIn('pp.partner_id', $partners ?: [0])->whereNull('pp.deleted_at')
            ->select(['pp.id', 'pp.partner_id', 'pp.program_id', 'pp.is_active', 'p.code', 'p.name_ar', 'p.name_en', 'p.is_active as program_active'])
            ->selectSub(DB::table('family_enrollments')->whereColumn('partner_program_id', 'pp.id')->where('is_active', true)->whereNull('deleted_at')->selectRaw('COUNT(*)'), 'active_families')
            ->selectSub(DB::table('distribution_partners')->whereColumn('partner_program_id', 'pp.id')->selectRaw('COUNT(*)'), 'distributions')
            ->orderBy('p.sort_order')->orderBy('p.id')->get()->groupBy('partner_id');
    }

    public function find(Account $actor, int $center, int $id): object
    {
        $this->authorize($actor, $center);
        $row = $this->partners($center)->where('id', $id)->first();
        abort_if($row === null, 404);
        $row->programs = $this->links([$id])->get($id, collect());

        return $row;
    }

    /** @param array<string, mixed> $input name_ar, name_en, partner_group_id, is_active */
    public function save(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center, 'partners.manage');

        return DB::transaction(function () use ($actor, $center, $id, $input) {
            $before = $id === null ? null : $this->partners($center)->where('id', $id)->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            $values = [];
            foreach (['name_ar', 'name_en', 'partner_group_id'] as $field) {
                $value = is_string($input[$field] ?? null) ? trim(preg_replace('/\s+/u', ' ', $input[$field])) : ($input[$field] ?? null);
                $values[$field] = $value === '' ? null : $value;
            }
            $values['is_active'] = filter_var($input['is_active'] ?? true, FILTER_VALIDATE_BOOL);
            $groupRule = Rule::exists('partner_groups', 'id')->where(fn ($q) => $before?->partner_group_id
                ? $q->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $before->partner_group_id)) : $q->where('is_active', true));
            $validator = Validator::make($values, [
                'name_ar' => ['required', 'string', 'max:100', function ($attribute, $value, $fail) use ($center, $id): void {
                    if (DataScope::everything(fn () => DB::table('partners')->where('center_id', $center)->where('name_ar', $value)->whereNull('deleted_at')->when($id, fn ($q) => $q->where('id', '!=', $id))->exists())) {
                        $fail(__('partners.errors.duplicate'));
                    }
                }],
                'name_en' => ['nullable', 'string', 'max:100', 'not_regex:/\p{Arabic}/u'],
                'partner_group_id' => ['required', 'integer', $groupRule],
                'is_active' => ['boolean'],
            ], [
                'name_en.not_regex' => __('partners.errors.latin'),
                'partner_group_id.required' => __('partners.errors.group'), 'partner_group_id.exists' => __('partners.errors.group'),
            ], __('partners.fields'));
            $validator->after(function ($validator) use ($before, $values, $id) {
                if ($before && $before->is_active && ! $values['is_active'] && ($families = $this->familiesOnPartner($id)) > 0) {
                    $validator->errors()->add('is_active', __('partners.errors.deactivate_partner', ['count' => $families]));
                }
            });
            $data = $validator->validate();
            $data['partner_group_id'] = (int) $data['partner_group_id'];
            $changes = AccountAuditTrail::changes($before ?? [], $data);
            if ($before && $changes === null) {
                return $id;
            }
            $data += ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($before === null) {
                $id = (int) DB::table('partners')->insertGetId($data + ['center_id' => $center, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('partners')->where('id', $id)->update($data);
            }
            $this->audit->record($actor->id, $before ? 'partners.updated' : 'partners.created', 'succeeded', $center, 'partners', $id, $changes);

            return $id;
        });
    }

    private function familiesOnPartner(int $partner): int
    {
        return DataScope::everything(fn () => DB::table('family_enrollments as fe')->join('partner_programs as pp', 'pp.id', '=', 'fe.partner_program_id')
            ->where('pp.partner_id', $partner)->where('fe.is_active', true)->whereNull('fe.deleted_at')->count());
    }

    /** Soft delete, only for a partner nothing refers to: no program link and no balance history. */
    public function delete(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center, 'partners.manage');
        DB::transaction(function () use ($actor, $center, $id) {
            $before = $this->partners($center)->where('id', $id)->lockForUpdate()->first();
            abort_if($before === null, 404);
            $used = DataScope::everything(fn () => DB::table('partner_programs')->where('partner_id', $id)->whereNull('deleted_at')->exists()
                || DB::table('partner_year_closings')->where('partner_id', $id)->exists()
                || DB::table('partner_balance_adjustments')->where('partner_id', $id)->exists());
            if ($used) {
                throw ValidationException::withMessages(['record' => __('partners.errors.in_use')]);
            }
            DB::table('partners')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'partners.deleted', 'succeeded', $center, 'partners', $id,
                [['field' => 'name_ar', 'before' => $before->name_ar, 'after' => null]]);
        });
    }

    // Program links ------------------------------------------------------------------------------------------------

    /** Programs a partner may be linked to: active ones not already linked. */
    public function availablePrograms(int $partner): Collection
    {
        return DB::table('programs')->where('is_active', true)
            ->whereNotIn('id', DB::table('partner_programs')->where('partner_id', $partner)->whereNull('deleted_at')->select('program_id'))
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_ar', 'name_en']);
    }

    /** Links the program; a link removed earlier is brought back (the pair is unique, and its history stays attached). */
    public function link(Account $actor, int $center, int $partner, mixed $program): int
    {
        $this->authorize($actor, $center, 'partners.manage');
        Validator::make(['program_id' => $program], ['program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)]],
            ['program_id.required' => __('partners.errors.program'), 'program_id.exists' => __('partners.errors.program')])->validate();
        $program = (int) $program;

        return DB::transaction(function () use ($actor, $center, $partner, $program) {
            abort_unless($this->partners($center)->where('id', $partner)->lockForUpdate()->exists(), 404);
            $existing = DB::table('partner_programs')->where('partner_id', $partner)->where('program_id', $program)->lockForUpdate()->first();
            if ($existing && $existing->deleted_at === null) {
                throw ValidationException::withMessages(['program_id' => __('partners.errors.linked')]);
            }
            $data = ['is_active' => true, 'deleted_at' => null, 'updated_at' => now(), 'updated_by' => $actor->id];
            if ($existing) {
                DB::table('partner_programs')->where('id', $existing->id)->update($data);
                $id = (int) $existing->id;
            } else {
                $id = (int) DB::table('partner_programs')->insertGetId($data + ['center_id' => $center, 'partner_id' => $partner, 'program_id' => $program, 'created_at' => now(), 'created_by' => $actor->id]);
            }
            $this->audit->record($actor->id, 'partners.program_linked', 'succeeded', $center, 'partner_programs', $id,
                [['field' => 'program_id', 'before' => null, 'after' => $program], ['field' => 'partner_id', 'before' => null, 'after' => $partner]]);

            return $id;
        });
    }

    private function lockLink(int $center, int $link): object
    {
        $row = DB::table('partner_programs as pp')->join('partners as p', 'p.id', '=', 'pp.partner_id')
            ->where('pp.id', $link)->where('pp.center_id', $center)->whereNull('pp.deleted_at')->whereNull('p.deleted_at')
            ->lockForUpdate()->first(['pp.*']);
        abort_if($row === null, 404);

        return $row;
    }

    private function activeOnLink(int $link): int
    {
        return DB::table('family_enrollments')->where('partner_program_id', $link)->where('is_active', true)->whereNull('deleted_at')->count();
    }

    /** A link with families funded through it now stays active; they must be moved first (T11). */
    public function setLinkActive(Account $actor, int $center, int $link, bool $active): void
    {
        $this->authorize($actor, $center, 'partners.manage');
        DB::transaction(function () use ($actor, $center, $link, $active) {
            $before = $this->lockLink($center, $link);
            if ((bool) $before->is_active === $active) {
                return;
            }
            if (! $active && ($families = $this->activeOnLink($link)) > 0) {
                throw ValidationException::withMessages(['link' => __('partners.errors.deactivate_link', ['count' => $families])]);
            }
            DB::table('partner_programs')->where('id', $link)->update(['is_active' => $active, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'partners.link_updated', 'succeeded', $center, 'partner_programs', $link,
                [['field' => 'is_active', 'before' => (bool) $before->is_active, 'after' => $active]]);
        });
    }

    /** Only a link no family funding or distribution ever used can be removed (soft delete); otherwise deactivate it. */
    public function unlink(Account $actor, int $center, int $link): void
    {
        $this->authorize($actor, $center, 'partners.manage');
        DB::transaction(function () use ($actor, $center, $link) {
            $before = $this->lockLink($center, $link);
            if (DataScope::everything(fn () => DB::table('family_enrollments')->where('partner_program_id', $link)->exists() || DB::table('distribution_partners')->where('partner_program_id', $link)->exists())) {
                throw ValidationException::withMessages(['link' => __('partners.errors.link_in_use')]);
            }
            DB::table('partner_programs')->where('id', $link)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'partners.link_removed', 'succeeded', $center, 'partner_programs', $link,
                [['field' => 'program_id', 'before' => (int) $before->program_id, 'after' => null]]);
        });
    }
}
