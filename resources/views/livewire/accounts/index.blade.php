<div class="accounts-module">
    @include('livewire.accounts.styles')
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.organization') }}</p><h1>{{ __('accounts.title') }}</h1><p>{{ __('accounts.intro') }}</p></div>
        <div class="accounts-actions">
            <x-hc.button variant="secondary" :href="route('admin.centers.index', ['locale' => app()->getLocale()])" icon="layers">{{ __('accounts.centers') }}</x-hc.button>
            <x-hc.button wire:click="create" icon="plus">{{ __('accounts.new_account') }}</x-hc.button>
        </div>
    </header>
    @if(session('accounts_saved'))<div class="accounts-notice"><x-hc.alert type="success">{{ session('accounts_saved') }}</x-hc.alert></div>@endif
    @if($showEditor)
    <div class="accounts-editor" x-data x-init="$nextTick(() => $el.scrollIntoView({block:'start',behavior:'smooth'}))">
        <x-hc.card :title="$editingId ? __('accounts.edit_account') : __('accounts.new_account')">
            @if(!$profileEditable)<div class="accounts-notice"><x-hc.alert>{{ __('accounts.shared_account') }}</x-hc.alert></div>@endif
            <form wire:submit="save" autocomplete="off">
                <div class="accounts-fields">
                    <x-hc.field :label="__('accounts.name')" for="account-name" :error="$errors->first('name')" required>
                        <input id="account-name" class="hc-input" wire:model="name" maxlength="150" required @disabled(!$profileEditable) aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}">
                    </x-hc.field>
                    <x-hc.field :label="__('accounts.username')" for="account-username" :error="$errors->first('username')" required>
                        <input id="account-username" class="hc-input ltr" wire:model="username" maxlength="100" required autocomplete="off" autocapitalize="none" spellcheck="false" @disabled(!$profileEditable) aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}">
                    </x-hc.field>
                    <x-hc.field :label="__('accounts.email')" for="account-email" :error="$errors->first('email')">
                        <input id="account-email" type="email" class="hc-input ltr" wire:model="email" maxlength="190" @disabled(!$profileEditable) aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}">
                    </x-hc.field>
                    <label class="accounts-check"><input type="checkbox" wire:model="is_active" @disabled(!$profileEditable)><span>{{ __('accounts.is_active') }}</span></label>
                    @if($profileEditable)
                    <x-hc.field :label="__('accounts.password')" for="account-password" :error="$errors->first('password')" :hint="$editingId ? __('accounts.password_hint') : __('accounts.new_password_hint')" :required="!$editingId">
                        <input id="account-password" type="password" class="hc-input ltr" wire:model="password" autocomplete="new-password" minlength="12" maxlength="72" @required(!$editingId) aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}">
                    </x-hc.field>
                    <x-hc.field :label="__('accounts.password_confirmation')" for="account-password-confirmation" :error="$errors->first('password_confirmation')" :required="!$editingId">
                        <input id="account-password-confirmation" type="password" class="hc-input ltr" wire:model="password_confirmation" autocomplete="new-password" maxlength="72" @required(!$editingId)>
                    </x-hc.field>
                    @endif
                </div>
                <div class="accounts-roles">
                    <div><h3>{{ __('accounts.grants') }}</h3><p class="hc-hint">{{ __('accounts.roles_intro') }}</p></div>
                    @foreach($centers as $center)
                    <fieldset class="accounts-role-set" wire:key="roles-{{ $center->id }}">
                        <legend>{{ app()->getLocale() === 'ar' ? $center->name_ar : $center->name_en }} <span class="accounts-id ltr">{{ $center->code }}</span></legend>
                        <div class="accounts-role-options">
                            @foreach([...$roles, ...($alone[$center->id] ?? [])] as $role)
                            <label class="accounts-check"><input type="checkbox" wire:model="grants.{{ $center->id }}" value="{{ $role }}"><span>{{ __('accounts.'.$role) }}</span></label>
                            @endforeach
                        </div>
                        @if(in_array('partner_staff', (array) ($grants[$center->id] ?? []), true))
                        <div class="accounts-partner-links" wire:key="links-{{ $center->id }}">
                            <p class="hc-label">{{ __('accounts.partner_links') }}</p><p class="hc-hint">{{ __('accounts.partner_links_hint') }}</p>
                            @foreach($partnersByCenter[$center->id] ?? [] as $partner)
                            <label class="accounts-check"><input type="checkbox" wire:model="partnerLinks.{{ $center->id }}" value="{{ $partner->id }}"><span dir="auto">{{ app()->getLocale() === 'ar' ? $partner->name_ar : ($partner->name_en ?: $partner->name_ar) }}</span></label>
                            @endforeach
                        </div>
                        @endif
                    </fieldset>
                    @endforeach
                    @error('partner_links')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
                    @error('grants')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
                    @foreach($errors->get('grants.*') as $messages)@foreach($messages as $message)<p class="hc-error" role="alert">{{ $message }}</p>@endforeach @endforeach
                </div>
                <fieldset class="accounts-role-set accounts-scope">
                    <legend>{{ __('accounts.scope') }}</legend>
                    <p class="hc-hint">{{ __('accounts.scope_hint') }}</p>
                    @foreach(['scopeCities' => ['accounts.scope_cities', $cities], 'scopePrograms' => ['accounts.scope_programs', $programs]] as $model => [$label, $options])
                    <div role="group" aria-label="{{ __($label) }}"><p class="hc-label">{{ __($label) }}</p>
                        <div class="accounts-role-options">
                            @foreach($options as $option)
                            <label class="accounts-check"><input type="checkbox" wire:model="{{ $model }}" value="{{ $option->id }}" @disabled(!$profileEditable)><span dir="auto">{{ $model === 'scopePrograms' ? $option->code : (app()->getLocale() === 'ar' ? $option->name_ar : ($option->name_en ?: $option->name_ar)) }}</span></label>
                            @endforeach
                        </div>
                    </div>
                    @endforeach
                    @error('scope')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
                </fieldset>
                <div class="accounts-footer"><x-hc.button icon="x" variant="secondary" wire:click="cancel">{{ __('accounts.cancel') }}</x-hc.button><x-hc.button icon="check" type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('accounts.save') }}</x-hc.button></div>
            </form>
        </x-hc.card>
    </div>
    @endif
    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown" search="search"/>
    <div class="accounts-filters">
        <x-hc.field :label="__('accounts.status')" for="accounts-status"><select id="accounts-status" class="hc-select" wire:model.live="status"><option value="all">{{ __('accounts.all_statuses') }}</option><option value="active">{{ __('accounts.active') }}</option><option value="inactive">{{ __('accounts.inactive') }}</option></select></x-hc.field>
    </div>
    <p class="accounts-summary" role="status">{{ number_format($accounts->total()) }} {{ __('accounts.results') }}</p>
    <x-hc.card flush>
        <div class="hc-table-wrap"><table class="hc-table stack">
            <thead><tr><th>{{ __('accounts.name') }}</th><th>{{ __('accounts.email') }}</th><th>{{ __('accounts.grants') }}</th><th>{{ __('accounts.status') }}</th><th>{{ __('accounts.actions') }}</th></tr></thead>
            <tbody>
            @forelse($accounts as $account)
            <tr wire:key="account-{{ $account->id }}">
                <td><strong>{{ $account->name }}</strong><div class="accounts-id ltr">{{ $account->username }}</div></td>
                <td><span class="accounts-id ltr">{{ $account->email ?? '—' }}</span></td>
                <td class="full"><div class="accounts-badges">@forelse($account->accountCenterRoles->groupBy('center_id') as $held)@foreach(App\Services\AccessRoles::choices($held->pluck('role')->all()) as $role)<x-hc.badge>{{ app()->getLocale() === 'ar' ? $held[0]->center->name_ar : $held[0]->center->name_en }} · {{ __('accounts.'.$role) }}</x-hc.badge>@endforeach @empty<span class="accounts-id">{{ __('accounts.no_roles') }}</span>@endforelse</div>
                    @if($scopes->has($account->id))<div class="accounts-id">{{ __('scope.yours_only', ['what' => $scopes[$account->id]->pluck('name')->implode(app()->getLocale() === 'ar' ? '، ' : ', ')]) }}</div>@endif</td>
                <td><x-hc.badge :tone="$account->is_active ? 'ok' : 'neutral'">{{ $account->is_active ? __('accounts.active') : __('accounts.inactive') }}</x-hc.badge></td>
                <td><x-hc.button icon="edit" variant="secondary" size="sm" wire:click="edit({{ $account->id }})" :aria-label="__('accounts.edit_account').' · '.$account->username">{{ __('accounts.edit') }}</x-hc.button></td>
            </tr>
            @empty<tr><td colspan="5"><x-hc.empty :title="__('accounts.empty')"/></td></tr>@endforelse
            </tbody>
        </table></div>
        <x-hc.live-pager :rows="$accounts"/>
    </x-hc.card>
</div>
