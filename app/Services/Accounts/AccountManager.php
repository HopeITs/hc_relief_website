<?php

namespace App\Services\Accounts;

use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Global identities, with grants managed strictly within the actor's centers. */
final class AccountManager
{
    public function __construct(private AccessRoles $roles, private AccountAuditTrail $audit) {}

    public function centers(Account $actor, bool $includeInactive = false): Collection
    {
        abort_unless(Account::whereKey($actor->id)->where('is_active', true)->exists(), 403);
        $query = DB::table('centers')->whereExists(fn ($q) => $q->selectRaw('1')->from('account_center_capabilities as grant')
            ->whereColumn('grant.center_id', 'centers.id')->where('grant.account_id', $actor->id)->where('grant.capability', 'accounts.manage')->whereNull('grant.revoked_at'));
        if (! $includeInactive) {
            $query->where('is_active', true);
        }

        return $query->orderBy('code')->get();
    }

    public function query(Account $actor): Builder
    {
        $ids = $this->centers($actor)->pluck('id')->all();
        abort_if($ids === [], 403);

        return Account::query()->where(function ($q) use ($ids): void {
            $q->whereHas('accountCenterRoles', fn ($q) => $q->whereIn('center_id', $ids))
                ->orWhereHas('accountCenterCapabilities', fn ($q) => $q->whereIn('center_id', $ids));
        });
    }

    public function canEditProfile(Account $actor, Account $target): bool
    {
        $allowed = $this->centers($actor, true)->pluck('id')->all();

        return ! DB::table('account_center_roles')->where('account_id', $target->id)->whereNotIn('center_id', $allowed)->exists()
            && ! DB::table('account_center_capabilities')->where('account_id', $target->id)->whereNotIn('center_id', $allowed)->exists();
    }

    /** Public projection: never expose password hashes or grants belonging to other centers. */
    public function edit(Account $actor, int $id): array
    {
        $target = $this->query($actor)->findOrFail($id);
        $centers = $this->centers($actor)->pluck('id')->all();
        $grants = array_fill_keys($centers, []);
        foreach (DB::table('account_center_roles')->where('account_id', $id)->whereIn('center_id', $centers)->whereNull('revoked_at')->get() as $role) {
            $grants[$role->center_id][] = $role->role;
        }

        $links = array_fill_keys($centers, []);
        foreach (DB::table('account_partner_links')->where('account_id', $id)->whereIn('center_id', $centers)->get(['center_id', 'partner_id']) as $link) {
            $links[$link->center_id][] = (string) $link->partner_id;
        }

        return ['name' => $target->name, 'username' => $target->username, 'email' => $target->email ?? '', 'is_active' => $target->is_active,
            'scopeCities' => DB::table('account_data_scopes')->where('account_id', $id)->whereNotNull('city_id')->pluck('city_id')->map(fn ($v) => (string) $v)->all(),
            'scopePrograms' => DB::table('account_data_scopes')->where('account_id', $id)->whereNotNull('program_id')->pluck('program_id')->map(fn ($v) => (string) $v)->all(),
            'partnerLinks' => $links, 'grants' => $grants, 'profileEditable' => $this->canEditProfile($actor, $target)];
    }

    public function save(Account $actor, ?int $id, array $input): Account
    {
        $managed = $this->centers($actor)->pluck('id')->map(fn ($id) => (int) $id)->all();
        abort_if($managed === [], 403);
        $target = $id === null ? null : $this->query($actor)->findOrFail($id);
        foreach (['name', 'username', 'email'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = trim($input[$field]);
            }
        }
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'min:3', 'max:100', Rule::unique('accounts')->ignore($id)],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('accounts')->ignore($id)],
            'is_active' => ['required', 'boolean'],
            'password' => [$id === null ? 'required' : 'nullable', 'string', 'min:12', 'max:72', 'confirmed', function ($attribute, $value, $fail): void {
                if (strlen((string) $value) > 72) {
                    $fail(__('accounts.password_bytes'));
                }
            }],
            'partner_links' => ['nullable', 'array'], 'partner_links.*' => ['nullable', 'array'], 'partner_links.*.*' => ['nullable', 'integer'],
            'scope_cities' => ['sometimes', 'array'], 'scope_cities.*' => ['integer', Rule::exists('cities', 'id')],
            'scope_programs' => ['sometimes', 'array'], 'scope_programs.*' => ['integer', Rule::exists('programs', 'id')],
            'grants' => ['required', 'array'], 'grants.*' => ['array'], 'grants.*.*' => ['string', Rule::in(array_keys(AccessRoles::ROLES))],
        ];
        if ($target === null || ($input['username'] ?? null) !== $target->username) {
            $rules['username'][] = 'regex:/^[\pL\pN._-]+$/u';
        }
        $input['email'] = ($input['email'] ?? '') === '' ? null : $input['email'];
        $data = Validator::make($input, $rules, $this->messages(), $this->attributes())->validate();
        foreach (array_keys($data['grants']) as $center) {
            if (! in_array((int) $center, $managed, true)) {
                $this->denied($actor, $id);
            }
        }
        if ($target === null && count(array_filter($data['grants'])) === 0) {
            throw ValidationException::withMessages(['grants' => __('accounts.role_required')]);
        }

        try {
            $saved = DB::transaction(function () use ($actor, $target, $data, $managed): Account {
                // All account management writes lock centers in the same order, then identities.
                // This serializes competing demotions of the last administrators.
                $affected = $managed;
                if ($target) {
                    $affected = array_merge($affected, DB::table('account_center_capabilities')->where('account_id', $target->id)->pluck('center_id')->all());
                }
                $affected = array_values(array_unique(array_map('intval', $affected)));
                sort($affected);
                DB::table('centers')->whereIn('id', $affected)->orderBy('id')->lockForUpdate()->get();
                AccountAccess::forget();
                foreach ($managed as $center) {
                    $this->authorize($actor, $center);
                }
                $account = $target ? $this->query($actor)->lockForUpdate()->findOrFail($target->id) : new Account;
                $before = $account->exists ? $account->getAttributes() : [];
                $profile = array_intersect_key($data, array_flip(['name', 'username', 'email', 'is_active']));
                $identityChanged = array_filter($profile, fn ($v, $k) => (string) ($before[$k] ?? '') !== (string) $v, ARRAY_FILTER_USE_BOTH) !== [];
                if ($account->exists && ! $this->canEditProfile($actor, $account) && ($identityChanged || ! empty($data['password']))) {
                    $this->denied($actor, $account->id);
                }
                $account->fill($profile);
                if (! $account->is_active) {
                    $account->forceFill(['remember_token' => null]);
                }
                if (! empty($data['password'])) {
                    $account->forceFill(['password' => $data['password'], 'remember_token' => null]);
                }
                $account->save();
                foreach ($managed as $center) {
                    $old = $this->roles->roles($account, $center);
                    $new = array_values(array_unique($data['grants'][$center] ?? []));
                    foreach (array_diff($old, $new) as $role) {
                        $this->roles->revoke($account, $center, $role);
                    }
                    foreach (array_diff($new, $old) as $role) {
                        $this->roles->assign($account, $center, $role, $actor->id);
                    }
                    if ($old !== $new && (array_diff($old, $new) !== [] || array_diff($new, $old) !== [])) {
                        $this->audit->record($actor->id, 'account.roles_changed', 'succeeded', $center, 'account', $account->id,
                            [['field' => 'roles', 'before' => implode(',', $old), 'after' => implode(',', $new)]]);
                    }
                }
                foreach ($managed as $center) {
                    $this->syncPartnerLinks($actor, $account, (int) $center, in_array('partner_staff', array_values(array_unique($data['grants'][$center] ?? [])), true), array_map('intval', array_filter((array) ($data['partner_links'][$center] ?? []), 'is_numeric')));
                }
                if (isset($data['scope_cities']) || isset($data['scope_programs'])) {
                    $this->syncScope($actor, $account, $data);
                }
                // Someone who runs the program sees everything; a limited manager could also lift the limit.
                if (DB::table('account_data_scopes')->where('account_id', $account->id)->exists()
                    && DB::table('account_center_capabilities')->where('account_id', $account->id)->where('capability', 'accounts.manage')->whereNull('revoked_at')->exists()) {
                    throw ValidationException::withMessages(['scope' => __('accounts.scope_administrator')]);
                }
                foreach ($affected as $center) {
                    $wasManager = isset($before['id']) && DB::table('account_center_capabilities')->where('account_id', $before['id'])->where('center_id', $center)->where('capability', 'accounts.manage')->exists();
                    if ($wasManager && DB::table('centers')->where('id', $center)->where('is_active', true)->exists() && ! $this->hasManager($center)) {
                        throw ValidationException::withMessages(['grants' => __('accounts.last_manager')]);
                    }
                }
                $this->audit->record($actor->id, $target ? 'account.updated' : 'account.created', 'succeeded', null, 'account', $account->id, AccountAuditTrail::changes($before, $profile));
                if (! empty($data['password'])) {
                    $this->audit->record($actor->id, 'account.credentials_changed', 'succeeded', null, 'account', $account->id);
                    DB::table('sessions')->where('user_id', $account->id)->delete();
                }
                if (! $account->is_active) {
                    DB::table('sessions')->where('user_id', $account->id)->delete();
                }

                return $account;
            });
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() === 403) {
                $this->audit->record($actor->id, 'account.management_denied', 'denied', null, $id ? 'account' : null, $id);
            }
            throw $error;
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::withMessages(['username' => __('accounts.identity_exists')]);
            }
            throw $error;
        }
        AccountAccess::forget();

        return $saved;
    }

    public function saveCenter(Account $actor, ?int $id, array $input): int
    {
        abort_if($this->centers($actor)->isEmpty(), 403);
        if ($id !== null) {
            $this->authorize($actor, $id, true);
        }
        $data = Validator::make($input, [
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('centers')->ignore($id)],
            'name_ar' => ['required', 'string', 'max:100'], 'name_en' => ['required', 'string', 'max:100'], 'is_active' => ['required', 'boolean'],
        ], $this->messages(), $this->attributes())->validate();

        return DB::transaction(function () use ($actor, $id, $data): int {
            DB::table('centers')->whereIn('id', $this->centers($actor, true)->pluck('id'))->orderBy('id')->lockForUpdate()->get();
            AccountAccess::forget();
            abort_if($this->centers($actor)->isEmpty(), 403);
            if ($id !== null) {
                $this->authorize($actor, $id, true);
                $before = (array) DB::table('centers')->where('id', $id)->first();
                // Stable center codes appear in source mappings and reports.
                if ($data['code'] !== $before['code']) {
                    throw ValidationException::withMessages(['code' => __('accounts.center_code_fixed')]);
                }
                if (! $data['is_active'] && $this->centers($actor)->where('id', '!=', $id)->isEmpty()) {
                    throw ValidationException::withMessages(['is_active' => __('accounts.keep_active_center')]);
                }
                DB::table('centers')->where('id', $id)->update($data + ['updated_at' => now()]);
            } else {
                if (! $data['is_active']) {
                    throw ValidationException::withMessages(['is_active' => __('accounts.new_center_active')]);
                }
                $before = [];
                $id = (int) DB::table('centers')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
                $this->roles->assign($actor, $id, 'administrator', $actor->id);
            }
            $this->audit->record($actor->id, $before === [] ? 'center.created' : 'center.updated', 'succeeded', $id, 'center', $id, AccountAuditTrail::changes($before, $data));
            AccountAccess::forget();

            return $id;
        });
    }

    private function hasManager(int $center): bool
    {
        return DB::table('account_center_capabilities as grant')->join('accounts', 'accounts.id', '=', 'grant.account_id')
            ->where('grant.center_id', $center)->where('grant.capability', 'accounts.manage')->whereNull('grant.revoked_at')->where('accounts.is_active', true)->exists();
    }

    private function authorize(Account $actor, int $center, bool $inactive = false): void
    {
        if (! $this->centers($actor, $inactive)->contains('id', $center)) {
            $this->denied($actor, null);
        }
    }

    private function denied(Account $actor, ?int $id): never
    {
        $this->audit->record($actor->id, 'account.management_denied', 'denied', null, $id ? 'account' : null, $id);
        abort(403);
    }

    /** Partner staff are linked to the partners whose lists they work on; any other role keeps no link. */
    private function syncPartnerLinks(Account $actor, Account $account, int $center, bool $isStaff, array $partners): void
    {
        $partners = array_values(array_unique($partners));
        if ($isStaff) {
            $valid = DB::table('partners')->where('center_id', $center)->whereNull('deleted_at')->whereIn('id', $partners)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($partners === [] || count($valid) !== count($partners)) {
                throw ValidationException::withMessages(['partner_links' => __('accounts.partner_links_required')]);
            }
        } else {
            $partners = [];
        }
        $old = DB::table('account_partner_links')->where('account_id', $account->id)->where('center_id', $center)->pluck('partner_id')->map(fn ($id) => (int) $id)->all();
        sort($old);
        $new = $partners;
        sort($new);
        if ($old === $new) {
            return;
        }
        DB::table('account_partner_links')->where('account_id', $account->id)->where('center_id', $center)->whereNotIn('partner_id', $partners ?: [0])->delete();
        foreach (array_diff($partners, $old) as $partner) {
            DB::table('account_partner_links')->insert(['account_id' => $account->id, 'center_id' => $center, 'partner_id' => $partner, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->audit->record($actor->id, 'account.partner_links_changed', 'succeeded', $center, 'account', $account->id,
            [['field' => 'partners', 'before' => implode(',', $old), 'after' => implode(',', $new)]]);
    }

    /** The governorates and funders the account is limited to, in every center; none means all data. */
    private function syncScope(Account $actor, Account $account, array $data): void
    {
        foreach (['city_id' => 'scope_cities', 'program_id' => 'scope_programs'] as $column => $key) {
            if (! isset($data[$key])) {
                continue;
            }
            $new = array_values(array_unique(array_map('intval', $data[$key])));
            $old = DB::table('account_data_scopes')->where('account_id', $account->id)->whereNotNull($column)->pluck($column)->map(fn ($id) => (int) $id)->all();
            sort($new);
            sort($old);
            if ($old === $new) {
                continue;
            }
            if (! $this->canEditProfile($actor, $account)) {
                $this->denied($actor, $account->id);
            }
            DB::table('account_data_scopes')->where('account_id', $account->id)->whereNotNull($column)->whereNotIn($column, $new)->delete();
            foreach (array_diff($new, $old) as $id) {
                DB::table('account_data_scopes')->insert(['account_id' => $account->id, $column => $id, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->audit->record($actor->id, 'account.scope_changed', 'succeeded', null, 'account', $account->id,
                [['field' => $key, 'before' => implode(',', $old), 'after' => implode(',', $new)]]);
        }
    }

    private function attributes(): array
    {
        return collect(['name', 'username', 'email', 'password', 'grants', 'partner_links', 'code', 'name_ar', 'name_en', 'is_active'])->mapWithKeys(fn ($key) => [$key => __('accounts.'.$key)])->all();
    }

    private function messages(): array
    {
        $messages = collect(['required', 'string', 'array', 'boolean', 'email', 'unique', 'regex', 'in', 'confirmed'])->mapWithKeys(fn ($rule) => [$rule => __('accounts.validation_'.$rule)])->all();

        return $messages + ['min.string' => __('accounts.validation_min'), 'max.string' => __('accounts.validation_max'), 'grants.required' => __('accounts.role_required')];
    }
}
