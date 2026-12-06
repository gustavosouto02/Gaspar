<?php

namespace App\Filament\Resources\Concerns;

use App\Enums\UserRoleEnum;
use App\Filament\Resources\CustomEntityResource\Pages\EditCustomEntity;
use App\Filament\Resources\CustomEntityResource\Pages\ViewCustomEntity;
use Livewire\Attributes\On;

/**
 * Para as abas da sistematização do processo: acompanham o botão "Editar sistematização" da
 * visualização sem recarregar a página, trocando o próprio pageClass (é por ele que cada aba
 * decide se é editável).
 */
trait SwitchesSystematizationMode
{
    /** O evento pode ser forjado no navegador: só recebe um booleano, e só o ADMIN libera edição */
    #[On(ViewCustomEntity::SYSTEMATIZATION_MODE_EVENT)]
    public function switchSystematizationMode(bool $editing): void
    {
        $this->pageClass = $editing && auth()->user()?->user_role === UserRoleEnum::ADMIN
            ? EditCustomEntity::class
            : ViewCustomEntity::class;

        // O Livewire preserva o estado da tabela: nada começado num modo pode sobrar no outro
        $this->isTableReordering = false;
        $this->deselectAllTableRecords();

        if (count($this->mountedTableActions ?? [])) {
            $this->unmountTableAction();
        }

        if ($this->mountedTableBulkAction) {
            $this->unmountTableBulkAction();
        }

        $this->afterSystematizationModeChange();
    }

    /** Para a aba que guarda estado próprio além do da tabela */
    protected function afterSystematizationModeChange(): void {}
}
