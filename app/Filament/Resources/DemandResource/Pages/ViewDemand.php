<?php

namespace App\Filament\Resources\DemandResource\Pages;

use App\Filament\Resources\Concerns\ManagesComments;
use App\Filament\Resources\DemandResource;
use App\Filament\Resources\DemandResource\Pages\Concerns\HasDemandHeaderActions;
use Filament\Resources\Pages\ViewRecord;

class ViewDemand extends ViewRecord
{
    use HasDemandHeaderActions;
    use ManagesComments;

    protected static string $resource = DemandResource::class;

    protected static string $view = 'filament.resources.demand-resource.pages.view-demand';

    /**
     * Ao carregar o form para visualização, injeta os valores salvos em
     * demand_field_values de volta no namespace field_data.{key}. Só campos atuais do
     * processo e visíveis ao usuário: os fora do processo viram texto (histórico).
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (DemandResource::fieldDataForFill($this->getRecord(), auth()->user()) as $key => $value) {
            $data['field_data'][$key] = $value;
        }

        return $data;
    }

    public function getFormActions(): array
    {
        return [...$this->getWorkflowActions(), ...$this->getReturnActions()];
    }

    protected function getFooterWidgets(): array
    {
        return [
            \App\Filament\Resources\DemandResource\Widgets\DemandEvaluationWidget::class,
        ];
    }
}
