{{-- Schema v5: every attachment the account may read in a center, in one place. Shared theme classes only. --}}
@php($ar = app()->getLocale() === 'ar')
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_follow') }}</p><h1>{{ __('attachments.page_title') }}</h1><p>{{ __('attachments.page_intro') }}</p></div>
        @if($canAdd)
            <button type="button" class="hc-btn hc-btn-primary" x-data x-on:click="Livewire.dispatch('attachments-pick', @js(['center' => $centerId, 'owner' => $owner]))" aria-haspopup="dialog"><x-hc.icon name="plus" :size="18"/>{{ __('attachments.add') }}</button>
        @endif
    </header>

    <x-hc.card flush>
        <div class="hc-toolbar">
            @if($centers->count() > 1)
                <div class="hc-field"><label class="hc-label" for="att-center">{{ __('attachments.center') }}</label>
                    <select id="att-center" class="hc-select" wire:model.live="centerId">
                        @foreach($centers as $center)<option value="{{ $center->id }}">{{ $ar ? $center->name_ar : $center->name_en }}</option>@endforeach
                    </select></div>
            @endif
            <div class="hc-field grow"><label class="hc-label" for="att-search">{{ __('attachments.search') }}</label>
                <input id="att-search" type="search" class="hc-input" wire:model.live.debounce.300ms="search" maxlength="100"></div>
            <div class="hc-field"><label class="hc-label" for="att-owner">{{ __('attachments.owner_kind') }}</label>
                <select id="att-owner" class="hc-select" wire:model.live="owner">
                    <option value="">{{ __('attachments.all_kinds') }}</option>
                    @foreach($owners as $kind)<option value="{{ $kind }}">{{ __('attachments.owners.'.$kind) }}</option>@endforeach
                </select></div>
            <div class="hc-field"><label class="hc-label" for="att-category">{{ __('attachments.category') }}</label>
                <select id="att-category" class="hc-select" wire:model.live="category">
                    <option value="">{{ __('attachments.all_categories') }}</option>
                    @foreach($categories as $c)<option value="{{ $c->id }}">{{ $ar ? $c->name_ar : ($c->name_en ?: $c->name_ar) }}</option>@endforeach
                </select></div>
            <div class="hc-field"><label class="hc-label" for="att-from">{{ __('attachments.from') }}</label>
                <input id="att-from" type="date" class="hc-input" wire:model.live="from"></div>
            <div class="hc-field"><label class="hc-label" for="att-to">{{ __('attachments.to') }}</label>
                <input id="att-to" type="date" class="hc-input" wire:model.live="to"></div>
        </div>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('attachments.page_title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('attachments.name') }}</th><th scope="col">{{ __('attachments.belongs_to') }}</th>
                    <th scope="col">{{ __('attachments.category') }}</th><th scope="col">{{ __('attachments.document_date') }}</th>
                    <th scope="col">{{ __('attachments.added') }}</th><th scope="col">{{ __('attachments.actions') }}</th>
                </tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        @php($url = route('attachments.show', ['locale' => app()->getLocale(), 'attachment' => $row->id]))
                        @php($label = $labels[$row->owner_kind][$row->owner_id] ?? '#'.$row->owner_id)
                        @php($recordUrl = App\Livewire\Attachments\Index::recordUrl($row->owner_kind, (int) $row->center_id, $row->owner_id))
                        <tr wire:key="att-row-{{ $row->id }}">
                            <td data-label="{{ __('attachments.name') }}">
                                <a href="{{ $url }}" target="_blank" rel="noopener" dir="auto" style="font-weight:600;word-break:break-word">{{ $row->title ?: $row->original_name }}</a>
                                @if($row->title)<div class="hc-hint" dir="auto">{{ $row->original_name }}</div>@endif
                                @if($row->note)<div class="hc-hint" dir="auto">{{ \Illuminate\Support\Str::limit($row->note, 120) }}</div>@endif
                            </td>
                            <td data-label="{{ __('attachments.belongs_to') }}">
                                <span class="muted">{{ __('attachments.owners.'.$row->owner_kind) }}:</span>
                                @if($recordUrl)<a href="{{ $recordUrl }}" dir="auto">{{ $label }}</a>@else<span dir="auto">{{ $label }}</span>@endif
                            </td>
                            <td data-label="{{ __('attachments.category') }}">@if($row->category_ar)<x-hc.badge>{{ $ar ? $row->category_ar : ($row->category_en ?: $row->category_ar) }}</x-hc.badge>@else<span class="muted">—</span>@endif</td>
                            <td data-label="{{ __('attachments.document_date') }}"><span dir="ltr">{{ $row->document_date ?? '—' }}</span></td>
                            <td data-label="{{ __('attachments.added') }}"><span dir="ltr">{{ $row->created_at ? substr($row->created_at, 0, 16) : '—' }}</span> · {{ $row->uploaded_by ?? '—' }}</td>
                            <td class="full"><div style="display:flex;flex-wrap:wrap;gap:8px">
                                <x-hc.button variant="secondary" size="sm" icon="download" :href="$url.'?download=1'">{{ __('attachments.download') }}</x-hc.button>
                                <x-attachments.button :owner="$row->owner_kind" :id="$row->owner_id" :center="$row->center_id" :name="$label" :partner="$row->distribution_partner_id" />
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">
                            <x-hc.empty :title="__($search !== '' || $owner !== '' || $category !== '' || $from !== '' || $to !== '' ? 'attachments.empty_filtered' : 'attachments.empty')" icon="file">
                                @if($search !== '' || $owner !== '' || $category !== '' || $from !== '' || $to !== '')
                                    <x-hc.button icon="x" variant="secondary" size="sm" wire:click="clearFilters">{{ __('attachments.clear_filters') }}</x-hc.button>
                                @else{{ __('attachments.empty_hint') }}@endif
                            </x-hc.empty>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding:16px">{{ $rows->links() }}</div>
    </x-hc.card>

    <livewire:attachments.panel />
</div>
