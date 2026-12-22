<?php

namespace Tests\Feature;

use App\Enums\DemandStatusEnum;
use App\Enums\InactiveProcessStatusEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\CustomEntityResource\Pages\ListCustomEntities;
use App\Filament\Resources\CustomEntityResource\Pages\ListInactiveCustomEntityVersions;
use App\Filament\Resources\CustomEntityResource\Pages\ViewCustomEntity;
use App\Filament\Resources\MacroprocessResource\Pages\ViewMacroprocess;
use App\Models\Client;
use App\Models\CustomEntity;
use App\Models\Demand;
use App\Models\Macroprocess;
use App\Models\ProcessStatus;
use App\Models\User;
use App\Services\ProcessVersioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InactiveProcessStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gestor;

    private Macroprocess $macro;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'user_role' => UserRoleEnum::ADMIN,
            'is_active' => true,
        ]);

        $this->gestor = User::factory()->create([
            'user_role' => UserRoleEnum::GESTOR,
            'is_active' => true,
        ]);

        $this->macro = Macroprocess::create([
            'name' => 'Macroprocesso Operações',
            'acronym' => 'OPE',
            'description' => 'Macro de teste',
            'is_active' => true,
            'value_chain_function' => 'Suportar Processos',
            'created_by' => $this->admin->id,
            'manager_id' => $this->gestor->id,
        ]);

        $this->client = Client::create([
            'name' => 'Cliente Teste',
            'is_active' => true,
        ]);
    }

    private function createProcess(array $overrides = []): CustomEntity
    {
        return CustomEntity::create($overrides + [
            'name' => 'Processo Teste',
            'macroprocess_id' => $this->macro->id,
            'description' => 'Descrição do processo',
            'is_active' => true,
            'purpose' => 'Apoio',
            'sla_hours' => 24,
            'created_by' => $this->admin->id,
            'manager_id' => $this->gestor->id,
        ]);
    }

    private function createDemand(CustomEntity $process, DemandStatusEnum $status): Demand
    {
        return Demand::factory()->create([
            'entity_id' => $process->id,
            'client_id' => $this->client->id,
            'process_status_id' => ProcessStatus::findBySystemKey('new')->id,
            'requested_by' => $this->admin->id,
            'created_by' => $this->admin->id,
            'status' => $status,
        ]);
    }

    public function test_processo_ativo_nao_possui_status_de_inativo(): void
    {
        $process = $this->createProcess(['is_active' => true]);
        $this->createDemand($process, DemandStatusEnum::ACTIVE);

        $this->assertFalse($process->isInactive());
        $this->assertNull($process->inactiveStatus());
        $this->assertNull($process->inactiveStatusLabel());
    }

    public function test_processo_desativado_conta_apenas_demandas_ativas_e_rascunho_como_pendencias(): void
    {
        $process = $this->createProcess(['is_active' => false]);

        $this->assertTrue($process->isInactive());
        $this->assertSame(InactiveProcessStatusEnum::WITHOUT_PENDING, $process->inactiveStatus());
        $this->assertSame('Sem pendências', $process->inactiveStatusLabel());

        // Demandas encerradas, canceladas, avaliadas ou concluídas NÃO contam como pendência
        foreach ([DemandStatusEnum::CLOSED, DemandStatusEnum::CANCELED, DemandStatusEnum::EVALUATED, DemandStatusEnum::COMPLETED] as $status) {
            $this->createDemand($process, $status);
        }

        $this->assertSame(InactiveProcessStatusEnum::WITHOUT_PENDING, $process->fresh()->inactiveStatus());
        $this->assertSame('Sem pendências', $process->fresh()->inactiveStatusLabel());

        // Demandas ACTIVE e DRAFT contam como pendência
        $activeDemand = $this->createDemand($process, DemandStatusEnum::ACTIVE);
        $draftDemand = $this->createDemand($process, DemandStatusEnum::DRAFT);

        $this->assertSame(InactiveProcessStatusEnum::WITH_PENDING, $process->fresh()->inactiveStatus());
        $this->assertSame('Com pendências (2)', $process->fresh()->inactiveStatusLabel());

        // Ao encerrar todas as pendências, muda automaticamente para "Sem pendências"
        $activeDemand->update(['status' => DemandStatusEnum::CLOSED]);
        $draftDemand->update(['status' => DemandStatusEnum::CANCELED]);

        $this->assertSame(InactiveProcessStatusEnum::WITHOUT_PENDING, $process->fresh()->inactiveStatus());
        $this->assertSame('Sem pendências', $process->fresh()->inactiveStatusLabel());
    }

    public function test_versao_antiga_substituida_exibe_status_de_inativo_e_rascunho_nao(): void
    {
        $this->actingAs($this->admin);
        $versioning = app(ProcessVersioningService::class);

        $v1 = $this->createProcess(['name' => 'Compras', 'is_active' => true]);
        $demand = $this->createDemand($v1, DemandStatusEnum::ACTIVE);

        $draftV2 = $versioning->createNewVersion($v1);

        // Rascunho ativo não é inativo
        $this->assertFalse($draftV2->isInactive());
        $this->assertNull($draftV2->inactiveStatus());

        // Ao publicar v2, v1 vira versão inativa (mesmo com is_active = true)
        $versioning->publishVersion($draftV2);
        $v1->refresh();

        $this->assertTrue($v1->isInactive());
        $this->assertSame(InactiveProcessStatusEnum::WITH_PENDING, $v1->inactiveStatus());
        $this->assertSame('Com pendências (1)', $v1->inactiveStatusLabel());

        $demand->update(['status' => DemandStatusEnum::CLOSED]);

        $this->assertSame(InactiveProcessStatusEnum::WITHOUT_PENDING, $v1->fresh()->inactiveStatus());
        $this->assertSame('Sem pendências', $v1->fresh()->inactiveStatusLabel());
    }

    public function test_listagem_principal_exibe_badge_e_filtra_processos_inativos_por_pendencia(): void
    {
        $this->actingAs($this->admin);

        $ativoComDemanda = $this->createProcess(['name' => 'Ativo Normal', 'is_active' => true]);
        $this->createDemand($ativoComDemanda, DemandStatusEnum::ACTIVE);

        $inativoComPendencia = $this->createProcess(['name' => 'Inativo Pendente', 'is_active' => false]);
        $this->createDemand($inativoComPendencia, DemandStatusEnum::ACTIVE);
        $this->createDemand($inativoComPendencia, DemandStatusEnum::DRAFT);

        $inativoSemPendencia = $this->createProcess(['name' => 'Inativo Limpo', 'is_active' => false]);
        $this->createDemand($inativoSemPendencia, DemandStatusEnum::CLOSED);

        Livewire::test(ListCustomEntities::class)
            ->assertTableColumnExists('inactive_status')
            ->assertSee('Com pendências (2)')
            ->assertSee('Sem pendências')
            ->filterTable('inactive_status', InactiveProcessStatusEnum::WITH_PENDING->value)
            ->assertCanSeeTableRecords([$inativoComPendencia])
            ->assertCanNotSeeTableRecords([$inativoSemPendencia, $ativoComDemanda])
            ->filterTable('inactive_status', InactiveProcessStatusEnum::WITHOUT_PENDING->value)
            ->assertCanSeeTableRecords([$inativoSemPendencia])
            ->assertCanNotSeeTableRecords([$inativoComPendencia, $ativoComDemanda]);
    }

    public function test_listagem_de_versoes_inativas_exibe_badge_e_filtra_por_pendencia(): void
    {
        $this->actingAs($this->admin);
        $versioning = app(ProcessVersioningService::class);

        $v1 = $this->createProcess(['name' => 'Licitações']);
        $this->createDemand($v1, DemandStatusEnum::ACTIVE);

        $v2 = $versioning->publishVersion($versioning->createNewVersion($v1));
        $this->createDemand($v2, DemandStatusEnum::CLOSED);

        $versioning->publishVersion($versioning->createNewVersion($v2));

        $v1->refresh();
        $v2->refresh();

        Livewire::test(ListInactiveCustomEntityVersions::class, ['processo' => $v1->id])
            ->assertSee('Com pendências (1)')
            ->assertSee('Sem pendências')
            ->filterTable('inactive_status', InactiveProcessStatusEnum::WITH_PENDING->value)
            ->assertCanSeeTableRecords([$v1])
            ->assertCanNotSeeTableRecords([$v2])
            ->filterTable('inactive_status', InactiveProcessStatusEnum::WITHOUT_PENDING->value)
            ->assertCanSeeTableRecords([$v2])
            ->assertCanNotSeeTableRecords([$v1]);
    }

    public function test_detalhes_do_processo_e_macroprocesso_exibem_status_de_inativo(): void
    {
        $this->actingAs($this->admin);
        $versioning = app(ProcessVersioningService::class);

        $v1 = $this->createProcess(['name' => 'Contratos']);
        $this->createDemand($v1, DemandStatusEnum::DRAFT);
        $v2 = $versioning->publishVersion($versioning->createNewVersion($v1));

        // Versão ativa não exibe o campo "Status (inativo)"
        Livewire::test(ViewCustomEntity::class, ['record' => $v2->getKey()])
            ->assertDontSee('Status (inativo)');

        // Versão inativa exibe "Status (inativo)" com a contagem
        Livewire::test(ViewCustomEntity::class, ['record' => $v1->getKey()])
            ->assertSee('Status (inativo)')
            ->assertSee('Com pendências (1)');

        // Macroprocesso exibe o badge na seção de versões antigas
        Livewire::test(ViewMacroprocess::class, ['record' => $this->macro->getKey()])
            ->assertSee('Com pendências (1)');
    }
}
