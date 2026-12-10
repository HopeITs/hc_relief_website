{{-- Excel and PDF of one family or person file; shown only to an account that may export in that center. --}}
@props(['type', 'center', 'id'])
@if(app(\App\Services\AccountAccess::class)->check(auth()->user(), $center, 'reports.export'))
    @php($url = fn ($format) => route('records.export', ['locale' => app()->getLocale(), 'type' => $type, 'center' => $center, 'id' => $id, 'format' => $format]))
    <x-hc.button variant="secondary" icon="table" :href="$url('xlsx')">Excel</x-hc.button>
    <x-hc.button variant="secondary" icon="printer" :href="$url('pdf')">PDF</x-hc.button>
@endif
