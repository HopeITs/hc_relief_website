{{-- R12: the fixed information in one line above a visit, for the family or one member. $facts = [label => value]. --}}
@props(['title', 'code' => null, 'codeHref' => null, 'facts' => [], 'edit' => null, 'editLabel' => __('record.edit_fixed')])
<section {{ $attributes->class('visit-fixed') }} aria-label="{{ __('record.fixed') }}: {{ $title }}">
    <div class="visit-fixed-facts">
        <strong><bdi>{{ $title }}</bdi>@if($code) @if($codeHref)<a class="row-link ltr" href="{{ $codeHref }}">{{ $code }}</a>@else<span class="ltr">{{ $code }}</span>@endif @endif</strong>
        @foreach($facts as $label => $value)<span><span class="visit-fixed-label">{{ $label }}:</span> <bdi>{{ $value }}</bdi></span>@endforeach
    </div>
    @if($edit)<x-hc.button icon="edit" size="sm" variant="secondary" :href="$edit">{{ $editLabel }}</x-hc.button>@endif
</section>
