<div class="accounts-module">
    @include('livewire.accounts.styles')
    <header class="hc-page-head"><div><h1>{{ __('accounts.centers') }}</h1><p>{{ __('accounts.centers_intro') }}</p></div><div class="accounts-actions"><x-hc.button icon="back" variant="secondary" :href="route('admin.accounts.index',['locale'=>app()->getLocale()])">{{ __('accounts.back_accounts') }}</x-hc.button><x-hc.button wire:click="create" icon="plus">{{ __('accounts.new_center') }}</x-hc.button></div></header>
    @if(session('accounts_saved'))<div class="accounts-notice"><x-hc.alert type="success">{{ session('accounts_saved') }}</x-hc.alert></div>@endif
    @if($showEditor)
    <div class="accounts-editor"><x-hc.card :title="$editingId ? __('accounts.edit_center') : __('accounts.new_center')">
        <form wire:submit="save"><div class="accounts-fields">
            <x-hc.field :label="__('accounts.code')" for="center-code" :error="$errors->first('code')" required><input id="center-code" class="hc-input ltr" wire:model="code" maxlength="10" required @readonly($editingId)></x-hc.field>
            <label class="accounts-check"><input type="checkbox" wire:model="is_active"><span>{{ __('accounts.is_active') }}</span></label>
            <x-hc.field :label="__('accounts.name_ar')" for="center-name-ar" :error="$errors->first('name_ar')" required><input id="center-name-ar" class="hc-input" dir="rtl" wire:model="name_ar" maxlength="100" required></x-hc.field>
            <x-hc.field :label="__('accounts.name_en')" for="center-name-en" :error="$errors->first('name_en')" required><input id="center-name-en" class="hc-input ltr" wire:model="name_en" maxlength="100" required></x-hc.field>
        </div>@error('is_active')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
        @if(!$editingId)<p class="hc-hint" style="margin-block-start:16px">{{ __('accounts.center_owner_hint') }}</p>@endif
        <div class="accounts-footer"><x-hc.button icon="x" variant="secondary" wire:click="cancel">{{ __('accounts.cancel') }}</x-hc.button><x-hc.button icon="check" type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('accounts.save') }}</x-hc.button></div></form>
    </x-hc.card></div>
    @endif
    <x-hc.card flush><div class="hc-table-wrap"><table class="hc-table stack"><thead><tr><th>{{ __('accounts.code') }}</th><th>{{ __('accounts.name_ar') }}</th><th>{{ __('accounts.name_en') }}</th><th>{{ __('accounts.account_count') }}</th><th>{{ __('accounts.status') }}</th><th>{{ __('accounts.actions') }}</th></tr></thead><tbody>
    @foreach($centers as $center)<tr wire:key="center-{{ $center->id }}"><td><strong class="ltr">{{ $center->code }}</strong></td><td dir="rtl">{{ $center->name_ar }}</td><td dir="ltr">{{ $center->name_en }}</td><td>{{ $counts[$center->id] ?? 0 }}</td><td><x-hc.badge :tone="$center->is_active ? 'ok' : 'neutral'">{{ $center->is_active ? __('accounts.active') : __('accounts.inactive') }}</x-hc.badge></td><td><x-hc.button icon="edit" variant="secondary" size="sm" wire:click="edit({{ $center->id }})">{{ __('accounts.edit') }}</x-hc.button></td></tr>@endforeach
    </tbody></table></div></x-hc.card>
</div>
