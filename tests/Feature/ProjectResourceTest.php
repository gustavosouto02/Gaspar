<?php

namespace Tests\Feature;

use App\Enums\ProjectStatusEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Filament\Resources\CustomRecordTypeResource\Pages\EditCustomRecordType;
use App\Filament\Resources\CustomRecordTypeResource\Pages\ListCustomRecordTypes;
use App\Models\Client;
use App\Models\CustomRecordType;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectResourceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'user_role' => UserRoleEnum::ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_campo_processo_nao_esta_presente_no_formulario_de_projetos(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateProject::class)
            ->assertFormFieldDoesNotExist('entity_id')
            ->assertFormFieldExists('status')
            ->assertFormFieldExists('name', fn ($field) => $field->getLabel() === 'Nome do projeto:');
    }

    public function test_projeto_pode_ser_criado_sem_processo(): void
    {
        $this->actingAs($this->admin);

        $client = Client::create(['name' => 'Cliente Teste']);
        $gestor = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);

        Livewire::test(CreateProject::class)
            ->fillForm([
                'acronym' => 'PNP',
                'name' => 'Projeto Novo Portal',
                'status' => ProjectStatusEnum::PLANNING->value,
                'client_id' => $client->id,
                'contact_name' => $this->admin->name,
                'managers' => [$gestor->id],
                'sponsor_name' => $this->admin->name,
                'scrum_master_name' => $this->admin->name,
                'product_owner_name' => $this->admin->name,
                'budget' => 1000,
                'description' => 'Descrição do projeto',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('projects', [
            'acronym' => 'PNP',
            'name' => 'Projeto Novo Portal',
            'status' => ProjectStatusEnum::PLANNING->value,
            'entity_id' => null,
        ]);
    }

    public function test_sigla_do_projeto_eh_obrigatoria(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateProject::class)
            ->fillForm(['name' => 'Projeto sem sigla'])
            ->call('create')
            ->assertHasFormErrors(['acronym' => 'required']);
    }

    public function test_sigla_aparece_antes_do_nome_do_projeto(): void
    {
        $this->assertSame('PNP - Novo Portal', Project::make(['acronym' => 'PNP', 'name' => 'Novo Portal'])->display_name);
        $this->assertSame('Novo Portal', Project::make(['name' => 'Novo Portal'])->display_name);
    }

    public function test_campos_primarios_sao_obrigatorios_no_cadastro_de_projetos(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateProject::class)
            ->fillForm(['name' => 'Projeto incompleto'])
            ->call('create')
            ->assertHasFormErrors([
                'client_id' => 'required',
                'contact_name' => 'required',
                'managers' => 'required',
                'sponsor_name' => 'required',
                'scrum_master_name' => 'required',
                'product_owner_name' => 'required',
                'budget' => 'required',
                'description' => 'required',
            ])
            ->assertHasNoFormErrors(['spent', 'sponsor_rating', 'sponsor_comment', 'attachments', 'is_active']);
    }

    public function test_situacoes_do_projeto_sao_as_sete_definidas(): void
    {
        $this->assertSame(
            ['Iniciação', 'Planejamento', 'Execução', 'Encerramento', 'Encerrado', 'Suspenso', 'Cancelado'],
            array_values(ProjectStatusEnum::options())
        );
    }

    public function test_somente_gestores_do_projeto_e_o_admin_podem_edita_lo(): void
    {
        $gerente = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);
        $outroGestor = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);

        $project = Project::create([
            'acronym' => 'ABC',
            'name' => 'Projeto ABC',
            'client_id' => Client::create(['name' => 'Cliente'])->id,
            'status' => ProjectStatusEnum::EXECUTION,
        ]);
        $project->managers()->attach($gerente);

        $this->assertTrue($gerente->can('update', $project));
        $this->assertFalse($outroGestor->can('update', $project));
        $this->assertTrue($this->admin->can('update', $project));
        $this->assertTrue($outroGestor->can('view', $project));

        $project->managers()->attach($outroGestor);
        $this->assertTrue($outroGestor->fresh()->can('update', $project));
    }

    public function test_cadastro_projetos_lista_gestores_de_todos_os_projetos_sem_edicao(): void
    {
        $g1 = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true, 'name' => 'Ana Gestora']);
        $g2 = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true, 'name' => 'Beto Gestor']);
        $client = Client::create(['name' => 'Cliente']);

        $p1 = Project::create(['acronym' => 'P1', 'name' => 'Um', 'client_id' => $client->id]);
        $p2 = Project::create(['acronym' => 'P2', 'name' => 'Dois', 'client_id' => $client->id]);
        $p1->managers()->attach($g1);
        $p2->managers()->attach([$g1->id, $g2->id]);

        $tipo = CustomRecordType::where('model_class', Project::class)->firstOrFail();

        $this->assertEqualsCanonicalizing(['Ana Gestora', 'Beto Gestor'], $tipo->displayManagers()->pluck('name')->all());

        $this->actingAs($this->admin);

        Livewire::test(ListCustomRecordTypes::class)
            ->assertCanSeeTableRecords([$tipo])
            ->assertSee('Ana Gestora')
            ->assertSee('Beto Gestor');

        Livewire::test(EditCustomRecordType::class, ['record' => $tipo->getKey()])
            ->assertFormFieldIsHidden('managers')
            ->assertSee('Ana Gestora');
    }
}
