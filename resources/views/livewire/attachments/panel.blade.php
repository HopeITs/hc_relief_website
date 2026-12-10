{{-- Schema v5: the attachments drawer of one record (or the record picker of the central page). Shared theme classes only. --}}
<div>
    @if($open)
        @php($ar = app()->getLocale() === 'ar')
        <x-hc.drawer id="attachments-drawer" :title="$picking ? __('attachments.add') : __('attachments.title').' · '.__('attachments.owners.'.$owner)">
            <div>
            @if($picking)
                <div class="hc-form-grid">
                    <div class="hc-field">
                        <label class="hc-label" for="attachments-pick-owner">{{ __('attachments.owner_kind') }}</label>
                        <select id="attachments-pick-owner" class="hc-select" wire:model.live="pickOwner">
                            @foreach($owners as $kind)<option value="{{ $kind }}">{{ __('attachments.owners.'.$kind) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="hc-field">
                        <label class="hc-label" for="attachments-pick-term">{{ __('attachments.find_record') }}</label>
                        <input id="attachments-pick-term" type="search" class="hc-input" wire:model.live.debounce.300ms="pickTerm" maxlength="100" autocomplete="off">
                    </div>
                </div>
                <p class="hc-label" style="margin-block:16px 8px">{{ __('attachments.pick_record') }}</p>
                <ul style="list-style:none;margin:0;padding:0;display:grid;gap:8px">
                    @forelse($records as $record)
                        <li wire:key="pick-{{ $pickOwner }}-{{ $record->id }}">
                            <button type="button" class="hc-btn hc-btn-secondary" style="width:100%;justify-content:space-between" wire:click="choose({{ $record->id }})" wire:loading.attr="disabled">
                                <span dir="auto">{{ trim((string) $record->label) !== '' ? $record->label : '#'.$record->id }}</span>
                                <span class="muted" dir="ltr">#{{ $record->id }}</span>
                            </button>
                        </li>
                    @empty
                        <li class="hc-hint">{{ __('attachments.no_records') }}</li>
                    @endforelse
                </ul>
            @else
                <p style="margin:0 0 4px"><strong dir="auto">{{ $name }}</strong></p>
                <p class="hc-hint" style="margin:0 0 16px">{{ __('attachments.private_hint') }}</p>
                @if(session('attachments_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('attachments_status') }}</x-hc.alert></div>@endif

                @if($canManage)
                    <form wire:submit="save" style="display:grid;gap:12px;margin-block-end:20px">
                        <div class="hc-field">
                            <label class="hc-label" for="attachments-files">{{ __('attachments.choose') }} <span class="req">*</span></label>
                            <input id="attachments-files" type="file" class="hc-input" wire:model="uploads" multiple
                                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                                aria-describedby="attachments-rules" aria-invalid="{{ $errors->has('uploads*') ? 'true' : 'false' }}">
                            <p class="hc-hint" id="attachments-rules">{{ __('attachments.rules', ['types' => $types, 'size' => $maxMb]) }}</p>
                        </div>
                        <div class="hc-form-grid">
                            <div class="hc-field">
                                <label class="hc-label" for="attachments-category">{{ __('attachments.category') }}</label>
                                <select id="attachments-category" class="hc-select" wire:model="form.category_id" aria-invalid="{{ $errors->has('form.category_id') ? 'true' : 'false' }}">
                                    <option value="">{{ __('attachments.no_category') }}</option>
                                    @foreach($categories as $category)<option value="{{ $category->id }}">{{ $ar ? $category->name_ar : ($category->name_en ?: $category->name_ar) }}</option>@endforeach
                                </select>
                            </div>
                            <div class="hc-field">
                                <label class="hc-label" for="attachments-date">{{ __('attachments.document_date') }}</label>
                                <input id="attachments-date" type="date" class="hc-input" wire:model="form.document_date" max="{{ now()->toDateString() }}" aria-invalid="{{ $errors->has('form.document_date') ? 'true' : 'false' }}">
                            </div>
                        </div>
                        <div class="hc-field">
                            <label class="hc-label" for="attachments-title">{{ __('attachments.title_field') }}</label>
                            <input id="attachments-title" class="hc-input" wire:model="form.title" maxlength="150" dir="auto">
                        </div>
                        <div class="hc-field">
                            <label class="hc-label" for="attachments-note">{{ __('attachments.note') }}</label>
                            <textarea id="attachments-note" class="hc-input" rows="2" wire:model="form.note" maxlength="5000" dir="auto"></textarea>
                        </div>
                        @if($errors->any() && $editingId === null)
                            <ul role="alert" class="hc-error" style="margin:0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        @endif
                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                            <x-hc.button type="submit" icon="upload" wire:loading.attr="disabled" wire:target="uploads,save">{{ __('attachments.upload') }}</x-hc.button>
                            <span wire:loading wire:target="uploads" class="hc-hint" role="status">{{ __('attachments.uploading') }}</span>
                        </div>
                    </form>
                @endif

                <ul style="list-style:none;margin:0;padding:0;display:grid;gap:12px">
                    @forelse($files as $file)
                        @php($url = route('attachments.show', ['locale' => app()->getLocale(), 'attachment' => $file->id]))
                        <li class="hc-card" style="padding:12px 14px" wire:key="attachment-{{ $file->id }}">
                            @if($editingId === $file->id)
                                <form wire:submit="update" style="display:grid;gap:10px">
                                    <p style="margin:0" dir="auto"><strong>{{ $file->original_name }}</strong></p>
                                    <div class="hc-form-grid">
                                        <div class="hc-field">
                                            <label class="hc-label" for="edit-category">{{ __('attachments.category') }}</label>
                                            <select id="edit-category" class="hc-select" wire:model="edit.category_id">
                                                <option value="">{{ __('attachments.no_category') }}</option>
                                                @foreach($categories as $category)<option value="{{ $category->id }}">{{ $ar ? $category->name_ar : ($category->name_en ?: $category->name_ar) }}</option>@endforeach
                                            </select>
                                        </div>
                                        <div class="hc-field">
                                            <label class="hc-label" for="edit-date">{{ __('attachments.document_date') }}</label>
                                            <input id="edit-date" type="date" class="hc-input" wire:model="edit.document_date" max="{{ now()->toDateString() }}">
                                        </div>
                                    </div>
                                    <div class="hc-field"><label class="hc-label" for="edit-title">{{ __('attachments.title_field') }}</label><input id="edit-title" class="hc-input" wire:model="edit.title" maxlength="150" dir="auto"></div>
                                    <div class="hc-field"><label class="hc-label" for="edit-note">{{ __('attachments.note') }}</label><textarea id="edit-note" class="hc-input" rows="2" wire:model="edit.note" maxlength="5000" dir="auto"></textarea></div>
                                    @if($errors->any())<ul role="alert" class="hc-error" style="margin:0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
                                    <div style="display:flex;flex-wrap:wrap;gap:8px">
                                        <x-hc.button icon="check" type="submit" size="sm" wire:loading.attr="disabled">{{ __('attachments.save') }}</x-hc.button>
                                        <x-hc.button icon="x" variant="secondary" size="sm" wire:click="cancelEdit">{{ __('attachments.cancel') }}</x-hc.button>
                                    </div>
                                </form>
                            @else
                                <div style="display:flex;flex-wrap:wrap;gap:6px 10px;align-items:baseline">
                                    <a href="{{ $url }}" target="_blank" rel="noopener" dir="auto" style="font-weight:600;word-break:break-word">{{ $file->title ?: $file->original_name }}</a>
                                    @if($file->category_ar)<x-hc.badge>{{ $ar ? $file->category_ar : ($file->category_en ?: $file->category_ar) }}</x-hc.badge>@endif
                                    @if($owner === 'distribution')<x-hc.badge tone="warn">{{ $file->distribution_partner_id ? ($partners[$file->distribution_partner_id] ?? '—') : __('attachments.whole_distribution') }}</x-hc.badge>@endif
                                    @if($file->legacy_id)<x-hc.badge>{{ __('attachments.legacy') }}</x-hc.badge>@endif
                                </div>
                                @if($file->title)<p class="hc-hint" style="margin:4px 0 0" dir="auto">{{ $file->original_name }}</p>@endif
                                @if($file->note)<p style="margin:6px 0 0;white-space:pre-line" dir="auto">{{ $file->note }}</p>@endif
                                <p class="hc-hint" style="margin:6px 0 0">
                                    @if($file->document_date){{ __('attachments.document_date') }}: <span dir="ltr">{{ $file->document_date }}</span> · @endif
                                    <span dir="ltr">{{ App\Services\Attachments\AttachmentStore::size((int) $file->size_bytes) }}</span> ·
                                    {{ __('attachments.added') }} <span dir="ltr">{{ $file->created_at ? substr($file->created_at, 0, 16) : '—' }}</span> · {{ $file->uploaded_by ?? '—' }}
                                </p>
                                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-block-start:10px">
                                    <x-hc.button variant="secondary" size="sm" icon="eye" :href="$url" target="_blank" rel="noopener">{{ __('attachments.open') }}</x-hc.button>
                                    <x-hc.button variant="secondary" size="sm" icon="download" :href="$url.'?download=1'">{{ __('attachments.download') }}</x-hc.button>
                                    @if($canManage)
                                        <x-hc.button variant="secondary" size="sm" icon="pencil" wire:click="startEdit({{ $file->id }})">{{ __('attachments.edit') }}</x-hc.button>
                                        <x-hc.button icon="trash" variant="danger" size="sm" wire:click="delete({{ $file->id }})" wire:confirm="{{ __('attachments.confirm_delete', ['name' => $file->original_name]) }}" wire:loading.attr="disabled">{{ __('attachments.delete') }}</x-hc.button>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @empty
                        <li><x-hc.empty :title="__('attachments.empty')" icon="file">{{ __($canManage ? 'attachments.empty_hint' : 'attachments.empty_readonly') }}</x-hc.empty></li>
                    @endforelse
                </ul>
            @endif
            </div>
        </x-hc.drawer>
    @endif
</div>
