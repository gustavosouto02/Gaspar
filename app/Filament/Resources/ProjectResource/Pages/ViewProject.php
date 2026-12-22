<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\Concerns\ManagesComments;
use App\Filament\Resources\ProjectResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewProject extends ViewRecord
{
    use ManagesComments;

    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }
}
