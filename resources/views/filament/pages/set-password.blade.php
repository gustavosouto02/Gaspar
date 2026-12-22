<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-400">
        Este é o seu primeiro acesso. Defina uma senha pessoal para continuar.
    </p>

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit">Salvar senha</x-filament::button>
    </form>
</x-filament-panels::page>
