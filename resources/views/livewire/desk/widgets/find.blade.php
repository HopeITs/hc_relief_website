@php($at = ['locale' => app()->getLocale()])
@php($may = fn (string $c) => app(\App\Services\AccountAccess::class)->check(auth()->user(), $centerId, $c))
<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.find') }}</h2><p>{{ __('desk.wd.find') }}</p></div></header>
    <div class="hc-w-body">
        <button type="button" class="hc-find" x-data x-on:click="window.dispatchEvent(new KeyboardEvent('keydown', { code: 'KeyK', ctrlKey: true, bubbles: true }))"><x-hc.icon name="search" :size="20"/> {{ __('desk.find_hint') }}</button>
        <div class="hc-w-links">
            @if($may('families.manage'))<x-hc.button variant="secondary" size="sm" icon="plus" :href="route('families.create', $at)">{{ __('desk.find_family') }}</x-hc.button>@endif
            <x-hc.button variant="secondary" size="sm" icon="home-heart" :href="route('families.index', $at)">{{ __('hc.nav_families') }}</x-hc.button>
            @if($may('people.view'))<x-hc.button variant="secondary" size="sm" icon="user" :href="route('people.index', $at)">{{ __('hc.nav_people') }}</x-hc.button>@endif
            @if($may('visits.view'))<x-hc.button variant="secondary" size="sm" icon="calendar" :href="route('visits.index', $at)">{{ __('hc.nav_visits') }}</x-hc.button>@endif
        </div>
    </div>
</div>
