<?php

namespace App\Filament\Resources\CustomEntityResource\Pages;

use App\Enums\UserRoleEnum;
use App\Filament\Resources\CustomEntityResource;
use App\Filament\Resources\CustomEntityResource\Pages\Concerns\HasVersioningHeaderActions;
use App\Filament\Resources\MacroprocessResource;
use App\Models\CustomEntity;
use App\Services\ProcessVersioningService;
use Filament\Actions;
use Filament\Forms\Form;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\RelationManagers\RelationManagerConfiguration;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class ViewCustomEntity extends ViewRecord
{
    use HasVersioningHeaderActions;

    protected static string $resource = CustomEntityResource::class;

    protected static string $view = 'filament.resources.custom-entity-resource.pages.view-custom-entity';

    /** Evento que avisa a aba já montada da troca de modo (payload: só o booleano) */
    public const SYSTEMATIZATION_MODE_EVENT = 'systematization-mode-changed';

    /** Valor de ?sistematizacao= que abre a página com as abas liberadas para edição */
    private const EDIT_SYSTEMATIZATION = 'editar';

    #[Locked]
    public bool $editingSystematization = false;

    /** Espelho do modo na URL: sem ele o F5 voltaria a uma edição já encerrada */
    #[Locked]
    #[Url(as: 'sistematizacao')]
    public ?string $systematizationQuery = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->setSystematizationEditing($this->systematizationQuery === self::EDIT_SYSTEMATIZATION);
    }

    /**
     * O formulário aqui é só consulta, também para o ADMIN: o disabled() do resource
     * substitui o da ViewRecord, por isso é reaplicado. Para alterar, "Editar".
     */
    public function form(Form $form): Form
    {
        return $form->disabled();
    }

    public static function editSystematizationUrl(CustomEntity $record): string
    {
        return CustomEntityResource::getUrl('view', ['record' => $record, 'sistematizacao' => self::EDIT_SYSTEMATIZATION]);
    }

    /** Só o ADMIN, e apenas em versão vigente ou rascunho sem demandas */
    public function canEditSystematization(): bool
    {
        return auth()->user()?->user_role === UserRoleEnum::ADMIN
            && ! app(ProcessVersioningService::class)->isStructureLocked($this->record);
    }

    /** Liga e desliga a edição sem recarregar a página */
    public function toggleSystematization(): void
    {
        $this->setSystematizationEditing(! $this->editingSystematization);

        $this->dispatch(self::SYSTEMATIZATION_MODE_EVENT, editing: $this->editingSystematization);
    }

    private function setSystematizationEditing(bool $editing): void
    {
        $this->editingSystematization = $editing && $this->canEditSystematization();
        $this->systematizationQuery = $this->editingSystematization ? self::EDIT_SYSTEMATIZATION : null;
    }

    /**
     * Contexto entregue às abas: é por ele que cada uma decide se é editável. No modo de
     * edição elas recebem o da página de edição. Vale para as abas montadas daqui em diante;
     * a que já está montada é avisada pelo evento.
     */
    public function systematizationPageClass(): string
    {
        return $this->editingSystematization ? EditCustomEntity::class : static::class;
    }

    /**
     * Para quem pode editar, as abas vêm sem lazy: o placeholder já escuta o evento da troca de
     * modo, e o Livewire tentaria renderizar a aba antes de montá-la (erro 500 se o botão for
     * clicado antes do carregamento). Quem não vê o botão mantém o carregamento lazy padrão.
     *
     * @return array<RelationManagerConfiguration>
     */
    public function systematizationRelationManagers(): array
    {
        if (! $this->canEditSystematization()) {
            return $this->getRelationManagers();
        }

        return array_map(fn (string $manager) => $manager::make(['lazy' => false]), $this->getRelationManagers());
    }

    /**
     * Única página do resource aberta a quem não é ADMIN: o canAccess() do resource continua
     * restrito (menu, busca global e demais páginas). Qual versão pode ser vista é a policy "view".
     */
    public static function authorizeResourceAccess(): void
    {
        abort_unless(auth()->check(), 403);
    }

    /**
     * Quem não é ADMIN não acessa a listagem de processos: a trilha volta ao macroprocesso
     */
    public function getBreadcrumbs(): array
    {
        if (auth()->user()?->user_role === UserRoleEnum::ADMIN) {
            return parent::getBreadcrumbs();
        }

        $macroprocess = $this->record->macroprocess;

        return [
            ...($macroprocess ? [MacroprocessResource::getUrl('view', ['record' => $macroprocess]) => $macroprocess->full_display_name] : []),
            $this->getBreadcrumb(),
        ];
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->display_code ? "{$this->record->display_code} — {$this->record->name}" : $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->publishVersionAction(),
            $this->goToDraftAction(),
            $this->editStructureAction(),
            $this->inactiveVersionsAction(),
            // Só os dados do processo; a sistematização é editada pelo botão da própria página
            Actions\EditAction::make()->label('Editar dados do processo'),
        ];
    }
}
