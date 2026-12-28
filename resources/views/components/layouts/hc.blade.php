@props(['title' => null])
@php
    $account = auth()->user();
    $locale = app()->getLocale();
    $other = $locale === 'ar' ? 'en' : 'ar';
    $route = request()->route();
    $languageUrl = $route?->getName() ? route($route->getName(), array_merge($route->parameters(), ['locale' => $other])).(request()->getQueryString() ? '?'.request()->getQueryString() : '') : url($other);
    $nav = $account ? \App\Support\Navigation::for($account) : [];
    $firstGroup = collect(array_keys($nav))->first(fn ($group) => $group !== 'main');
    $anyHere = collect($nav)->except(['main', 'help'])->flatten(1)->contains('current', true);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#be1f24">
    <link rel="icon" href="{{ asset('assets/icons/favicon.svg') }}?v=2" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/icons/apple-touch-icon.png') }}?v=2">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <title>{{ $title ? $title.' · ' : '' }}{{ __('hc.brand') }}</title>
    <script>try { var t = localStorage.getItem('hc.theme'); if (t === 'dark' || t === 'light') document.documentElement.dataset.theme = t; } catch (e) {}</script>
    <script>try { if (localStorage.getItem('hc-density') === 'compact') document.documentElement.dataset.density = 'compact'; } catch (e) {}</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<script>try { if (localStorage.getItem('hc.rail') === '1') document.documentElement.classList.add('rail-pending'); } catch (e) {}</script>
<body x-data="{ nav: false, rail: document.documentElement.classList.contains('rail-pending'), theme: document.documentElement.dataset.theme || 'auto',
        setTheme(t) { this.theme = t; if (t === 'auto') { delete document.documentElement.dataset.theme } else { document.documentElement.dataset.theme = t } try { localStorage.setItem('hc.theme', t) } catch (e) {} },
        toggleRail() { this.rail = !this.rail; document.documentElement.classList.remove('rail-pending'); try { localStorage.setItem('hc.rail', this.rail ? '1' : '0') } catch (e) {} } }"
      :class="{ 'is-rail': rail }"
      x-init="const s = () => document.body.classList.toggle('is-scrolled', window.scrollY > 4); s(); window.addEventListener('scroll', s, { passive: true })"
      @keydown.escape.window="nav = false">
<a class="skip-link" href="#main">{{ __('hc.skip') }}</a>
<header class="hc-header">
    <button class="hc-icon-btn hc-menu-toggle" type="button" @click="nav = !nav" :aria-expanded="nav" aria-controls="hc-sidebar" aria-label="{{ __('hc.menu') }}"><x-hc.icon name="menu"/></button>
    <button class="hc-icon-btn hc-rail-toggle" type="button" @click="toggleRail()" :aria-pressed="rail" :aria-label="rail ? @js(__('hc.expand_menu')) : @js(__('hc.collapse_menu'))" :title="rail ? @js(__('hc.expand_menu')) : @js(__('hc.collapse_menu'))"><x-hc.icon name="menu"/></button>
    <a class="hc-brand" href="{{ route('home', ['locale' => $locale]) }}" aria-label="{{ __('hc.brand') }} · {{ __('hc.organization') }}">
        <x-hc.logo :width="160"/>
    </a>
    <div class="hc-header-actions">
        @if($account)<livewire:search.palette/>@endif
        <div style="position:relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
            <button class="hc-icon-btn" type="button" @click="open = !open" :aria-expanded="open" aria-label="{{ __('hc.theme') }}" title="{{ __('hc.theme') }}">
                <x-hc.icon name="sun" x-show="theme !== 'dark'"/><x-hc.icon name="moon" x-show="theme === 'dark'" x-cloak/>
            </button>
            <div class="hc-dropdown" x-show="open" x-cloak>
                <button type="button" @click="setTheme('light'); open = false"><x-hc.icon name="sun" :size="18"/>{{ __('hc.theme_light') }}</button>
                <button type="button" @click="setTheme('dark'); open = false"><x-hc.icon name="moon" :size="18"/>{{ __('hc.theme_dark') }}</button>
                <button type="button" @click="setTheme('auto'); open = false"><x-hc.icon name="settings" :size="18"/>{{ __('hc.theme_auto') }}</button>
            </div>
        </div>
        <a @class(['hc-icon-btn', 'hc-lang-top' => $account]) href="{{ $languageUrl }}" lang="{{ $other }}" title="{{ $other === 'en' ? 'English' : 'العربية' }}" aria-label="{{ $other === 'en' ? 'English' : 'العربية' }}"><x-hc.icon name="globe"/></a>
        @if($account)
        <div style="position:relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
            <button class="hc-icon-btn" type="button" @click="open = !open" :aria-expanded="open" aria-label="{{ __('hc.account') }}"><x-hc.icon name="user"/></button>
            <div class="hc-dropdown" x-show="open" x-cloak>
                <div class="who"><strong class="ltr">{{ $account->username }}</strong>{{ __('hc.signed_in') }}@if($scopeWords = App\Support\DataScope::words())<span>{{ __('scope.yours', ['what' => $scopeWords]) }}</span>@endif</div>
                <a class="hc-lang-menu" href="{{ $languageUrl }}" lang="{{ $other }}"><x-hc.icon name="globe" :size="18"/>{{ $other === 'en' ? 'English' : 'العربية' }}</a>
                <a href="{{ route('account.password', ['locale' => $locale]) }}"><x-hc.icon name="shield" :size="18"/>{{ __('password.title') }}</a>
                <div x-data="hcInstall()" x-show="can" x-cloak><button type="button" @click="install()"><x-hc.icon name="plus" :size="18"/>{{ __('hc.install_app') }}</button><p class="hc-hint" x-show="hint" style="padding:4px 12px;max-width:240px">{{ __('hc.install_ios') }}</p></div>
                <form method="POST" action="{{ route('auth.logout', ['locale' => $locale]) }}">@csrf<button type="submit"><x-hc.icon name="logout" :size="18"/>{{ __('hc.logout') }}</button></form>
            </div>
        </div>
        @endif
    </div>
</header>
<button class="hc-backdrop" x-show="nav" x-cloak @click="nav = false" tabindex="-1" aria-label="{{ __('hc.close_menu') }}"></button>
<aside id="hc-sidebar" class="hc-sidebar" :class="{ 'is-open': nav }">
    <nav aria-label="{{ __('hc.navigation') }}">
        @foreach($nav as $group => $items)
            @php($shown = array_values(array_filter($items, fn ($item) => $item['list'])))
            @continue($shown === [])
            @if($group === 'main' || $group === 'help')
                @if($group === 'help')
                    <div class="hc-nav-end">
                @endif
                @foreach($shown as $item)
                    @include('partials.nav-link')
                @endforeach
                @if($group === 'help')
                    </div>
                @else
                    <livewire:pages.pinned/>
                @endif
            @else
                {{-- The group of the open page is open; the others stay as the reader left them on this device. --}}
                @php($here = collect($items)->contains('current', true) || ($group === $firstGroup && ! $anyHere))
                <div class="hc-nav-section {{ $here ? 'is-open' : '' }}" data-nav-group="{{ $group }}" x-data="hcNavGroup(@js($group), @js($here))" :class="{ 'is-open': open }">
                    <button type="button" class="hc-nav-group" @click="toggle()" aria-expanded="{{ $here ? 'true' : 'false' }}" :aria-expanded="open ? 'true' : 'false'" aria-controls="nav-group-{{ $group }}"><span>{{ __('hc.group_'.$group) }}</span><x-hc.icon name="chevron" :size="16"/></button>
                    <div class="hc-nav-items" id="nav-group-{{ $group }}">
                        @foreach($shown as $item)
                            @include('partials.nav-link')
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
    </nav>
</aside>
<main id="main" class="hc-main" tabindex="-1">
    @if(app()->environment('local', 'testing'))<x-hc.alert type="warning" style="margin-block-end:16px">{{ __('hc.synthetic_notice') }}</x-hc.alert>@endif
    <div class="hc-letterhead" aria-hidden="true"><div><strong>{{ __('hc.organization') }}</strong><span>{{ __('hc.brand') }} · <span class="ltr">{{ now()->format('Y-m-d H:i') }}</span></span></div><img src="{{ asset('assets/brand/hope-relief-light.svg') }}" alt=""></div>
    {{ $slot }}
</main>
@if($account)
<nav class="hc-bottombar" aria-label="{{ __('hc.bottom_navigation') }}">
    @foreach(\App\Support\Navigation::bottomBar($nav) as $item)
        <a href="{{ $item['url'] }}" @if($item['current']) aria-current="page" @endif><span class="hc-bottombar-icon"><x-hc.icon :name="$item['icon']" :size="22"/></span><span>{{ __(Lang::has('hc.short_'.$item['key']) ? 'hc.short_'.$item['key'] : 'hc.nav_'.$item['key']) }}</span></a>
    @endforeach
    <a href="{{ route('pages.index', ['locale' => $locale]) }}" @if(request()->routeIs('pages.index')) aria-current="page" @endif><span class="hc-bottombar-icon"><x-hc.icon name="table" :size="22"/></span><span>{{ __('hc.nav_all_pages') }}</span></a>
</nav>
@endif
@livewireScripts
</body>
</html>
