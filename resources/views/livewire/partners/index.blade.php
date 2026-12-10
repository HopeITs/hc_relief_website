{{-- T09: partners, their group, logo and program links. Desktop Partner_Form + the "ممول-شريك" list, on the shared theme. --}}
@php($ar = app()->getLocale() === 'ar')
@php($name = fn ($row, $a = 'name_ar', $e = 'name_en') => $ar ? $row->{$a} : ($row->{$e} ?: $row->{$a}))
<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.group_distributions') }}</p><h1>{{ __('partners.title') }}</h1><p>{{ __('partners.intro') }}</p></div>
        @if($canManage)<x-hc.button wire:click="create" icon="plus" wire:loading.attr="disabled">{{ __('partners.add') }}</x-hc.button>@endif
    </header>
    @if(session('partners_status') && !$open)<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('partners_status') }}</x-hc.alert></div>@endif
    @error('record')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror

    <x-hc.card flush>
        <div class="hc-toolbar">
            @if($centers->count() > 1)
            <div class="hc-field"><label class="hc-label" for="partners-center">{{ __('partners.center') }}</label>
                <select id="partners-center" class="hc-select" wire:model.live="centerId">
                    @foreach($centers as $center)<option value="{{ $center->id }}">{{ $ar ? $center->name_ar : $center->name_en }}</option>@endforeach
                </select></div>
            @endif
            <div class="hc-field grow"><label class="hc-label" for="partners-search">{{ __('partners.search') }}</label>
                <input id="partners-search" type="search" class="hc-input" wire:model.live.debounce.300ms="search" maxlength="100" placeholder="{{ __('partners.search_hint') }}"></div>
            <div class="hc-field"><label class="hc-label" for="partners-group">{{ __('partners.fields.partner_group_id') }}</label>
                <select id="partners-group" class="hc-select" wire:model.live="group">
                    <option value="">{{ __('partners.all') }}</option>
                    @foreach($groups as $g)<option value="{{ $g->id }}">{{ $name($g) }}</option>@endforeach
                </select></div>
            <div class="hc-field"><label class="hc-label" for="partners-program">{{ __('partners.program') }}</label>
                <select id="partners-program" class="hc-select" wire:model.live="program">
                    <option value="">{{ __('partners.all') }}</option>
                    @foreach($programs as $p)<option value="{{ $p->id }}">{{ $name($p) }}</option>@endforeach
                </select></div>
            <div class="hc-field"><label class="hc-label" for="partners-status">{{ __('partners.status') }}</label>
                <select id="partners-status" class="hc-select" wire:model.live="status">
                    @foreach(['active', 'inactive', 'all'] as $s)<option value="{{ $s }}">{{ __('partners.statuses.'.$s) }}</option>@endforeach
                </select></div>
        </div>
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
                            <div style="display:flex;gap:12px;align-items:center">
                                @php($logo = App\Services\Attachments\AttachmentStore::logoUrl('partner', $row->id, $row->logo_path))
                                @if($logo)<img src="{{ $logo }}" alt="" width="36" height="36" loading="lazy" style="object-fit:contain;border-radius:var(--radius-sm);background:var(--surface)">@else<span aria-hidden="true" style="display:inline-grid;place-items:center;width:36px;height:36px;border-radius:var(--radius-sm);background:var(--brand-soft);color:var(--brand-ink);font-weight:600">{{ mb_substr($row->name_ar, 0, 1) }}</span>@endif
                                <div><strong dir="rtl">{{ $row->name_ar }}</strong>@if($row->name_en)<div class="muted" dir="ltr" style="font-size:.85rem">{{ $row->name_en }}</div>@endif</div>
                            </div>
                        </td>
                        <td data-label="{{ __('partners.fields.partner_group_id') }}">{{ $row->group_ar ? ($ar ? $row->group_ar : ($row->group_en ?: $row->group_ar)) : '—' }}</td>
                        <td data-label="{{ __('partners.programs') }}">
                            @forelse($row->programs as $link)<x-hc.badge :tone="$link->is_active ? null : 'warn'">{{ $link->code }}@unless($link->is_active) · {{ __('partners.statuses.inactive') }}@endunless</x-hc.badge> @empty<span class="muted">{{ __('partners.no_programs') }}</span>@endforelse
                        </td>
                        <td data-label="{{ __('partners.active_families') }}">{{ number_format($row->active_families) }}</td>
                        <td data-label="{{ __('partners.status') }}"><x-hc.badge :tone="$row->is_active ? 'ok' : 'warn'">{{ __($row->is_active ? 'partners.statuses.active' : 'partners.statuses.inactive') }}</x-hc.badge></td>
                        <td class="full"><div style="display:flex;flex-wrap:wrap;gap:8px">
                            <x-hc.button variant="secondary" size="sm" :icon="$canManage ? 'pencil' : 'eye'" wire:click="edit({{ $row->id }})" wire:loading.attr="disabled">{{ __($canManage ? 'partners.edit' : 'partners.view') }}</x-hc.button>
                            <x-attachments.button owner="partner" :id="$row->id" :center="$centerId" :count="$attachmentCounts[$row->id] ?? 0" :name="$name($row)" />
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-hc.empty :title="__('partners.empty')" icon="layers">{{ __('partners.empty_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())<div style="padding:16px">{{ $rows->links() }}</div>@endif
    </x-hc.card>

    @if($open)
    <x-hc.drawer id="partner-drawer" :title="$editing ? $editing->name_ar : __('partners.add')">
        @if(session('partners_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('partners_status') }}</x-hc.alert></div>@endif
        <form wire:submit="save" id="partner-form" style="display:grid;gap:16px">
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
        </form>

        @if($editing)
            <hr style="border:0;border-block-start:1px solid var(--line);margin-block:20px">
            <livewire:attachments.logo owner="partner" :owner-id="$editing->id" :center-id="$centerId" :key="'logo-'.$editing->id" />

            <hr style="border:0;border-block-start:1px solid var(--line);margin-block:20px">
            <section aria-labelledby="partner-programs-title">
                @if($canLists || $canBalances)
                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-block-end:16px">
                    @if($canLists)<x-hc.button variant="secondary" size="sm" icon="clipboard" :href="route('distribution-lists.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $editing->id])">{{ __('distributions.lists_title') }}</x-hc.button>@endif
                    @if($canBalances)<x-hc.button variant="secondary" size="sm" icon="coins" :href="route('balances.index', ['locale' => app()->getLocale(), 'center' => $centerId, 'partner' => $editing->id])">{{ __('hc.nav_balances') }}</x-hc.button>@endif
                </div>
                @endif
                <h3 id="partner-programs-title" style="margin-block-end:4px">{{ __('partners.programs') }}</h3>
                <p class="hc-hint" style="margin-block-end:12px">{{ __('partners.programs_hint') }}</p>
                @error('link')<div style="margin-block-end:12px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
                <ul style="list-style:none;padding:0;margin:0;display:grid;gap:8px">
                    @forelse($editing->programs as $link)
                    <li wire:key="link-{{ $link->id }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;padding:10px 12px;border:1px solid var(--line);border-radius:var(--radius-sm)">
                        <div>
                            <strong>{{ $name($link) }}</strong> <span class="muted ltr">{{ $link->code }}</span>
                            <div class="hc-hint">{{ trans_choice('partners.link_usage', $link->active_families, ['families' => $link->active_families, 'distributions' => $link->distributions]) }}</div>
                        </div>
                        <div style="display:flex;gap:8px;align-items:center">
                            <x-hc.badge :tone="$link->is_active ? 'ok' : 'warn'">{{ __($link->is_active ? 'partners.statuses.active' : 'partners.statuses.inactive') }}</x-hc.badge>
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
                <form wire:submit="link" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-block-start:12px">
                    <x-hc.field :label="__('partners.add_program')" for="partner-program" :error="$errors->first('program_id')" style="flex:1 1 200px">
                        <select id="partner-program" class="hc-select" wire:model="newProgram">
                            <option value="">{{ __('partners.choose_program') }}</option>
                            @foreach($available as $p)<option value="{{ $p->id }}">{{ $name($p) }} ({{ $p->code }})</option>@endforeach
                        </select>
                    </x-hc.field>
                    <x-hc.button type="submit" variant="secondary" icon="plus" wire:loading.attr="disabled">{{ __('partners.link') }}</x-hc.button>
                </form>
                @endif
            </section>
        @endif

        <x-slot:footer>
            <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;width:100%">
                <div style="display:flex;gap:8px">
                    @if($canManage)<x-hc.button icon="check" type="submit" form="partner-form" wire:loading.attr="disabled">{{ __('partners.save') }}</x-hc.button>@endif
                    <x-hc.button variant="secondary" wire:click="close">{{ __($canManage ? 'partners.cancel' : 'partners.close') }}</x-hc.button>
                </div>
                @if($canManage && $editing)
                    <x-hc.button icon="trash" variant="danger" wire:click="delete({{ $editing->id }})" wire:confirm="{{ __('partners.confirm_delete') }}" wire:loading.attr="disabled">{{ __('partners.delete') }}</x-hc.button>
                @endif
            </div>
        </x-slot:footer>
    </x-hc.drawer>
    @endif
    <livewire:attachments.panel />
</div>
