{{-- The frozen lines of one family: single items, then each basket with the number of baskets. --}}
@forelse(\App\Services\Distributions\Contents\Entitlement::groups($lines) as $group)
    @if($group['kit'] !== null)<div dir="auto"><strong>{{ $group['kit'] }}</strong> <span class="ltr">× {{ $group['count'] }}</span></div>@endif
    @foreach($group['lines'] as $line)<div dir="auto" @if($group['kit'] !== null) style="padding-inline-start:12px" @endif>{{ $line['item_name'] }}: <span class="ltr">{{ \App\Services\Distributions\Contents\Entitlement::trim($line['total']) }}</span> {{ $line['unit'] }}</div>@endforeach
@empty
    —
@endforelse
