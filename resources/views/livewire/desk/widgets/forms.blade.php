<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.forms') }}</h2><p>{{ __('desk.wd.forms') }}</p></div><a class="hc-btn hc-btn-secondary hc-btn-sm" href="{{ route('forms.index', ['locale' => app()->getLocale(), 'center' => $centerId]) }}" wire:navigate>{{ __('desk.open') }}</a></header>
    @if($data === [])
        <p class="hc-hint hc-w-none">{{ __('desk.forms_none') }}</p>
    @else
    <ul class="hc-lines">
        @foreach($data as $f)
        <li><span><a href="{{ route('forms.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'form' => $f->id]) }}" wire:navigate><bdi>{{ $f->name }}</bdi></a></span><b>{{ trans_choice('desk.forms_filled', (int) $f->filled, ['count' => number_format($f->filled)]) }}</b></li>
        @endforeach
    </ul>
    @endif
</div>
