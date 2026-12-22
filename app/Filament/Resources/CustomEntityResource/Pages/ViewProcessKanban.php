<?php

namespace App\Filament\Resources\CustomEntityResource\Pages;

use App\Filament\Resources\CustomEntityResource;
use App\Models\CustomEntity;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Quadro de demandas do processo em tela cheia (aberto numa nova aba pela página do processo).
 * Usa o layout "base" do Filament: sem menu lateral nem topbar, só o quadro.
 */
class ViewProcessKanban extends ViewRecord
{
    protected static string $resource = CustomEntityResource::class;

    protected static string $view = 'filament.resources.custom-entity-resource.pages.process-kanban';

    protected static string $layout = 'filament-panels::components.layout.base';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        abort_unless(auth()->user()?->can('view', $this->getRecord()), 403);
    }

    /** Aberto a qualquer usuário logado; qual versão pode ser vista é a policy "view" */
    public static function authorizeResourceAccess(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public static function urlFor(CustomEntity $record): string
    {
        return CustomEntityResource::getUrl('kanban', ['record' => $record]);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Quadro de demandas: '.$this->getRecord()->name;
    }
}
