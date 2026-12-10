<x-layouts.hc :title="__('password.title')">
    <header class="hc-page-head"><div><h1>{{ __('password.title') }}</h1><p>{{ __('password.intro') }}</p></div></header>
    <x-hc.card style="max-inline-size:560px">
        @if(session('password_status'))<x-hc.alert type="success" style="margin-block-end:16px">{{ session('password_status') }}</x-hc.alert>@endif
        @unless(\App\Services\Accounts\PasswordLink::available())
        <x-hc.alert type="warning">{{ __('password.unavailable') }}</x-hc.alert>
        @else
        <form method="POST" action="{{ route('account.password.send', ['locale' => app()->getLocale()]) }}" class="hc-auth-fields" novalidate>
            @csrf
            @if($locked)
                <p>{{ __('password.to_email') }} <strong class="ltr">{{ $account->email }}</strong></p>
                <p class="hc-hint">{{ __('password.email_locked') }}</p>
                @error('email')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
            @else
                <x-hc.field :label="__('password.fields.email')" for="email" :error="$errors->first('email')" :hint="__('password.email_hint')" required>
                    <input id="email" name="email" type="email" class="hc-input ltr" value="{{ old('email', $account->email) }}" maxlength="190" autocomplete="email" required>
                </x-hc.field>
            @endif
            <x-hc.button type="submit" icon="arrow">{{ __('password.send') }}</x-hc.button>
        </form>
        @endunless
    </x-hc.card>
</x-layouts.hc>
