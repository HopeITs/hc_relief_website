<div class="people-screen">
    @include('livewire.people.styles')
    <header class="hc-page-head is-list">
        <div class="hc-list-title"><h1>{{ __('people.title') }}</h1><x-table.count :rows="$rows" :all="$all"/></div>
        @if($canAdd)<div class="people-actions"><x-hc.button :href="route('people.create', ['locale' => app()->getLocale()])" icon="plus">{{ __('people.new') }}</x-hc.button></div>@endif
    </header>
    @if(session('people_saved'))<div class="people-notice"><x-hc.alert type="success">{{ session('people_saved') }}</x-hc.alert></div>@endif
    <x-hc.card flush>
        <x-table.tools :table="$table" :rows="$rows" :counted="true" :can-export="$canExport" :export-error="$exportError" :placeholder="__('people.search_placeholder')"><x-table.shape :shape="$shape"/></x-table.tools>
        @if($summary !== null)<x-table.summary :table="$table" :summary="$summary"/>@else<x-table.grid :table="$table" :rows="$rows" :pick="$canExport" :cell="$cell"/>@endif
    </x-hc.card>
</div>
