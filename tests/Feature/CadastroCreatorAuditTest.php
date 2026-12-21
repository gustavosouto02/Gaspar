<?php

namespace Tests\Feature;

use App\Enums\ProjectStatusEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\ClientResource\Pages\CreateClient;
use App\Filament\Resources\ClientResource\Pages\EditClient;
use App\Filament\Resources\ClientResource\Pages\ListClients;
use App\Filament\Resources\ClientResource\Pages\ViewClient;
use App\Filament\Resources\CustomRecordResource\Pages\CreateCustomRecord;
use App\Filament\Resources\CustomRecordResource\Pages\EditCustomRecord;
use App\Filament\Resources\CustomRecordResource\Pages\ListCustomRecords;
use App\Filament\Resources\CustomRecordResource\Pages\ViewCustomRecord;
use App\Filament\Resources\CustomRecordTypeResource\Pages\CreateCustomRecordType;
use App\Filament\Resources\CustomRecordTypeResource\Pages\EditCustomRecordType;
use App\Filament\Resources\CustomRecordTypeResource\Pages\ListCustomRecordTypes;
use App\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Filament\Resources\SupplierResource\Pages\CreateSupplier;
use App\Filament\Resources\SupplierResource\Pages\EditSupplier;
use App\Filament\Resources\SupplierResource\Pages\ListSuppliers;
use App\Filament\Resources\SupplierResource\Pages\ViewSupplier;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\UserResource\Pages\ViewUser;
use App\Models\Client;
use App\Models\CustomField;
use App\Models\CustomRecord;
use App\Models\CustomRecordType;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CadastroCreatorAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private User $otherAdmin;

    private User $gestor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->creator = User::factory()->create([
            'name' => 'Ana Criadora',
            'user_role' => UserRoleEnum::ADMIN,
            'is_active' => true,
        ]);

        $this->otherAdmin = User::factory()->create([
            'name' => 'Bruno Outro Admin',
            'user_role' => UserRoleEnum::ADMIN,
            'is_active' => true,
        ]);

        $this->gestor = User::factory()->create([
            'name' => 'Carla Gestora',
            'user_role' => UserRoleEnum::GESTOR,
            'is_active' => true,
        ]);
    }

    public function test_custom_record_type_atribui_criador_automaticamente_exibe_na_ui_e_bloqueia_alteracao(): void
    {
        $this->actingAs($this->creator);

        Livewire::test(CreateCustomRecordType::class)
            ->fillForm(['name' => 'Produtos'])
            ->set('data.created_by', $this->otherAdmin->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $type = CustomRecordType::where('name', 'Produtos')->firstOrFail();
        $this->assertSame($this->creator->id, $type->created_by);

        Livewire::test(ListCustomRecordTypes::class)
            ->assertTableColumnExists('creator.name')
            ->assertSee('Ana Criadora')
            ->assertSee('Sistema');

        // Outro admin edita e tenta forjar created_by
        $this->actingAs($this->otherAdmin);

        Livewire::test(EditCustomRecordType::class, ['record' => $type->getKey()])
            ->assertSee('Criado por')
            ->assertSee('Ana Criadora')
            ->set('data.created_by', $this->otherAdmin->id)
            ->fillForm(['name' => 'Mercadorias'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->creator->id, $type->fresh()->created_by);
    }

    public function test_cliente_atribui_criador_automaticamente_exibe_na_ui_e_bloqueia_alteracao(): void
    {
        $this->actingAs($this->creator);

        Livewire::test(CreateClient::class)
            ->fillForm([
                'name' => 'Cliente Auditoria',
                'email' => 'cliente@teste.com',
                'phone' => '(11) 99999-0001',
            ])
            ->set('data.created_by', $this->otherAdmin->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $client = Client::where('name', 'Cliente Auditoria')->firstOrFail();
        $this->assertSame($this->creator->id, $client->created_by);

        Livewire::test(ListClients::class)
            ->assertTableColumnExists('creator.name')
            ->sortTable('creator.name')
            ->searchTable('Ana Criadora')
            ->assertSee('Ana Criadora');

        Livewire::test(ViewClient::class, ['record' => $client->getKey()])
            ->assertSee('Criado por')
            ->assertSee('Ana Criadora');

        $this->actingAs($this->otherAdmin);

        Livewire::test(EditClient::class, ['record' => $client->getKey()])
            ->assertSee('Ana Criadora')
            ->set('data.created_by', $this->otherAdmin->id)
            ->fillForm(['name' => 'Cliente Atualizado'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->creator->id, $client->fresh()->created_by);
    }

    public function test_fornecedor_atribui_criador_automaticamente_exibe_na_ui_e_bloqueia_alteracao(): void
    {
        $this->actingAs($this->creator);

        Livewire::test(CreateSupplier::class)
            ->fillForm([
                'name' => 'Fornecedor Auditoria',
                'phone' => '(11) 99999-0002',
                'email' => 'fornecedor@teste.com',
                'business' => 'Tecnologia',
                'description' => 'Fornecedor de TI',
            ])
            ->set('data.created_by', $this->otherAdmin->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $supplier = Supplier::where('name', 'Fornecedor Auditoria')->firstOrFail();
        $this->assertSame($this->creator->id, $supplier->created_by);

        Livewire::test(ListSuppliers::class)
            ->assertTableColumnExists('creator.name')
            ->assertSee('Ana Criadora');

        Livewire::test(ViewSupplier::class, ['record' => $supplier->getKey()])
            ->assertSee('Criado por')
            ->assertSee('Ana Criadora');

        $this->actingAs($this->otherAdmin);

        Livewire::test(EditSupplier::class, ['record' => $supplier->getKey()])
            ->set('data.created_by', $this->otherAdmin->id)
            ->fillForm(['business' => 'Infraestrutura'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->creator->id, $supplier->fresh()->created_by);
    }

    public function test_projeto_atribui_criador_automaticamente_exibe_na_ui_e_bloqueia_alteracao(): void
    {
        $client = Client::create(['name' => 'Cliente Projeto']);
        $this->actingAs($this->creator);

        Livewire::test(CreateProject::class)
            ->fillForm([
                'acronym' => 'AUD',
                'name' => 'Projeto Auditoria',
                'status' => ProjectStatusEnum::INITIATION->value,
                'client_id' => $client->id,
                'contact_name' => $this->creator->name,
                'managers' => [$this->gestor->id],
                'sponsor_name' => $this->creator->name,
                'scrum_master_name' => $this->creator->name,
                'product_owner_name' => $this->creator->name,
                'budget' => 5000,
                'description' => 'Descrição do projeto',
            ])
            ->set('data.created_by', $this->otherAdmin->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $project = Project::where('name', 'Projeto Auditoria')->firstOrFail();
        $this->assertSame($this->creator->id, $project->created_by);

        Livewire::test(ListProjects::class)
            ->assertTableColumnExists('creator.name')
            ->assertSee('Ana Criadora');

        Livewire::test(ViewProject::class, ['record' => $project->getKey()])
            ->assertSee('Criado por:')
            ->assertSee('Ana Criadora');

        $this->actingAs($this->otherAdmin);

        Livewire::test(EditProject::class, ['record' => $project->getKey()])
            ->set('data.created_by', $this->otherAdmin->id)
            ->fillForm(['name' => 'Projeto Atualizado'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->creator->id, $project->fresh()->created_by);
    }

    public function test_usuario_atribui_criador_automaticamente_exibe_na_ui_e_bloqueia_alteracao(): void
    {
        $this->actingAs($this->creator);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Diego Novo Usuário',
                'email' => 'diego@teste.com',
                'phone' => '(11) 99999-0003',
                'password' => 'secret123',
                'user_role' => UserRoleEnum::EXECUTOR->value,
                'is_active' => true,
            ])
            ->set('data.created_by', $this->otherAdmin->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $createdUser = User::where('email', 'diego@teste.com')->firstOrFail();
        $this->assertSame($this->creator->id, $createdUser->created_by);

        Livewire::test(ListUsers::class)
            ->assertTableColumnExists('creator.name')
            ->sortTable('creator.name')
            ->searchTable('Ana Criadora')
            ->assertCanSeeTableRecords([$createdUser]);

        Livewire::test(ViewUser::class, ['record' => $createdUser->getKey()])
            ->assertSee('Criado por')
            ->assertSee('Ana Criadora');

        $this->actingAs($this->otherAdmin);

        Livewire::test(EditUser::class, ['record' => $createdUser->getKey()])
            ->set('data.created_by', $this->otherAdmin->id)
            ->fillForm(['name' => 'Diego Atualizado'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->creator->id, $createdUser->fresh()->created_by);
    }

    public function test_registro_customizado_atribui_criador_automaticamente_exibe_na_ui_e_bloqueia_alteracao(): void
    {
        $type = CustomRecordType::create([
            'name' => 'Equipamentos',
            'slug' => 'equipamentos',
            'is_system' => false,
            'is_active' => true,
        ]);
        $field = CustomField::factory()->create(['name' => 'Modelo', 'key' => 'modelo']);
        $type->fields()->attach($field->id, ['field_order' => 0]);

        $this->actingAs($this->creator);

        Livewire::test(CreateCustomRecord::class, ['type_id' => $type->id])
            ->fillForm(['data_json' => ['modelo' => 'Dell XPS']])
            ->set('data.created_by', $this->otherAdmin->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $record = CustomRecord::where('custom_record_type_id', $type->id)->firstOrFail();
        $this->assertSame($this->creator->id, $record->created_by);

        Livewire::test(ListCustomRecords::class, ['type_id' => $type->id])
            ->assertTableColumnExists('creator.name')
            ->assertSee('Ana Criadora');

        Livewire::test(ViewCustomRecord::class, ['record' => $record->getKey(), 'type_id' => $type->id])
            ->assertSee('Criado por:')
            ->assertSee('Ana Criadora');

        $this->actingAs($this->otherAdmin);

        Livewire::test(EditCustomRecord::class, ['record' => $record->getKey(), 'type_id' => $type->id])
            ->set('data.created_by', $this->otherAdmin->id)
            ->fillForm(['data_json' => ['modelo' => 'Dell XPS 15']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->creator->id, $record->fresh()->created_by);
    }

    public function test_criador_eh_imutavel_mesmo_via_force_fill_e_permanece_visivel_se_usuario_for_excluido(): void
    {
        $this->actingAs($this->creator);
        $client = Client::create(['name' => 'Cliente Imutável']);

        $this->assertSame($this->creator->id, $client->created_by);

        // Nem forceFill consegue alterar created_by
        $client->forceFill(['created_by' => $this->otherAdmin->id])->save();
        $this->assertSame($this->creator->id, $client->fresh()->created_by);

        // Mesmo após soft delete do criador, o nome continua visível para auditoria
        $this->creator->delete();

        $this->actingAs($this->otherAdmin);

        $this->assertSame('Ana Criadora', $client->fresh()->creatorName());

        Livewire::test(ViewClient::class, ['record' => $client->getKey()])
            ->assertSee('Ana Criadora');
    }

    public function test_registro_legado_sem_criador_exibe_sistema(): void
    {
        $client = Client::create(['name' => 'Cliente Legado']);
        $this->assertNull($client->created_by);
        $this->assertSame('Sistema', $client->creatorName());

        $this->actingAs($this->otherAdmin);

        Livewire::test(ViewClient::class, ['record' => $client->getKey()])
            ->assertSee('Criado por')
            ->assertSee('Sistema');
    }
}
