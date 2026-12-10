<x-layouts.auth :title="__('password.title')">
    <form method="POST" action="{{ $action }}" class="hc-auth-fields" novalidate>
        @csrf
        <p><strong class="ltr">{{ $account->email }}</strong></p>
        @if($errors->any())<x-hc.alert type="danger">{{ $errors->first() }}</x-hc.alert>@endif
        <x-hc.field :label="__('password.fields.password')" for="password" :error="''" :hint="__('password.rule')">
            <x-hc.password id="password" autocomplete="new-password" maxlength="72" required :invalid="$errors->any()"/>
        </x-hc.field>
        <x-hc.field :label="__('password.fields.password_confirmation')" for="password_confirmation" :error="''">
            <x-hc.password id="password_confirmation" autocomplete="new-password" maxlength="72" required/>
        </x-hc.field>
        <x-hc.button type="submit" icon="check" style="width:100%">{{ __('password.save') }}</x-hc.button>
    </form>
</x-layouts.auth>
