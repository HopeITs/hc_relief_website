{{-- T05: one partner or program logo. The image comes from the private disk through attachments.logo. --}}
<div class="hc-field">
    <span class="hc-label" id="logo-label-{{ $this->getId() }}">{{ __('attachments.logo') }}</span>
    <div class="partner-logo">
        @if($url)
            <img src="{{ $url }}" alt="{{ __('attachments.logo') }}">
        @else
            <span class="hc-hint">{{ __('attachments.no_logo') }}</span>
        @endif
        @if($canManage)
            <label class="hc-btn hc-btn-secondary">
                <x-hc.icon name="upload" :size="18"/>{{ __($url ? 'attachments.replace_logo' : 'attachments.add_logo') }}
                <input type="file" wire:model="upload" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" class="sr-only" aria-labelledby="logo-label-{{ $this->getId() }}">
            </label>
            @if($url)<x-hc.button icon="trash" variant="danger" wire:click="remove" wire:confirm="{{ __('attachments.confirm_remove_logo') }}">{{ __('attachments.remove_logo') }}</x-hc.button>@endif
        @endif
    </div>
    <p class="hc-hint">{{ __('attachments.logo_rules', ['size' => $maxMb]) }}</p>
    <p wire:loading wire:target="upload" class="hc-hint" role="status">{{ __('attachments.uploading') }}</p>
    @if(session('logo_status'))<p role="status" class="hc-chip">{{ session('logo_status') }}</p>@endif
    @error('file')<p role="alert" class="hc-error">{{ $message }}</p>@enderror
    @error('upload')<p role="alert" class="hc-error">{{ $message }}</p>@enderror
</div>
