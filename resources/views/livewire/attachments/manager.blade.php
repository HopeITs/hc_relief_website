{{-- T05: the files of one distribution or partner. Uses only the shared theme classes. --}}
<div>
    <x-hc.card :title="__('attachments.title')" :subtitle="__('attachments.private_hint')" flush>
        @if(session('attachments_status'))<p role="status" class="hc-chip" style="margin:16px">{{ session('attachments_status') }}</p>@endif
        @if($canManage)
            <form wire:submit="save" class="hc-card-body" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end">
                <div class="hc-field" style="flex:1 1 260px">
                    <label class="hc-label" for="attachments-{{ $this->getId() }}">{{ __('attachments.choose') }}</label>
                    <input id="attachments-{{ $this->getId() }}" type="file" class="hc-input" wire:model="uploads" multiple
                        accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                        aria-describedby="attachments-hint-{{ $this->getId() }}" aria-invalid="{{ $errors->has('uploads*') ? 'true' : 'false' }}">
                    <p class="hc-hint" id="attachments-hint-{{ $this->getId() }}">{{ __('attachments.rules', ['types' => $types, 'size' => $maxMb]) }}</p>
                </div>
                <x-hc.button type="submit" icon="upload" wire:loading.attr="disabled" wire:target="uploads,save">{{ __('attachments.upload') }}</x-hc.button>
                <p wire:loading wire:target="uploads" class="hc-hint" role="status">{{ __('attachments.uploading') }}</p>
                @if($errors->any())
                    <ul role="alert" class="hc-error" style="flex-basis:100%;margin:0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                @endif
            </form>
        @endif
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <thead><tr>
                    <th scope="col">{{ __('attachments.name') }}</th><th scope="col">{{ __('attachments.partner') }}</th>
                    <th scope="col">{{ __('attachments.size') }}</th><th scope="col">{{ __('attachments.added') }}</th><th scope="col">{{ __('attachments.actions') }}</th>
                </tr></thead>
                <tbody>
                    @forelse($files as $file)
                        @php($open = route('attachments.show', ['locale' => app()->getLocale(), 'attachment' => $file->id]))
                        <tr wire:key="attachment-{{ $file->id }}">
                            <td data-label="{{ __('attachments.name') }}"><a href="{{ $open }}" target="_blank" rel="noopener" dir="auto">{{ $file->original_name }}</a>
                                @if($file->legacy_id)<span class="hc-chip">{{ __('attachments.legacy') }}</span>@endif</td>
                            <td data-label="{{ __('attachments.partner') }}">{{ $file->distribution_partner_id ? ($partners[$file->distribution_partner_id] ?? '—') : __('attachments.whole_distribution') }}</td>
                            <td data-label="{{ __('attachments.size') }}" dir="ltr">{{ App\Services\Attachments\AttachmentStore::size((int) $file->size_bytes) }}</td>
                            <td data-label="{{ __('attachments.added') }}"><span dir="ltr">{{ $file->created_at ? substr($file->created_at, 0, 16) : '—' }}</span> · {{ $file->uploaded_by ?? '—' }}</td>
                            <td class="full"><div style="display:flex;flex-wrap:wrap;gap:8px">
                                <x-hc.button variant="secondary" size="sm" icon="eye" :href="$open" target="_blank" rel="noopener">{{ __('attachments.open') }}</x-hc.button>
                                <x-hc.button variant="secondary" size="sm" icon="download" :href="$open.'?download=1'">{{ __('attachments.download') }}</x-hc.button>
                                @if($canManage)
                                    <x-hc.button variant="danger" size="sm" wire:click="delete({{ $file->id }})" wire:confirm="{{ __('attachments.confirm_delete', ['name' => $file->original_name]) }}" wire:loading.attr="disabled">{{ __('attachments.delete') }}</x-hc.button>
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-hc.empty :title="__('attachments.empty')" icon="file">{{ __($canManage ? 'attachments.empty_hint' : 'attachments.empty_readonly') }}</x-hc.empty></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-hc.card>
</div>
