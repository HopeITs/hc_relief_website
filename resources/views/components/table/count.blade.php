{{-- How many rows the list has now, and of how many when it is searched or filtered. --}}
@props(['rows', 'all' => null])
<span class="hc-ts-count" role="status">{{ trans_choice('tables.results', $rows->total(), ['count' => number_format($rows->total())]) }}@if($all !== null && $all > $rows->total()) {{ __('tables.of_all', ['total' => number_format($all)]) }}@endif</span>
