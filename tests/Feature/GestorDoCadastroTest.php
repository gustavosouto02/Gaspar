<?php

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Filament\Resources\CustomRecordResource\Pages\CreateCustomRecord;
use App\Filament\Resources\CustomRecordResource\Pages\EditCustomRecord;
use App\Filament\Resources\SupplierResource\Pages\CreateSupplier;
use App\Filament\Resources\SupplierResource\Pages\EditSupplier;
use App\Filament\Resources\SupplierResource\Pages\ListSuppliers;
use App\Models\Client;
use App\Models\CustomRecord;
use App\Models\CustomRecordType;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Qualquer conteúdo de cadastro só é criado, editado ou excluído por quem é Gestor daquele
 * cadastro (ou Administrador). Ver continua livre.
 */
class GestorDoCadastroTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gestorFornecedores;

    private User $gestorOutro;

    private User $executor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN, 'is_active' => true]);
        $this->gestorFornecedores = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);
        $this->gestorOutro = User::factory()->create(['user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);
        $this->executor = User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);

        $this->tipoDeSistema(Supplier::class)->managers()->attach($this->gestorFornecedores->id);
        $this->tipoDeSistema(Client::class)->managers()->attach($this->gestorOutro->id);
    }

    private function tipoDeSistema(string $model): CustomRecordType
    {
        return CustomRecordType::where('model_class', $model)->where('is_system', true)->firstOrFail();
    }

    private function fornecedor(): Supplier
    {
        return Supplier::create([
            'name' => 'Fornecedor A', 'phone' => '11999999999', 'email' => 'a@example.org',
            'business' => 'Papel', 'description' => 'Papelaria', 'created_by' => $this->executor->id,
        ]);
    }

    public function test_so_o_gestor_do_cadastro_e_o_administrador_criam_fornecedor(): void
    {
        foreach ([$this->admin, $this->gestorFornecedores] as $usuario) {
            $this->actingAs($usuario);
            $this->assertTrue($usuario->can('create', Supplier::class), $usuario->user_role->value);
            Livewire::test(CreateSupplier::class)->assertSuccessful();
        }

        // Outro Gestor, que gerencia só Clientes, e o executor não criam fornecedor
        foreach ([$this->gestorOutro, $this->executor] as $usuario) {
            $this->actingAs($usuario);
            $this->assertFalse($usuario->can('create', Supplier::class), $usuario->user_role->value);
            Livewire::test(CreateSupplier::class)->assertForbidden();
        }
    }

    public function test_so_o_gestor_do_cadastro_edita_e_exclui_fornecedor_mesmo_sendo_o_criador(): void
    {
        $fornecedor = $this->fornecedor();

        // Quem criou o registro, sem ser Gestor, não edita nem exclui
        $this->actingAs($this->executor);
        $this->assertTrue($this->executor->can('view', $fornecedor));
        $this->assertFalse($this->executor->can('update', $fornecedor));
        $this->assertFalse($this->executor->can('delete', $fornecedor));
        Livewire::test(EditSupplier::class, ['record' => $fornecedor->getKey()])->assertForbidden();

        $this->actingAs($this->gestorOutro);
        $this->assertFalse($this->gestorOutro->can('update', $fornecedor));

        $this->actingAs($this->gestorFornecedores);
        $this->assertTrue($this->gestorFornecedores->can('update', $fornecedor));
        $this->assertTrue($this->gestorFornecedores->can('delete', $fornecedor));
        Livewire::test(EditSupplier::class, ['record' => $fornecedor->getKey()])->assertSuccessful();
    }

    public function test_listagem_continua_aberta_mas_sem_acoes_de_escrita_para_quem_nao_gerencia(): void
    {
        $fornecedor = $this->fornecedor();

        $this->actingAs($this->executor);
        Livewire::test(ListSuppliers::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$fornecedor])
            ->assertTableActionHidden('edit', $fornecedor);

        $this->actingAs($this->gestorFornecedores);
        Livewire::test(ListSuppliers::class)->assertTableActionVisible('edit', $fornecedor);
    }

    public function test_cliente_segue_a_mesma_regra(): void
    {
        $cliente = Client::query()->firstOrFail();

        $this->assertTrue($this->admin->can('update', $cliente));
        $this->assertTrue($this->gestorOutro->can('update', $cliente));
        $this->assertTrue($this->gestorOutro->can('create', Client::class));
        $this->assertFalse($this->gestorFornecedores->can('update', $cliente));
        $this->assertFalse($this->gestorFornecedores->can('create', Client::class));
        $this->assertFalse($this->executor->can('delete', $cliente));
    }

    public function test_cadastro_personalizado_so_aceita_gestor_do_proprio_cadastro(): void
    {
        $a = CustomRecordType::create(['name' => 'Equipamentos', 'slug' => 'equipamentos', 'is_system' => false]);
        $b = CustomRecordType::create(['name' => 'Contratos', 'slug' => 'contratos', 'is_system' => false]);
        $a->managers()->attach($this->gestorFornecedores->id);

        $registro = CustomRecord::create(['custom_record_type_id' => $a->id, 'created_by' => $this->executor->id, 'data_json' => []]);
        $outro = CustomRecord::create(['custom_record_type_id' => $b->id, 'created_by' => $this->gestorFornecedores->id, 'data_json' => []]);

        $gestor = $this->gestorFornecedores;
        $this->assertTrue($gestor->can('update', $registro));
        $this->assertTrue($gestor->can('delete', $registro));
        // Gerenciar um cadastro não vale para outro, nem por ter criado o registro
        $this->assertFalse($gestor->can('update', $outro));
        $this->assertFalse($gestor->can('forceDelete', $outro));
        $this->assertFalse($this->executor->can('update', $registro));
        $this->assertTrue($this->admin->can('update', $outro));

        $this->actingAs($this->executor);
        Livewire::test(EditCustomRecord::class, ['record' => $registro->id, 'type_id' => $a->id])->assertForbidden();

        $this->actingAs($gestor);
        Livewire::test(CreateCustomRecord::class, ['type_id' => $a->id])->assertSuccessful();
        Livewire::test(CreateCustomRecord::class, ['type_id' => $b->id])->assertForbidden();
        Livewire::test(CreateCustomRecord::class)->assertForbidden();

        $this->actingAs($this->executor);
        Livewire::test(CreateCustomRecord::class, ['type_id' => $a->id])->assertForbidden();
    }

    public function test_deixar_de_ser_gestor_do_cadastro_tira_o_acesso(): void
    {
        $fornecedor = $this->fornecedor();
        $this->assertTrue($this->gestorFornecedores->can('update', $fornecedor));

        $this->tipoDeSistema(Supplier::class)->managers()->detach($this->gestorFornecedores->id);

        $this->assertFalse($this->gestorFornecedores->fresh()->can('update', $fornecedor));
    }
}
