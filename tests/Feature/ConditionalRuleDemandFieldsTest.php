<?php

namespace Tests\Feature;

use App\Enums\DemandPriorityEnum;
use App\Enums\DemandStatusEnum;
use App\Enums\FieldTypeEnum;
use App\Enums\UserRoleEnum;
use App\Exceptions\DemandTransitionException;
use App\Filament\Resources\CustomEntityResource\Pages\EditCustomEntity;
use App\Filament\Resources\CustomEntityResource\RelationManagers\StatusTransitionsRelationManager;
use App\Models\Client;
use App\Models\CustomEntity;
use App\Models\CustomField;
use App\Models\Demand;
use App\Models\DemandFieldValue;
use App\Models\ProcessStatus;
use App\Models\Project;
use App\Models\StatusTransition;
use App\Models\Supplier;
use App\Models\TransitionRule;
use App\Models\User;
use App\Services\DemandRuleFields;
use App\Services\DemandTransitionService;
use App\Services\TransitionDecisionEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ConditionalRuleDemandFieldsTest extends TestCase
{
    use RefreshDatabase;

    private TransitionDecisionEvaluator $evaluator;

    private User $admin;

    private User $requester;

    private User $assignee;

    private CustomEntity $entity;

    private ProcessStatus $statusNew;

    private ProcessStatus $statusConditional;

    private ProcessStatus $matchStatus;

    private ProcessStatus $defaultStatus;

    private Client $clientA;

    private Client $clientB;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->evaluator = new TransitionDecisionEvaluator;

        $this->admin = User::factory()->create([
            'name' => 'Admin Regras',
            'user_role' => UserRoleEnum::ADMIN,
            'is_active' => true,
        ]);

        $this->requester = User::factory()->create([
            'name' => 'Maria Solicitante',
            'user_role' => UserRoleEnum::EXECUTOR,
            'is_active' => true,
        ]);

        $this->assignee = User::factory()->create([
            'name' => 'João Responsável',
            'user_role' => UserRoleEnum::EXECUTOR,
            'is_active' => true,
        ]);

        $this->entity = CustomEntity::create([
            'name' => 'Processo Condicional',
            'description' => 'Teste de regras com campos da demanda',
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $this->statusNew = ProcessStatus::findBySystemKey('new');
        $this->statusConditional = ProcessStatus::findBySystemKey('conditional');
        $this->matchStatus = ProcessStatus::factory()->create(['name' => 'Aprovação Especial', 'created_by' => $this->admin->id]);
        $this->defaultStatus = ProcessStatus::factory()->create(['name' => 'Fluxo Padrão', 'created_by' => $this->admin->id]);

        $this->entity->processStatuses()->attach([
            $this->matchStatus->id => ['display_order' => 10],
            $this->defaultStatus->id => ['display_order' => 11],
        ]);

        $this->clientA = Client::create(['name' => 'Cliente Alpha', 'is_active' => true]);
        $this->clientB = Client::create(['name' => 'Cliente Beta', 'is_active' => true]);
    }

    private function evaluateCondition(array $condition, array $demandAttributes = [], array $customValues = []): string
    {
        $demand = Demand::factory()->create($demandAttributes + [
            'entity_id' => $this->entity->id,
            'process_status_id' => $this->statusNew->id,
            'client_id' => $this->clientA->id,
            'requested_by' => $this->requester->id,
            'assigned_to' => $this->assignee->id,
            'created_by' => $this->requester->id,
            'status' => DemandStatusEnum::ACTIVE,
            'priority' => DemandPriorityEnum::MEDIUM,
        ]);

        foreach ($customValues as $fieldId => $value) {
            DemandFieldValue::create([
                'demand_id' => $demand->id,
                'custom_field_id' => $fieldId,
                'value' => $value,
            ]);
        }

        StatusTransition::where('entity_id', $this->entity->id)->delete();

        $transition = StatusTransition::factory()->create([
            'entity_id' => $this->entity->id,
            'from_status_id' => $this->statusNew->id,
            'to_status_id' => $this->statusConditional->id,
            'default_to_status_id' => $this->defaultStatus->id,
        ]);

        $conditions = isset($condition['field_id']) ? [$condition] : $condition;

        TransitionRule::create([
            'status_transition_id' => $transition->id,
            'rule_order' => 0,
            'conditions' => $conditions,
            'to_status_id' => $this->matchStatus->id,
        ]);

        return $this->evaluator->resolve($transition, $demand)->toStatusId;
    }

    public function test_avalia_campos_texto_nativos_da_demanda(): void
    {
        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:title', 'operator' => 'contains', 'value' => 'emergência'],
                ['title' => 'Compra de EMERGÊNCIA de servidores']
            )
        );

        $this->assertSame(
            $this->defaultStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:title', 'operator' => 'contains', 'value' => 'emergência'],
                ['title' => 'Compra rotineira']
            )
        );

        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:description', 'operator' => 'empty', 'value' => null],
                ['description' => null]
            )
        );
    }

    public function test_avalia_campos_de_selecao_nativos_da_demanda(): void
    {
        $project = Project::create([
            'client_id' => $this->clientA->id,
            'acronym' => 'ERP',
            'name' => 'Migração ERP',
            'is_active' => true,
        ]);
        $supplier = Supplier::create([
            'name' => 'Fornecedor X',
            'email' => 'x@fornecedor.com',
            'business' => 'TI',
            'description' => 'Desc',
        ]);

        // Cliente (eq e in)
        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:client_id', 'operator' => 'eq', 'value' => $this->clientA->id],
                ['client_id' => $this->clientA->id]
            )
        );
        $this->assertSame(
            $this->defaultStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:client_id', 'operator' => 'eq', 'value' => $this->clientB->id],
                ['client_id' => $this->clientA->id]
            )
        );

        // Projeto, Fornecedor, Demandante, Responsável e Prioridade
        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:project_id', 'operator' => 'eq', 'value' => $project->id],
                ['project_id' => $project->id]
            )
        );
        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:supplier_id', 'operator' => 'eq', 'value' => $supplier->id],
                ['supplier_id' => $supplier->id]
            )
        );
        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:requested_by', 'operator' => 'eq', 'value' => $this->requester->id],
                ['requested_by' => $this->requester->id]
            )
        );
        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:assigned_to', 'operator' => 'eq', 'value' => $this->assignee->id],
                ['assigned_to' => $this->assignee->id]
            )
        );
        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:priority', 'operator' => 'in', 'value' => [DemandPriorityEnum::HIGH->value, DemandPriorityEnum::URGENT->value]],
                ['priority' => DemandPriorityEnum::URGENT]
            )
        );
    }

    public function test_avalia_datas_e_anexos_nativos_da_demanda(): void
    {
        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:sla_due_at', 'operator' => 'lte', 'value' => '2026-12-31'],
                ['sla_due_at' => '2026-12-20 12:00:00']
            )
        );

        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:created_at', 'operator' => 'eq', 'value' => now()->toDateString()]
            )
        );

        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:attachments', 'operator' => 'filled', 'value' => null],
                ['attachments' => ['demand-attachments/orcamento.pdf']]
            )
        );

        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition(
                ['field_id' => 'demand:attachments', 'operator' => 'empty', 'value' => null],
                ['attachments' => []]
            )
        );
    }

    public function test_combina_campo_nativo_da_demanda_com_campo_customizado_na_mesma_regra(): void
    {
        $valorField = CustomField::factory()->create(['name' => 'Valor', 'field_type' => FieldTypeEnum::CURRENCY]);

        $conditions = [
            ['field_id' => 'demand:client_id', 'operator' => 'eq', 'value' => $this->clientA->id],
            ['field_id' => $valorField->id, 'operator' => 'gt', 'value' => '1000'],
        ];

        $this->assertSame(
            $this->matchStatus->id,
            $this->evaluateCondition($conditions, ['client_id' => $this->clientA->id], [$valorField->id => '2500'])
        );

        $this->assertSame(
            $this->defaultStatus->id,
            $this->evaluateCondition($conditions, ['client_id' => $this->clientB->id], [$valorField->id => '2500'])
        );
    }

    public function test_campo_nativo_vazio_em_operador_de_comparacao_exibe_nome_do_campo(): void
    {
        $this->expectException(DemandTransitionException::class);
        $this->expectExceptionMessage('O campo "Fornecedor" precisa estar preenchido para avaliar a transição condicional.');

        $this->evaluateCondition(
            ['field_id' => 'demand:supplier_id', 'operator' => 'eq', 'value' => 'qualquer-id'],
            ['supplier_id' => null]
        );
    }

    public function test_campo_nativo_inexistente_lanca_excecao(): void
    {
        $this->expectException(DemandTransitionException::class);
        $this->expectExceptionMessage('campo que não existe mais');

        $this->evaluateCondition(
            ['field_id' => 'demand:campo_invalido', 'operator' => 'eq', 'value' => 'x']
        );
    }

    public function test_interface_de_transicao_lista_todos_os_campos_da_demanda_e_salva_regra_com_campo_nativo(): void
    {
        $this->actingAs($this->admin);

        // Mesmo sem nenhum campo customizado, os campos da demanda aparecem e podem ser usados
        $component = Livewire::test(StatusTransitionsRelationManager::class, [
            'ownerRecord' => $this->entity,
            'pageClass' => EditCustomEntity::class,
        ]);

        $component
            ->mountTableAction('create')
            ->setTableActionData([
                'from_status_id' => $this->statusNew->id,
                'to_status_id' => $this->statusConditional->id,
                'allowed_role_ids' => ['__requester__'],
                'default_to_status_id' => $this->defaultStatus->id,
                'rules' => [
                    'rule-1' => [
                        'conditions' => [
                            'cond-1' => [
                                'field_id' => 'demand:client_id',
                                'operator' => 'eq',
                            ],
                        ],
                        'to_status_id' => $this->matchStatus->id,
                    ],
                ],
            ])
            ->setTableActionData([
                'rules.rule-1.conditions.cond-1.value_choice' => $this->clientA->id,
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $transition = StatusTransition::where('entity_id', $this->entity->id)->firstOrFail();
        $rule = $transition->rules()->firstOrFail();

        $condition = array_values($rule->conditions)[0];

        $this->assertSame('demand:client_id', $condition['field_id']);
        $this->assertSame('eq', $condition['operator']);
        $this->assertSame($this->clientA->id, $condition['value']);

        // Resumo usa o rótulo do cliente em vez do UUID
        $this->assertSame('Cliente Alpha', DemandRuleFields::formatValue('demand:client_id', $this->clientA->id));

        // Executa transição real pelo DemandTransitionService usando a regra salva pela UI
        $demand = Demand::factory()->create([
            'entity_id' => $this->entity->id,
            'process_status_id' => $this->statusNew->id,
            'client_id' => $this->clientA->id,
            'requested_by' => $this->requester->id,
            'created_by' => $this->requester->id,
            'status' => DemandStatusEnum::ACTIVE,
        ]);

        $resolvedStatus = app(DemandTransitionService::class)->execute($demand, $transition, $this->requester);

        $this->assertSame($this->matchStatus->id, $resolvedStatus->id);
    }

    public function test_interface_de_edicao_hidrata_e_salva_todos_os_tipos_de_valor_sem_perda(): void
    {
        $this->actingAs($this->admin);

        $valorField = CustomField::factory()->create([
            'name' => 'Valor Estimado',
            'field_type' => FieldTypeEnum::CURRENCY,
        ]);
        $this->entity->fields()->attach($valorField->id);

        $transition = StatusTransition::create([
            'entity_id' => $this->entity->id,
            'from_status_id' => $this->statusNew->id,
            'to_status_id' => $this->statusConditional->id,
            'default_to_status_id' => $this->defaultStatus->id,
            'allowed_role_ids' => ['__requester__'],
        ]);

        $rule = $transition->rules()->create([
            'rule_order' => 1,
            'to_status_id' => $this->matchStatus->id,
            'conditions' => [
                ['field_id' => 'demand:client_id', 'operator' => 'eq', 'value' => $this->clientA->id],
                ['field_id' => 'demand:title', 'operator' => 'contains', 'value' => 'Urgente'],
                ['field_id' => 'demand:sla_due_at', 'operator' => 'between', 'value' => ['min' => '2026-01-01', 'max' => '2026-12-31']],
                ['field_id' => 'demand:priority', 'operator' => 'in', 'value' => ['high', 'urgent']],
                ['field_id' => $valorField->id, 'operator' => 'between', 'value' => ['min' => '100', 'max' => '500']],
            ],
        ]);

        $component = Livewire::test(StatusTransitionsRelationManager::class, [
            'ownerRecord' => $this->entity,
            'pageClass' => EditCustomEntity::class,
        ]);

        $component
            ->mountTableAction('edit', $transition)
            ->assertSee('Campos da Demanda')
            ->assertSee('Campos do Processo')
            ->assertSee('Prazo de atendimento')
            ->assertSee('Cliente Alpha')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $rule->refresh();
        $conditions = array_values($rule->conditions);

        $this->assertCount(5, $conditions);
        $this->assertSame($this->clientA->id, $conditions[0]['value']);
        $this->assertSame('Urgente', $conditions[1]['value']);
        $this->assertSame(['min' => '2026-01-01', 'max' => '2026-12-31'], $conditions[2]['value']);
        $this->assertSame(['high', 'urgent'], $conditions[3]['value']);
        $this->assertEquals(['min' => '100', 'max' => '500'], $conditions[4]['value']);
    }
}
