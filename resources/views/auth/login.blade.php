@php($locale = app()->getLocale())
<x-layouts.auth :title="__('hc.login_title')">
    <form method="POST" action="{{ route('auth.attempt', ['locale' => $locale]) }}" class="hc-auth-fields" novalidate>
        @csrf
        @if(session('password_status'))<x-hc.alert type="success">{{ session('password_status') }}</x-hc.alert>@endif
        @if($errors->any())<x-hc.alert type="danger">{{ $errors->first() }}</x-hc.alert>@endif
        <x-hc.field :label="__('hc.login_name')" for="login" :error="''" :hint="__('hc.login_name_hint')">
            <div class="hc-input-icon">
                <x-hc.icon name="user" :size="18"/>
                <input id="login" name="login" type="text" class="hc-input" value="{{ old('login') }}"
                       autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="190" required autofocus aria-describedby="login-hint" @if($errors->any()) aria-invalid="true" @endif>
            </div>
        </x-hc.field>
        <x-hc.field :label="__('hc.password')" for="password" :error="''">
            <x-hc.password id="password" maxlength="1024" required :invalid="$errors->any()"/>
        </x-hc.field>
        <div class="hc-auth-row">
            <label class="hc-check" title="{{ __('hc.remember_hint') }}">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                <span>{{ __('hc.remember_me') }}</span>
            </label>
            <a class="row-link" href="{{ route('password.forgot', ['locale' => $locale]) }}">{{ __('password.title') }}</a>
        </div>
        <x-hc.button type="submit" icon="arrow" style="width:100%">{{ __('hc.login') }}</x-hc.button>
        @if($support = \App\Support\Help::supportEmail())<a class="hc-hint" href="mailto:{{ $support }}">{{ __('whatsnew.support_login') }}</a>@endif
    </form>
</x-layouts.auth>
