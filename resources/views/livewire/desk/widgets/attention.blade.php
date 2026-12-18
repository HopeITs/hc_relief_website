<div class="hc-card hc-w-card">
    <header class="hc-w-head"><div><h2>{{ __('desk.w.attention') }}</h2><p>{{ __('desk.wd.attention') }}</p></div></header>
    @if($data === [])
        <div class="hc-w-clear"><x-hc.icon name="shield" :size="28"/><strong>{{ __('desk.attention_clear') }}</strong></div>
    @else
    <ul class="hc-attn">
        @foreach($data as $a)
        <li><a href="{{ $a['url'] }}" wire:navigate class="is-{{ $a['tone'] }}"><span>{{ __('desk.attn_'.$a['key']) }}</span><b>{{ number_format($a['count']) }}</b></a></li>
        @endforeach
    </ul>
    @endif
</div>
