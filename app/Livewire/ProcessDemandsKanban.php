<?php

namespace App\Livewire;

use App\Enums\UserRoleEnum;
use App\Models\CustomEntity;
use App\Services\ProcessKanbanBoard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Seção "Quadro de demandas" da página do processo (somente leitura, só ADMIN).
 */
class ProcessDemandsKanban extends Component
{
    #[Locked]
    public string $entityId;

    /** Tela cheia (nova aba): sem seção recolhível, colunas maiores e sem o botão de abrir */
    #[Locked]
    public bool $fullscreen = false;

    public function mount(string $entityId, bool $fullscreen = false): void
    {
        abort_unless(auth()->user()?->user_role === UserRoleEnum::ADMIN, 403);

        $this->entityId = $entityId;
        $this->fullscreen = $fullscreen;
    }

    public function render(ProcessKanbanBoard $board): View
    {
        abort_unless(auth()->user()?->user_role === UserRoleEnum::ADMIN, 403);

        $entity = CustomEntity::findOrFail($this->entityId);

        return view('livewire.process-demands-kanban', [
            'entity' => $entity,
            'columns' => $board->columns($entity),
            'limit' => ProcessKanbanBoard::CARDS_PER_COLUMN,
        ]);
    }
}
