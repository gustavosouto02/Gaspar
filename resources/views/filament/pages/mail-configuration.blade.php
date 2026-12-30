<x-filament-panels::page>
    @include('filament.partials.system-tabs')
    <form wire:submit="save">
        {{ $this->form }}
    </form>
</x-filament-panels::page>
