<x-hc.badge :tone="['done' => 'ok', 'scheduled' => 'info', 'cancelled' => 'warn', 'cancelled_final' => 'danger'][$state] ?? null">{{ __('visits.states.'.$state) }}</x-hc.badge>
