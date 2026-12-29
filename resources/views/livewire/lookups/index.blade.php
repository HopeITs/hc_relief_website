<div>
    <header class="hc-page-head">
        <div><p class="hc-eyebrow">{{ __('hc.nav_lookups') }}</p><h1>{{ __('lookups.title') }}</h1><p>{{ __('lookups.intro') }}</p></div>
    </header>
    @if(session('lookup_status'))<p role="status" class="hc-chip">{{ session('lookup_status') }}</p>@endif
    @if($errors->any())
        <div role="alert" class="hc-card" style="padding:16px;margin-block:16px"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <x-hc.card>
        <div class="hc-form-grid">
            <div class="hc-field"><label class="hc-label" for="lookup-table">{{ __('lookups.list') }}</label>
                <select id="lookup-table" class="hc-select" wire:model.live="table">
                    @foreach($tables as $key => $definition)<option value="{{ $key }}">{{ __('lookups.tables.'.$key) }}</option>@endforeach
                </select>
            </div>
            @if($centers->count() > 1)<div class="hc-field"><label class="hc-label" for="lookup-center">{{ __('lookups.center') }}</label>
                <select id="lookup-center" class="hc-select" wire:model.live="centerId">
                    @foreach($centers as $center)<option value="{{ $center->id }}">{{ app()->getLocale() === 'ar' ? $center->name_ar : $center->name_en }}</option>@endforeach
                </select>
            </div>@endif
            <div class="hc-field"><label class="hc-label" for="lookup-search">{{ __('lookups.search') }}</label><input id="lookup-search" type="search" class="hc-input" wire:model.live.debounce.300ms="search" maxlength="255"></div>
        </div>
        <p class="hc-hint" style="margin-block:12px">{{ __($scoped ? 'lookups.center_scope' : 'lookups.global_scope') }}</p>
        <x-hc.button icon="plus" wire:click="create" wire:loading.attr="disabled">{{ __('lookups.add') }}</x-hc.button>
        @if($table === 'programs')<x-hc.button variant="secondary" icon="layers" :href="route('funders.index', ['locale' => app()->getLocale(), 'center' => $centerId])">{{ __('funders.from_lookups') }}</x-hc.button>@endif
    </x-hc.card>
    @if($editing)
        <div style="margin-block:20px" wire:key="editor-{{ $table }}-{{ $centerId }}-{{ $editingId ?? 'new' }}">
            <x-hc.card :title="__($editingId ? 'lookups.edit' : 'lookups.add')">
                <form wire:submit="save">
                    <div class="hc-form-grid">
                        @foreach($fields as $field)
                            @php($name = $field['name'])
                            <div class="hc-field">
                                <label class="hc-label" for="lookup-{{ $name }}">{{ __('lookups.fields.'.$name) }} @if(!$field['nullable'])<span class="req">*</span>@endif</label>
                                @if($field['type'] === 'bool')
                                    <input id="lookup-{{ $name }}" type="checkbox" wire:model="form.{{ $name }}">
                                @elseif(str_starts_with($field['type'], 'enum:'))
                                    <select id="lookup-{{ $name }}" class="hc-select" wire:model="form.{{ $name }}">
                                        @foreach(explode(',', substr($field['type'], 5)) as $option)<option value="{{ $option }}">{{ __('lookups.scales.'.$option) }}</option>@endforeach
                                    </select>
                                @elseif($name === 'disease_category_id')
                                    <select id="lookup-{{ $name }}" class="hc-select" wire:model="form.{{ $name }}">
                                        <option value="">{{ __('lookups.no_category') }}</option>
                                        @foreach($categories as $category)<option value="{{ $category->id }}">{{ (app()->getLocale() === 'ar' ? $category->name_ar : $category->name_en) ?: $category->name_ar }}</option>@endforeach
                                    </select>
                                @else
                                    <input id="lookup-{{ $name }}" class="hc-input" wire:model="form.{{ $name }}"
                                        type="{{ in_array($field['type'], ['int', 'smallint']) ? 'number' : 'text' }}"
                                        @if(str_starts_with($field['type'], 'str:')) maxlength="{{ substr($field['type'], 4) }}" @else min="0" step="1" @endif
                                        @if(in_array($name, ['name_ar', 'name_en', 'code'])) dir="{{ $name === 'name_ar' ? 'rtl' : 'ltr' }}" @endif
                                        @if($name === 'code' && $table === 'visit_types' && $editingId) readonly @endif
                                        aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}">
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-block-start:20px">
                        <x-hc.button icon="check" type="submit" wire:loading.attr="disabled">{{ __('lookups.save') }}</x-hc.button>
                        <x-hc.button icon="x" variant="secondary" wire:click="cancel">{{ __('lookups.cancel') }}</x-hc.button>
                    </div>
                </form>
                @if($table === 'programs' && $editingId)
                    {{-- T12: a program's logo; shared across centers, managed with lookups.manage in the chosen center. --}}
                    <div style="margin-block-start:20px">
                        <livewire:attachments.logo owner="program" :owner-id="$editingId" :center-id="$centerId" :key="'program-logo-'.$editingId" />
                    </div>
                @endif
            </x-hc.card>
        </div>
    @endif
    <div style="margin-block:20px">
        <x-hc.card :title="__('lookups.tables.'.$table)" flush>
            <div class="hc-table-wrap">
                <table class="hc-table stack">
                    <thead><tr>@foreach(['name_ar', 'name_en', 'sort_order', 'is_active'] as $name)<th scope="col">{{ __('lookups.fields.'.$name) }}</th>@endforeach<th scope="col">{{ __('lookups.actions') }}</th></tr></thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr wire:key="{{ $table }}-{{ $row->id }}">
                                <td data-label="{{ __('lookups.fields.name_ar') }}" dir="rtl">
                                    @if($table === 'programs')
                                        @php($logo = App\Services\Attachments\AttachmentStore::logoUrl('program', $row->id, $row->logo_path ?? null))
                                        <span style="display:inline-flex;align-items:center;gap:8px">@if($logo)<img src="{{ $logo }}" alt="" width="28" height="28" loading="lazy" style="object-fit:contain;border-radius:var(--radius-sm);background:var(--surface)">@endif{{ $row->name_ar }}</span>
                                    @else{{ $row->name_ar }}@endif
                                </td>
                                <td data-label="{{ __('lookups.fields.name_en') }}" dir="ltr">{{ $row->name_en ?: '—' }}</td>
                                <td data-label="{{ __('lookups.fields.sort_order') }}">{{ $row->sort_order }}</td>
                                <td data-label="{{ __('lookups.fields.is_active') }}">{{ __($row->is_active ? 'lookups.active' : 'lookups.inactive') }}</td>
                                <td class="full"><div style="display:flex;flex-wrap:wrap;gap:8px">
                                    <x-hc.button icon="edit" variant="secondary" wire:click="edit({{ $row->id }})" wire:loading.attr="disabled">{{ __('lookups.edit') }}</x-hc.button>
                                    @if($table === 'programs')<x-attachments.button owner="program" :id="$row->id" :center="$centerId" :count="$attachmentCounts[$row->id] ?? 0" :name="app()->getLocale() === 'ar' ? $row->name_ar : ($row->name_en ?: $row->name_ar)" size="" />@endif
                                    <x-hc.button icon="trash" variant="danger" wire:click="delete({{ $row->id }})" wire:confirm="{{ __('lookups.confirm_delete') }}" wire:loading.attr="disabled">{{ __('lookups.delete') }}</x-hc.button>
                                </div></td>
                            </tr>
                        @empty<tr><td colspan="5">{{ __('lookups.empty') }}</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
            <div style="padding:16px">{{ $rows->links() }}</div>
        </x-hc.card>
    </div>
    <livewire:attachments.panel />
</div>
