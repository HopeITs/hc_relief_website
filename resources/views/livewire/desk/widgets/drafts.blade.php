<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.drafts') }}</h2><p>{{ __('desk.wd.drafts') }}</p></div></header>
    @if($data === [])
        <p class="hc-hint hc-w-none">{{ __('desk.drafts_none') }}</p>
    @else
    <ul class="hc-lines">
        @foreach(array_slice($data, 0, 6) as $d)
        <li><span>{{ __('desk.draft_'.$d['kind']) }} @if($d['code'])<bdi dir="auto" class="hc-task-code">{{ $d['code'] }}</bdi>@endif<small class="ltr">{{ $d['at'] }}</small></span>
            <a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ $d['url'] }}" wire:navigate aria-label="{{ __('desk.draft_go') }}: {{ __('desk.draft_'.$d['kind']) }} {{ $d['code'] }}">{{ __('desk.draft_go') }}</a></li>
        @endforeach
    </ul>
    @endif
</div>
