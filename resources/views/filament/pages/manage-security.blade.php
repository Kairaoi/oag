<x-filament-panels::page>
    <div style="max-width:44rem;display:grid;gap:1.5rem">
        {{ $this->form }}
        <div>{{ $this->saveAction }}</div>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
