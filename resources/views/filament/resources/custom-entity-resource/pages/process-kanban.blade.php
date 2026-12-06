<div class="flex min-h-screen flex-col gap-4 p-4">
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $this->getTitle() }}</h1>

        <x-filament::button tag="a" :href="\App\Filament\Resources\CustomEntityResource::getUrl('view', ['record' => $record])" color="gray" icon="heroicon-o-arrow-left">
            Voltar ao processo
        </x-filament::button>
    </div>

    @livewire(\App\Livewire\ProcessDemandsKanban::class, ['entityId' => $record->getKey(), 'fullscreen' => true], key('process-demands-kanban-full-'.$record->getKey()))
</div>
