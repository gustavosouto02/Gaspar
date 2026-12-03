<?php

namespace App\Filament\Resources\Concerns;

use App\Enums\UserRoleEnum;
use App\Models\CustomEntity;
use App\Services\ProcessVersioningService;

/**
 * Para os relation managers da estrutura do processo (campos, situações,
 * transições, papéis): somente leitura quando a versão tem demandas ou não é a vigente,
 * e sempre para quem não é ADMIN.
 * Com isReadOnly() verdadeiro o Filament esconde (e recusa no servidor) vincular,
 * desvincular, criar, editar e excluir.
 */
trait LocksProcessStructure
{
    /**
     * Memo por requisição: isReadOnly() é chamado a cada ação/linha da tabela, e cada
     * chamada faria um exists em demands. Propriedade protected não é hidratada pelo
     * Livewire, então o cache nasce vazio em toda requisição (nunca fica velho entre elas). Nenhuma
     * ação dos relation managers altera demandas nem a vigência do dono, então não há o que invalidar
     * dentro da requisição.
     */
    protected ?bool $structureLocked = null;

    protected bool $structureNoticeResolved = false;

    protected ?string $structureNotice = null;

    public function isReadOnly(): bool
    {
        return auth()->user()?->user_role !== UserRoleEnum::ADMIN
            || parent::isReadOnly()
            || ($this->structureLocked ??= $this->ownerIsLockedProcess());
    }

    /**
     * Versionamento e demandas só existem em processos: o mesmo relation manager
     * também é usado em Cadastros, cujo dono não é um CustomEntity (nunca travado).
     */
    private function ownerIsLockedProcess(): bool
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof CustomEntity
            && app(ProcessVersioningService::class)->isStructureLocked($owner);
    }

    /** Aviso para a descrição da tabela (null quando a estrutura está liberada) */
    protected function structureLockedNotice(): ?string
    {
        // O aviso manda usar "Criar nova versão", ação que só o ADMIN tem
        if (auth()->user()?->user_role !== UserRoleEnum::ADMIN || ! $this->getOwnerRecord() instanceof CustomEntity) {
            return null;
        }

        if (! $this->structureNoticeResolved) {
            $this->structureNotice = app(ProcessVersioningService::class)->lockedMessage($this->getOwnerRecord());
            $this->structureNoticeResolved = true;
        }

        return $this->structureNotice;
    }
}
