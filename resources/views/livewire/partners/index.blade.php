{{-- R21 (T09): the partners, and the file of one as a page: names and group, logo, funders, attachments; its balance is the tab beside it. --}}
@php($ar = app()->getLocale() === 'ar')
@php($name = fn ($row, $a = 'name_ar', $e = 'name_en') => $ar ? $row->{$a} : ($row->{$e} ?: $row->{$a}))
@php($at = ['locale' => app()->getLocale(), 'center' => $centerId])
<div class="dist-screen">
@if($open)
    <header class="hc-page-head">
        <div>
            <nav class="dist-back" aria-label="{{ __('partners.title') }}"><x-hc.button variant="secondary" size="sm" wire:click="close">{{ __('partners.back') }}</x-hc.button></nav>
            <h1 dir="auto">{{ $editing ? $name($editing) : __('partners.add') }}</h1>
        </div>
        @if($editing)
        <div class="dist-actions">
            @if($canLists)<x-hc.button variant="secondary" icon="clipboard" :href="route('distribution-lists.index', $at + ['partner' => $editing->id])">{{ __('distributions.lists_title') }}</x-hc.button>@endif
            <livewire:desk.follow :record="'p:'.$editing->id" :center="$centerId" :key="'follow-p-'.$editing->id"/>
            <x-attachments.button owner="partner" :id="$editing->id" :center="$centerId" :count="$attachmentCounts[$editing->id] ?? 0" :name="$name($editing)" size=""/>
        </div>
        @endif
    </header>
    @if($editing)<x-partners.tabs :center="$centerId" on="file" :partner="$editing->id"/>@endif
    @if(session('partners_status'))<div class="dist-notice"><x-hc.alert type="success">{{ session('partners_status') }}</x-hc.alert></div>@endif
    @error('record')<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
    <div class="partner-file">
        <x-hc.card>
            <form wire:submit="save" id="partner-form" class="pay-stack">
                <h2>{{ __('partners.info') }}</h2>
                <x-hc.field :label="__('partners.fields.name_ar')" for="partner-name-ar" :error="$errors->first('name_ar')" required>
                    <input id="partner-name-ar" class="hc-input" dir="rtl" wire:model="form.name_ar" maxlength="100" required @disabled(!$canManage) aria-invalid="{{ $errors->has('name_ar') ? 'true' : 'false' }}">
                </x-hc.field>
                <x-hc.field :label="__('partners.fields.name_en')" for="partner-name-en" :error="$errors->first('name_en')">
                    <input id="partner-name-en" class="hc-input" dir="ltr" wire:model="form.name_en" maxlength="100" @disabled(!$canManage) aria-invalid="{{ $errors->has('name_en') ? 'true' : 'false' }}">
                </x-hc.field>
                <x-hc.field :label="__('partners.fields.partner_group_id')" for="partner-group" :error="$errors->first('partner_group_id')" required>
                    <select id="partner-group" class="hc-select" wire:model="form.partner_group_id" required @disabled(!$canManage) aria-invalid="{{ $errors->has('partner_group_id') ? 'true' : 'false' }}">
                        <option value="">{{ __('partners.choose_group') }}</option>
                        @foreach($groups as $g)@if($g->is_active || (string) $g->id === (string) ($form['partner_group_id'] ?? ''))<option value="{{ $g->id }}">{{ $name($g) }}</option>@endif @endforeach
                    </select>
                </x-hc.field>
                <div>
                    <label class="hc-check"><input type="checkbox" wire:model="form.is_active" @disabled(!$canManage)><span>{{ __('partners.fields.is_active') }}</span></label>
                    @error('is_active')<p class="hc-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="dist-actions partner-end">
                    <div class="dist-actions">
                        @if($canManage)<x-hc.button icon="check" type="submit" wire:loading.attr="disabled">{{ __('partners.save') }}</x-hc.button>@endif
                        <x-hc.button variant="secondary" wire:click="close">{{ __($canManage ? 'partners.cancel' : 'partners.close') }}</x-hc.button>
                    </div>
                    @if($canManage && $editing)<x-hc.button icon="trash" variant="danger" wire:click="delete({{ $editing->id }})" wire:confirm="{{ __('partners.confirm_delete') }}" wire:loading.attr="disabled">{{ __('partners.delete') }}</x-hc.button>@endif
                </div>
            </form>
        </x-hc.card>
        @if($editing)
        <x-hc.card>
            <livewire:attachments.logo owner="partner" :owner-id="$editing->id" :center-id="$centerId" :key="'logo-'.$editing->id" />
        </x-hc.card>
        <x-hc.card class="is-wide" aria-labelledby="partner-programs-title">
            <h2 id="partner-programs-title">{{ __('partners.programs') }}</h2>
            <p class="hc-hint">{{ __('partners.programs_hint') }}</p>
            @error('link')<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
            <ul class="partner-links">
                @forelse($editing->programs as $link)
                <li wire:key="link-{{ $link->id }}">
                    <div>
                        <strong>{{ $name($link) }}</strong> <span class="muted ltr">{{ $link->code }}</span>
                        <div class="hc-hint">{{ trans_choice('partners.link_usage', $link->active_families, ['families' => $link->active_families, 'distributions' => $link->distributions]) }}</div>
                    </div>
                    <div class="dist-actions">
                        <x-hc.badge :tone="$link->is_active ? 'ok' : 'warn'">{{ __($link->is_active ? 'partners.statuses.active' : 'partners.statuses.inactive') }}</x-hc.badge>
                        @if($canCards && $link->active_families)<x-hc.button variant="secondary" size="sm" icon="printer" :href="route('families.cards', $at + ['link' => $link->id])" target="_blank" rel="noopener">{{ __('partners.cards') }}</x-hc.button>@endif
                        @if($canManage)
                            <x-hc.button variant="secondary" size="sm" wire:click="toggleLink({{ $link->id }}, {{ $link->is_active ? 'false' : 'true' }})" wire:loading.attr="disabled">{{ __($link->is_active ? 'partners.deactivate' : 'partners.activate') }}</x-hc.button>
                            @if(!$link->active_families && !$link->distributions)
                                <x-hc.button icon="x" variant="danger" size="sm" wire:click="unlink({{ $link->id }})" wire:confirm="{{ __('partners.confirm_unlink') }}" wire:loading.attr="disabled">{{ __('partners.unlink') }}</x-hc.button>
                            @endif
                        @endif
                    </div>
                </li>
                @empty
                <li class="muted">{{ __('partners.no_programs') }}</li>
                @endforelse
            </ul>
            @if($canManage && $available->isNotEmpty())
            <form wire:submit="link" class="dist-line dist-after">
                <x-hc.field :label="__('partners.add_program')" for="partner-program" :error="$errors->first('program_id')">
                    <select id="partner-program" class="hc-select" wire:model="newProgram">
                        <option value="">{{ __('partners.choose_program') }}</option>
                        @foreach($available as $p)<option value="{{ $p->id }}">{{ $name($p) }} ({{ $p->code }})</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.button type="submit" variant="secondary" icon="plus" wire:loading.attr="disabled">{{ __('partners.link') }}</x-hc.button>
            </form>
            @endif
        </x-hc.card>
        @endif
    </div>
@else
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('partners.title') }}</h1><p>{{ __('partners.intro') }}</p></div>
        @if($canManage)<x-hc.button wire:click="create" icon="plus" wire:loading.attr="disabled">{{ __('partners.add') }}</x-hc.button>@endif
    </header>
    <x-partners.tabs :center="$centerId" on="file"/>
    @if(session('partners_status'))<div class="dist-notice"><x-hc.alert type="success">{{ session('partners_status') }}</x-hc.alert></div>@endif
    @error('record')<div class="dist-notice"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror

    <x-filters.deck :fields="$fields" :done="$askDone" :unknown="$askUnknown" search="search" :placeholder="__('partners.search_hint')">
        @if($centers->count() > 1)
        <div class="hc-field"><label class="hc-label" for="partners-center">{{ __('partners.center') }}</label>
            <select id="partners-center" class="hc-select" wire:model.live="centerId">
                @foreach($centers as $center)<option value="{{ $center->id }}">{{ $ar ? $center->name_ar : $center->name_en }}</option>@endforeach
            </select></div>
        @endif
    </x-filters.deck>
    <x-hc.card flush>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('partners.title') }}</caption>
                <thead><tr>
                    <th scope="col">{{ __('partners.fields.name_ar') }}</th><th scope="col">{{ __('partners.fields.partner_group_id') }}</th>
                    <th scope="col">{{ __('partners.programs') }}</th><th scope="col">{{ __('partners.active_families') }}</th>
                    <th scope="col">{{ __('partners.status') }}</th><th scope="col"><span class="sr-only">{{ __('partners.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr wire:key="partner-{{ $row->id }}">
                        <td data-label="{{ __('partners.fields.name_ar') }}">
                            <div class="partner-name">
                                @php($logo = App\Services\Attachments\AttachmentStore::logoUrl('partner', $row->id, $row->logo_path))
                                @if($logo)<img src="{{ $logo }}" alt="" width="36" height="36" loading="lazy">@else<span aria-hidden="true" class="partner-letter">{{ mb_substr($row->name_ar, 0, 1) }}</span>@endif
                                <div><strong dir="rtl">{{ $row->name_ar }}</strong>@if($row->name_en)<small dir="ltr">{{ $row->name_en }}</small>@endif</div>
                            </div>
                        </td>
                        <td data-label="{{ __('partners.fields.partner_group_id') }}">{{ $row->group_ar ? ($ar ? $row->group_ar : ($row->group_en ?: $row->group_ar)) : '—' }}</td>
                        <td data-label="{{ __('partners.programs') }}">
                            @forelse($row->programs as $link)<x-hc.badge :tone="$link->is_active ? null : 'warn'">{{ $link->code }}@unless($link->is_active) · {{ __('partners.statuses.inactive') }}@endunless</x-hc.badge> @empty<span class="muted">{{ __('partners.no_programs') }}</span>@endforelse
                        </td>
                        <td data-label="{{ __('partners.active_families') }}">{{ number_format($row->active_families) }}</td>
                        <td data-label="{{ __('partners.status') }}"><x-hc.badge :tone="$row->is_active ? 'ok' : 'warn'">{{ __($row->is_active ? 'partners.statuses.active' : 'partners.statuses.inactive') }}</x-hc.badge></td>
                        <td class="full"><div class="dist-actions">
                            <x-hc.button variant="secondary" size="sm" :icon="$canManage ? 'pencil' : 'eye'" wire:click="edit({{ $row->id }})" wire:loading.attr="disabled">{{ __($canManage ? 'partners.edit' : 'partners.view') }}</x-hc.button>
                            <x-attachments.button owner="partner" :id="$row->id" :center="$centerId" :count="$attachmentCounts[$row->id] ?? 0" :name="$name($row)" />
                            @if($canBalances)<x-hc.button variant="secondary" size="sm" icon="coins" :href="route('balances.index', $at + ['partner' => $row->id])">{{ __('partners.balance') }}</x-hc.button>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-hc.empty :title="__('partners.empty')" icon="layers">{{ __('partners.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())<div class="dist-pages">{{ $rows->links() }}</div>@endif
    </x-hc.card>
@endif
    <livewire:attachments.panel />
</div>
