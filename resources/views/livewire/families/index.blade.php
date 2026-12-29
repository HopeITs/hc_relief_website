<div class="family-screen">
    @include('livewire.families.styles')
    @php $here = ['locale' => app()->getLocale()]; $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en'; @endphp
    <header class="hc-page-head is-list">
        <div class="hc-list-title"><h1>{{ __('family-ui.title') }}</h1><x-table.count :rows="$rows" :all="$all"/></div>
        <div class="hc-list-actions">
            @if($canCreate)<x-hc.button icon="plus" :href="route('families.create', $here)">{{ __('family-ui.create') }}</x-hc.button>@endif
            @if($canAid)<x-hc.button variant="secondary" icon="wallet" :href="route('families.aid', $here)">{{ __('desk.aid.title') }}</x-hc.button>@endif
            <x-hc.button variant="secondary" icon="printer" :href="route('families.cards', $here)" target="_blank">{{ __('card.bulk') }}</x-hc.button>
        </div>
    </header>
    @if($appointed !== null)
        <div class="people-notice" role="status"><x-hc.alert :type="$appointed['saved'] > 0 ? 'success' : 'warning'">
            {{ trans_choice('family-ui.appointment_saved', $appointed['saved'], ['count' => $appointed['saved']]) }}
            @if($appointed['left'] !== [])<ul class="hc-appointment-left">@foreach($appointed['left'] as $reason => $codes)<li>{{ $reason }} ({{ count($codes) }}): <span class="ltr">{{ implode(', ', array_slice($codes, 0, 20)) }}@if(count($codes) > 20)…@endif</span></li>@endforeach</ul>@endif
        </x-hc.alert></div>
    @endif
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :counted="true" :can-export="$canExport" :export-error="$exportError" :placeholder="__('family-ui.search')">
            <x-table.shape :shape="$shape"/>
            <div class="hc-table-picker" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.stop="open = false">
                <button type="button" class="hc-btn hc-btn-secondary hc-btn-sm" x-on:click="open = ! open" :aria-expanded="open ? 'true' : 'false'" aria-controls="family-period"><x-hc.icon name="calendar" :size="16"/>
                    <span>{{ __('family-ui.period_'.match(true) { $period['from'] !== '' && $period['to'] !== '' => 'both', $period['from'] !== '' => 'from', $period['to'] !== '' => 'to', default => 'all' }, $period) }}</span></button>
                <form id="family-period" class="hc-dropdown hc-period" x-show="open" x-cloak wire:submit="applyPeriod" x-on:submit="open = false" aria-label="{{ __('family-ui.period') }}">
                    <x-hc.field :label="__('family-ui.from_month')" for="period-from"><input id="period-from" type="month" class="hc-input ltr" wire:model="period.from" min="2000-01" max="2099-12"></x-hc.field>
                    <x-hc.field :label="__('family-ui.to_month')" for="period-to"><input id="period-to" type="month" class="hc-input ltr" wire:model="period.to" min="2000-01" max="2099-12"></x-hc.field>
                    <p class="hc-hint">{{ __('family-ui.period_hint') }}</p>
                    <div class="hc-period-do"><x-hc.button type="submit" size="sm" icon="check">{{ __('tables.apply') }}</x-hc.button><x-hc.button variant="secondary" size="sm" icon="x" wire:click="clearPeriod" x-on:click="open = false">{{ __('family-ui.period_clear') }}</x-hc.button></div>
                </form>
            </div>
        </x-table.tools>
        @if($summary !== null)
            <x-table.summary :table="$table" :summary="$summary"/>
        @else
            <x-table.grid :table="$table" :rows="$rows" :pick="true" :export="$canExport" :cell="$cell">
                <a class="hc-btn hc-btn-secondary hc-btn-sm" target="_blank" x-bind:href="@js(route('families.cards', $here)) + '?families=' + chosen"><x-hc.icon name="printer" :size="18"/>{{ __('family-ui.print_cards') }}</a>
                @if($canAppoint)<x-hc.button variant="secondary" size="sm" icon="calendar" wire:click="openAppointment">{{ __('family-ui.appointment') }}</x-hc.button>@endif
            </x-table.grid>
        @endif
    </x-hc.card>
    @if($appointing)
        <x-hc.drawer id="family-appointment" :title="__('family-ui.appointment_for', ['count' => count($picked)])">
            <form wire:submit="saveAppointment" class="hc-form-stack">
                <x-hc.field :label="__('visits.fields.visit_type_id')" for="appointment-type" :error="$errors->first('appointment.type') ?: $errors->first('type')"><select id="appointment-type" class="hc-select" wire:model="appointment.type">@foreach($visitTypes as $type)<option value="{{ $type['id'] }}">{{ $type[$name] ?: $type['name_ar'] }}</option>@endforeach</select></x-hc.field>
                <x-hc.field :label="__('visits.fields.scheduled_on')" for="appointment-date" :error="$errors->first('appointment.date')"><input id="appointment-date" type="date" class="hc-input ltr" wire:model="appointment.date" min="{{ now()->format('Y-m-d') }}" required></x-hc.field>
                <x-hc.field :label="__('visits.fields.scheduled_time')" for="appointment-time" :error="$errors->first('appointment.time')"><input id="appointment-time" type="time" class="hc-input ltr" wire:model="appointment.time"></x-hc.field>
                <p class="hc-hint">{{ __('family-ui.appointment_hint') }}</p>
                <div class="family-footer"><x-hc.button icon="x" variant="secondary" wire:click="close">{{ __('family-ui.cancel') }}</x-hc.button><x-hc.button icon="check" type="submit" wire:loading.attr="disabled">{{ __('family-ui.appointment_save') }}</x-hc.button></div>
            </form>
        </x-hc.drawer>
    @endif
</div>
