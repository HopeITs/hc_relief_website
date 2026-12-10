@php($locale = app()->getLocale())
<x-layouts.auth :title="__('password.title')">
    <form method="POST" action="{{ route('password.email', ['locale' => $locale]) }}" class="hc-auth-fields" novalidate>
        @csrf
        <h2>{{ __('password.title') }}</h2>
        @unless(\App\Services\Accounts\PasswordLink::available())
            <x-hc.alert type="warning">{{ __('password.unavailable') }}</x-hc.alert>
        @else
            @if(session('password_status'))<x-hc.alert type="success">{{ session('password_status') }}</x-hc.alert>@endif
            @if($errors->any())<x-hc.alert type="danger">{{ $errors->first() }}</x-hc.alert>@endif
            <x-hc.field :label="__('password.fields.login')" for="login" :error="''" :hint="__('password.forgot_hint')">
                <input id="login" name="login" type="text" class="hc-input ltr" value="{{ old('login') }}" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="190" required autofocus>
            </x-hc.field>
            <x-hc.button type="submit" icon="arrow" style="width:100%">{{ __('password.send') }}</x-hc.button>
        @endunless
        <a class="hc-hint" href="{{ route('auth.login', ['locale' => $locale]) }}">{{ __('password.back') }}</a>
    </form>
</x-layouts.auth>
