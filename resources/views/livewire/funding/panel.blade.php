{{-- T11: a family's funding. Dates inferred by the transfer are labelled as such; new ones are what staff entered. --}}
@php($ar = app()->getLocale() === 'ar')
@php($pick = fn ($row, $a, $e) => $ar ? $row->{$a} : ($row->{$e} ?: $row->{$a}))
@php($date = fn ($value) => $value ? Illuminate\Support\Carbon::parse($value)->format('Y-m-d') : null)
<div>
    <x-hc.card :title="__('funding.title')" :subtitle="__('funding.intro')">
        @if(session('funding_status'))<div style="margin-block-end:16px"><x-hc.alert type="success">{{ session('funding_status') }}</x-hc.alert></div>@endif
        @error('concurrent')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror
        @error('enrollment')<div style="margin-block-end:16px"><x-hc.alert type="danger">{{ $message }}</x-hc.alert></div>@enderror

        {{-- Current funding --}}
        <section aria-labelledby="funding-current-{{ $familyId }}" style="padding:16px;border:1px solid var(--line);border-radius:var(--radius);margin-block-end:20px">
            <h3 id="funding-current-{{ $familyId }}" class="hc-label" style="margin-block-end:8px">{{ __('funding.current') }}</h3>
            @if($active)
                <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between">
                    <div>
                        <x-hc.badge tone="ok">{{ __('funding.active') }}</x-hc.badge>
                        <strong style="margin-inline-start:6px">{{ $pick($active, 'program_ar', 'program_en') }}</strong> <span class="muted ltr">{{ $active->program_code }}</span>
                        <div>{{ __('funding.through') }} <strong>{{ $pick($active, 'partner_ar', 'partner_en') }}</strong></div>
                        <dl style="display:flex;flex-wrap:wrap;gap:4px 20px;margin:8px 0 0">
                            <div><dt class="hc-hint" style="display:inline">{{ __('funding.activated_on') }}:</dt> <dd style="display:inline;margin:0"><bdi dir="ltr" style="white-space:nowrap">{{ $date($active->activated_on) ?? '—' }}</bdi></dd>
                                @if($active->activated_source === 'derived')<x-hc.badge tone="info" :title="__('funding.derived_hint')">{{ __('funding.derived') }}</x-hc.badge>@endif</div>
                            <div><dt class="hc-hint" style="display:inline">{{ __('funding.first_received_on') }}:</dt> <dd style="display:inline;margin:0"><bdi dir="ltr" style="white-space:nowrap">{{ $date($active->first_received_on) ?? __('funding.not_yet') }}</bdi></dd>
                                @if($active->first_received_source === 'derived')<x-hc.badge tone="info" :title="__('funding.derived_hint')">{{ __('funding.derived') }}</x-hc.badge>@endif</div>
                        </dl>
                    </div>
                    @if($can_manage && !$ending)<x-hc.button icon="pause" variant="secondary" wire:click="startEnding">{{ __('funding.deactivate') }}</x-hc.button>@endif
                </div>
                @if($can_manage && $ending)
                    <form wire:submit="deactivate({{ $active->id }})" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-block-start:12px">
                        <x-hc.field :label="__('funding.deactivated_on')" for="funding-end-{{ $familyId }}" :error="$errors->first('deactivated_on')" required style="flex:0 1 220px">
                            <input id="funding-end-{{ $familyId }}" type="date" class="hc-input" dir="ltr" wire:model="deactivatedOn" max="{{ today()->toDateString() }}" required>
                        </x-hc.field>
                        <x-hc.button icon="pause" type="submit" variant="danger" wire:loading.attr="disabled">{{ __('funding.confirm_deactivate') }}</x-hc.button>
                        <x-hc.button icon="x" variant="secondary" wire:click="cancelEnding">{{ __('funding.cancel') }}</x-hc.button>
                    </form>
                @endif
            @else
                <p class="muted">{{ __('funding.none') }}</p>
            @endif
        </section>

        {{-- Activate --}}
        @if($can_manage)
        <section aria-labelledby="funding-activate-{{ $familyId }}" style="margin-block-end:20px">
            <h3 id="funding-activate-{{ $familyId }}" class="hc-label" style="margin-block-end:8px">{{ $active ? __('funding.move') : __('funding.activate') }}</h3>
            @if($options->isEmpty())
                <p class="hc-hint">{{ __('funding.no_options') }}</p>
            @else
            <form wire:submit="activate" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
                <x-hc.field :label="__('funding.program')" for="funding-program-{{ $familyId }}" required style="flex:1 1 200px">
                    <select id="funding-program-{{ $familyId }}" class="hc-select" wire:model.live="program" required>
                        <option value="">{{ __('funding.choose_program') }}</option>
                        @foreach($options->unique('program_code') as $option)<option value="{{ $option->program_code }}">{{ $option->program_code }} — {{ $pick($option, 'program_ar', 'program_en') }}</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('funding.partner')" for="funding-link-{{ $familyId }}" :error="$errors->first('partner_program_id')" required style="flex:1 1 260px">
                    <select id="funding-link-{{ $familyId }}" wire:key="funding-link-{{ $familyId }}-{{ $program }}" class="hc-select" wire:model.live="link" required @disabled($program === '')>
                        <option value="">{{ __($program === '' ? 'funding.program_first' : 'funding.choose') }}</option>
                        @foreach($options->where('program_code', $program) as $option)<option value="{{ $option->id }}" @disabled($active && (int) $active->partner_program_id === (int) $option->id)>{{ $pick($option, 'partner_ar', 'partner_en') }}</option>@endforeach
                    </select>
                </x-hc.field>
                <x-hc.field :label="__('funding.activated_on')" for="funding-date-{{ $familyId }}" :error="$errors->first('activated_on') ?: $errors->first('deactivated_on')" required style="flex:0 1 200px">
                    <input id="funding-date-{{ $familyId }}" type="date" class="hc-input" dir="ltr" wire:model="activatedOn" max="{{ today()->toDateString() }}" required>
                </x-hc.field>
                <x-hc.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('funding.activate_button') }}</x-hc.button>
            </form>
            @error('conflict')
                <div style="margin-block-start:12px"><x-hc.alert type="warning">{{ $message }}</x-hc.alert></div>
                @if($confirmSwitch)
                    <x-hc.button icon="sync" variant="danger" style="margin-block-start:8px" wire:click="activate(true)" wire:loading.attr="disabled">{{ __('funding.switch') }}</x-hc.button>
                    <p class="hc-hint">{{ __('funding.switch_hint') }}</p>
                @endif
            @enderror
            @endif
        </section>
        @endif

        {{-- History --}}
        <h3 class="hc-label" style="margin-block-end:8px">{{ __('funding.history') }}</h3>
        <div class="hc-table-wrap">
            <table class="hc-table stack">
                <caption class="sr-only">{{ __('funding.history') }}</caption>
                <thead><tr><th scope="col">{{ __('funding.program') }}</th><th scope="col">{{ __('funding.partner') }}</th><th scope="col">{{ __('funding.activated_on') }}</th><th scope="col">{{ __('funding.first_received_on') }}</th><th scope="col">{{ __('funding.deactivated_on') }}</th><th scope="col">{{ __('funding.status') }}</th></tr></thead>
                <tbody>
                @forelse($history as $row)
                    <tr wire:key="enrollment-{{ $row->id }}">
                        <td data-label="{{ __('funding.program') }}">{{ $pick($row, 'program_ar', 'program_en') }} <span class="muted ltr">{{ $row->program_code }}</span></td>
                        <td data-label="{{ __('funding.partner') }}">{{ $pick($row, 'partner_ar', 'partner_en') }}</td>
                        <td data-label="{{ __('funding.activated_on') }}"><bdi dir="ltr" style="white-space:nowrap">{{ $date($row->activated_on) ?? '—' }}</bdi> @if($row->activated_source === 'derived')<span class="hc-hint">({{ __('funding.derived') }})</span>@endif</td>
                        <td data-label="{{ __('funding.first_received_on') }}"><bdi dir="ltr" style="white-space:nowrap">{{ $date($row->first_received_on) ?? '—' }}</bdi> @if($row->first_received_source === 'derived')<span class="hc-hint">({{ __('funding.derived') }})</span>@endif</td>
                        <td data-label="{{ __('funding.deactivated_on') }}"><bdi dir="ltr" style="white-space:nowrap">{{ $date($row->deactivated_on) ?? ($row->is_active ? '' : __('funding.unknown')) }}</bdi></td>
                        <td data-label="{{ __('funding.status') }}"><x-hc.badge :tone="$row->is_active ? 'ok' : null">{{ __($row->is_active ? 'funding.active' : 'funding.ended') }}</x-hc.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-hc.empty :title="__('funding.no_history')" icon="wallet">{{ __('funding.no_history_hint') }}</x-hc.empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="hc-hint" style="margin-block-start:8px">{{ __('funding.derived_hint') }}</p>
    </x-hc.card>
</div>
