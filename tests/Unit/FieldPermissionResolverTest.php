<?php

namespace Tests\Unit;

use App\Enums\FieldPermissionEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\CustomEntityResource\Pages\EditCustomEntity;
use App\Filament\Resources\CustomEntityResource\Pages\ViewCustomEntity;
use App\Filament\Resources\CustomEntityResource\RelationManagers\FieldPermissionsRelationManager;
use App\Filament\Resources\DemandResource\Pages\ViewDemand;
use App\Models\Client;
use App\Models\CustomEntity;
use App\Models\CustomField;
use App\Models\Demand;
use App\Models\DemandFieldValue;
use App\Models\FieldPermission;
use App\Models\Macroprocess;
use App\Models\ProcessMember;
use App\Models\ProcessRole;
use App\Models\ProcessStatus;
use App\Models\User;
use App\Services\FieldPermissionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FieldPermissionResolverTest extends TestCase
{
    use RefreshDatabase;

    private FieldPermissionResolver $resolver;

    private CustomEntity $entity;

    private CustomField $field;

    private ProcessStatus $status;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = new FieldPermissionResolver;
        $this->entity = CustomEntity::factory()->create();
        $this->field = CustomField::factory()->create();
        $this->entity->fields()->attach($this->field->id, ['field_order' => 0]);
        $this->status = ProcessStatus::factory()->create();
        $this->user = User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);

        $role = ProcessRole::factory()->create();
        ProcessMember::create([
            'entity_id' => $this->entity->id,
            'user_id' => $this->user->id,
            'process_role_id' => $role->id,
        ]);
    }

    private function permission(FieldPermissionEnum $permission, bool $isReader = false): void
    {
        FieldPermission::create([
            'entity_id' => $this->entity->id,
            'custom_field_id' => $this->field->id,
            'process_status_id' => $this->status->id,
            'is_reader' => $isReader,
            'permission' => $permission,
        ]);
    }

    private function resolved(?User $user = null, ?Demand $demand = null): FieldPermissionEnum
    {
        return $this->resolver->resolve($this->entity, $this->status, $user ?? $this->user, $demand)[$this->field->id];
    }

    public function test_configured_permission_is_resolved_for_field_and_status(): void
    {
        $this->permission(FieldPermissionEnum::HIDDEN);

        $this->assertSame(FieldPermissionEnum::HIDDEN, $this->resolved());
    }

    public function test_fallback_defaults_to_readonly(): void
    {
        $this->assertSame(FieldPermissionEnum::READONLY, $this->resolved());
    }

    public function test_final_statuses_default_to_readonly(): void
    {
        foreach (['closed', 'evaluated', 'canceled'] as $systemKey) {
            $this->status = ProcessStatus::findBySystemKey($systemKey);

            $this->assertSame(
                FieldPermissionEnum::READONLY,
                $this->resolved(),
                "Situação {$systemKey} deveria ter padrão somente leitura"
            );
        }
    }

    public function test_configured_row_beats_final_status_default(): void
    {
        $this->status = ProcessStatus::findBySystemKey('closed');
        $this->permission(FieldPermissionEnum::OPTIONAL);

        $this->assertSame(FieldPermissionEnum::OPTIONAL, $this->resolved());
    }

    public function test_admin_is_never_below_optional(): void
    {
        $admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN, 'is_active' => true]);

        $this->permission(FieldPermissionEnum::HIDDEN);
        $this->permission(FieldPermissionEnum::HIDDEN, isReader: true);

        // ADMIN nunca fica bloqueado pela matriz
        $this->assertSame(FieldPermissionEnum::OPTIONAL, $this->resolved($admin));
    }

    public function test_admin_required_is_elevated_to_optional(): void
    {
        $admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN, 'is_active' => true]);

        $this->permission(FieldPermissionEnum::REQUIRED);

        $this->assertSame(FieldPermissionEnum::OPTIONAL, $this->resolved($admin));
    }

    public function test_external_user_uses_reader_matrix_and_defaults_to_readonly(): void
    {
        $outsider = User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);

        // Participantes podem editar, mas Leitores ainda não têm linha -> padrão READONLY
        $this->permission(FieldPermissionEnum::REQUIRED);
        $this->assertSame(FieldPermissionEnum::REQUIRED, $this->resolved($this->user));
        $this->assertSame(FieldPermissionEnum::READONLY, $this->resolved($outsider));

        // Configurando HIDDEN para Leitores, oculta para externos sem afetar participantes
        $this->permission(FieldPermissionEnum::HIDDEN, isReader: true);
        $this->assertSame(FieldPermissionEnum::HIDDEN, $this->resolved($outsider));
        $this->assertSame(FieldPermissionEnum::REQUIRED, $this->resolved($this->user));
    }

    public function test_authorized_managers_are_not_treated_as_readers(): void
    {
        $processManager = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);
        $macroManager = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);
        $otherManager = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);
        $inactiveManager = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => false]);

        $macro = Macroprocess::create([
            'name' => 'Macroprocesso Teste',
            'acronym' => 'MAC',
            'is_active' => true,
            'manager_id' => $macroManager->id,
        ]);
        $this->entity->update([
            'manager_id' => $processManager->id,
            'macroprocess_id' => $macro->id,
        ]);

        $this->permission(FieldPermissionEnum::OPTIONAL);
        $this->permission(FieldPermissionEnum::HIDDEN, isReader: true);

        $this->assertSame(FieldPermissionEnum::OPTIONAL, $this->resolved($processManager));
        $this->assertSame(FieldPermissionEnum::OPTIONAL, $this->resolved($macroManager));
        $this->assertSame(FieldPermissionEnum::HIDDEN, $this->resolved($otherManager));

        // Gestor inativo volta a ser tratado como Leitor
        $this->entity->update(['manager_id' => $inactiveManager->id]);
        $this->assertSame(FieldPermissionEnum::HIDDEN, $this->resolved($inactiveManager));
    }

    public function test_demand_requester_creator_and_assignee_are_not_treated_as_readers(): void
    {
        $requester = User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);
        $assignee = User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);
        $outsider = User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);

        $this->permission(FieldPermissionEnum::REQUIRED);
        $this->permission(FieldPermissionEnum::HIDDEN, isReader: true);

        $demand = Demand::factory()->create([
            'entity_id' => $this->entity->id,
            'process_status_id' => $this->status->id,
            'client_id' => Client::create(['name' => 'Cliente Leitor', 'is_active' => true])->id,
            'requested_by' => $requester->id,
            'created_by' => $requester->id,
            'assigned_to' => $assignee->id,
        ]);

        $this->assertSame(FieldPermissionEnum::REQUIRED, $this->resolved($requester, $demand));
        $this->assertSame(FieldPermissionEnum::REQUIRED, $this->resolved($assignee, $demand));
        $this->assertSame(FieldPermissionEnum::HIDDEN, $this->resolved($outsider, $demand));

        // Criação de demanda ainda não persistida também não cai em Leitores
        $unsaved = new Demand(['requested_by' => $outsider->id]);
        $this->assertSame(FieldPermissionEnum::REQUIRED, $this->resolved($outsider, $unsaved));
    }

    public function test_possible_permissions_ignores_reader_rows(): void
    {
        $this->permission(FieldPermissionEnum::OPTIONAL);
        $this->permission(FieldPermissionEnum::HIDDEN, isReader: true);

        $this->assertSame(
            [FieldPermissionEnum::OPTIONAL],
            $this->resolver->possiblePermissions($this->entity, $this->status)[$this->field->id]
        );
    }

    public function test_view_demand_hides_reader_hidden_field_from_external_user_only(): void
    {
        $outsider = User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);
        $requester = User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);

        $this->field->update(['name' => 'Nota Reservada', 'key' => 'nota_reservada']);
        $this->entity->processStatuses()->attach($this->status->id, ['display_order' => 1]);

        $this->permission(FieldPermissionEnum::OPTIONAL);
        $this->permission(FieldPermissionEnum::HIDDEN, isReader: true);

        $demand = Demand::factory()->create([
            'entity_id' => $this->entity->id,
            'process_status_id' => $this->status->id,
            'client_id' => Client::create(['name' => 'Cliente View', 'is_active' => true])->id,
            'requested_by' => $requester->id,
            'created_by' => $requester->id,
        ]);

        DemandFieldValue::create([
            'demand_id' => $demand->id,
            'custom_field_id' => $this->field->id,
            'value' => 'informacao-confidencial',
        ]);

        // Externo (Leitor) não vê o valor nem no HTML nem no estado do Livewire
        $this->actingAs($outsider);
        $screen = Livewire::test(ViewDemand::class, ['record' => $demand->id])->assertSuccessful();
        $this->assertNull($screen->get('data.field_data.nota_reservada'));
        $this->assertStringNotContainsString('informacao-confidencial', json_encode($screen->get('data')));

        // Membro do processo e demandante continuam vendo normalmente
        foreach ([$this->user, $requester] as $participant) {
            $this->actingAs($participant);
            $participantScreen = Livewire::test(ViewDemand::class, ['record' => $demand->id])->assertSuccessful();
            $this->assertSame('informacao-confidencial', $participantScreen->get('data.field_data.nota_reservada'));
        }
    }

    public function test_field_permissions_tab_supports_participants_and_readers_scopes(): void
    {
        $admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN, 'is_active' => true]);
        $this->entity->processStatuses()->attach($this->status->id, ['display_order' => 1]);

        $this->actingAs($admin);

        $component = Livewire::test(FieldPermissionsRelationManager::class, [
            'ownerRecord' => $this->entity,
            'pageClass' => EditCustomEntity::class,
        ])
            ->assertSuccessful()
            ->assertSeeHtml('id="scope-selector"')
            ->assertSee('Participantes do processo')
            ->assertSee('Leitores')
            ->assertDontSee('Todos os papéis')
            ->assertDontSeeHtml('<option value="">Padrão</option>')
            ->assertSet('scope', 'participants')
            ->assertSet("matrix.{$this->field->id}.{$this->status->id}", FieldPermissionEnum::READONLY->value)
            ->set("matrix.{$this->field->id}.{$this->status->id}", FieldPermissionEnum::REQUIRED->value);

        $this->assertDatabaseHas('field_permissions', [
            'entity_id' => $this->entity->id,
            'custom_field_id' => $this->field->id,
            'process_status_id' => $this->status->id,
            'is_reader' => false,
            'permission' => FieldPermissionEnum::REQUIRED->value,
        ]);

        // Ao trocar para Leitores, inicia em READONLY, só aceita READONLY/HIDDEN e não sobrescreve participantes
        $component
            ->set('scope', 'readers')
            ->assertSet("matrix.{$this->field->id}.{$this->status->id}", FieldPermissionEnum::READONLY->value)
            ->set("matrix.{$this->field->id}.{$this->status->id}", FieldPermissionEnum::REQUIRED->value)
            ->assertSet("matrix.{$this->field->id}.{$this->status->id}", FieldPermissionEnum::READONLY->value)
            ->set("matrix.{$this->field->id}.{$this->status->id}", FieldPermissionEnum::HIDDEN->value);

        $this->assertDatabaseHas('field_permissions', [
            'entity_id' => $this->entity->id,
            'custom_field_id' => $this->field->id,
            'process_status_id' => $this->status->id,
            'is_reader' => true,
            'permission' => FieldPermissionEnum::HIDDEN->value,
        ]);

        // Participantes continua preservado como REQUIRED
        $component
            ->set('scope', 'participants')
            ->assertSet("matrix.{$this->field->id}.{$this->status->id}", FieldPermissionEnum::REQUIRED->value);
    }

    public function test_field_permissions_tab_is_admin_only_and_editable_on_view_page(): void
    {
        $tab = FieldPermissionsRelationManager::class;
        $edit = EditCustomEntity::class;
        $view = ViewCustomEntity::class;

        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::ADMIN, 'is_active' => true]));

        $this->assertTrue($tab::canViewForRecord($this->entity, $edit));
        $this->assertTrue($tab::canViewForRecord($this->entity, $view));

        $this->entity->processStatuses()->attach($this->status->id, ['display_order' => 1]);

        Livewire::test($tab, ['ownerRecord' => $this->entity, 'pageClass' => $view])
            ->assertSee('salvas automaticamente')
            ->set("matrix.{$this->field->id}.{$this->status->id}", FieldPermissionEnum::HIDDEN->value);

        $this->assertDatabaseHas('field_permissions', [
            'entity_id' => $this->entity->id,
            'permission' => FieldPermissionEnum::HIDDEN->value,
        ]);

        Livewire::test($view, ['record' => $this->entity->getRouteKey()])
            ->assertSee('Permissões de Campos')
            ->assertActionDoesNotExist('field_permissions');

        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::VIEWER, 'is_active' => true]));

        $this->assertFalse($tab::canViewForRecord($this->entity, $edit));
        $this->assertFalse($tab::canViewForRecord($this->entity, $view));
    }
}
