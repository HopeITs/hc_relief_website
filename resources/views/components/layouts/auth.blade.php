@props(['title', 'switchUrl' => null])
@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#be1f24">
    <link rel="icon" href="{{ asset('assets/icons/favicon.svg') }}?v=2" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/icons/apple-touch-icon.png') }}?v=2">
    <title>{{ $title }} · {{ __('hc.brand') }}</title>
    <script>try { var t = localStorage.getItem('hc.theme'); if (t === 'dark' || t === 'light') document.documentElement.dataset.theme = t; } catch (e) {}</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="hc-auth">
    <section class="hc-auth-art">
        {{-- One logo per screen (brand rule): the Hope Relief logo sits above the form, so this panel carries words only. --}}
        <span aria-hidden="true"></span>
        <div>
            <h1>{{ __('hc.login_heading') }}</h1>
            <p>{{ __('hc.login_intro') }}</p>
        </div>
        <p style="font-size:.85rem">{{ __('hc.organization') }}</p>
    </section>
    <main class="hc-auth-form">
        <div class="hc-auth-panel">
            <x-hc.logo :width="240" style="align-self:flex-start;margin-block-end:8px"/>
            <div class="hc-auth-head">
                <h2>{{ $title }}</h2>
                <a class="hc-btn hc-btn-ghost hc-btn-sm" href="{{ $switchUrl ?? url(preg_replace('#^/(ar|en)#', '/'.($locale === 'ar' ? 'en' : 'ar'), request()->getPathInfo())) }}" lang="{{ $locale === 'ar' ? 'en' : 'ar' }}"><x-hc.icon name="globe" :size="16"/>{{ $locale === 'ar' ? 'English' : 'العربية' }}</a>
            </div>
            {{ $slot }}
        </div>
    </main>
</div>
</body>
</html>
