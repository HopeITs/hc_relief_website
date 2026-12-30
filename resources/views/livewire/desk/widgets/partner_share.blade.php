@php($money = fn ($v) => number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2))
<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.partner_share') }}</h2><p>{{ __('desk.wd.partner_share') }}</p></div><a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ route('partner.home', ['locale' => app()->getLocale()]) }}" wire:navigate>{{ __('desk.open') }}</a></header>
    @forelse($data as $p)
    <div class="hc-w-body">
        @if(count($data) > 1)<h3 dir="auto">{{ $p['name'] }}</h3>@endif
        <dl class="hc-w-facts">
            <div><dt>{{ __('partner_portal.incoming') }}</dt><dd class="ltr">{{ $money($p['incoming']) }}</dd></div>
            <div><dt>{{ __('budgets.delivered') }}</dt><dd class="ltr">{{ $money($p['delivered']) }}</dd></div>
            <div><dt>{{ __('budgets.remaining') }}</dt><dd class="ltr">{{ $money($p['closing']) }}</dd></div>
        </dl>
    </div>
    @empty
        <p class="hc-hint hc-w-none">{{ __('partner_portal.no_partner') }}</p>
    @endforelse
</div>
