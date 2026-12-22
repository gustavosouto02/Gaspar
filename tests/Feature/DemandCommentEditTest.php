<?php

namespace Tests\Feature;

use App\Enums\DemandStatusEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\DemandResource\Pages\EditDemand;
use App\Filament\Resources\DemandResource\Pages\ViewDemand;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\CustomEntity;
use App\Models\Demand;
use App\Models\DemandComment;
use App\Models\ProcessStatus;
use App\Models\StatusTransition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemandCommentEditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $author;

    private User $otherUser;

    private CustomEntity $entity;

    private Client $client;

    private ProcessStatus $statusNew;

    private ProcessStatus $statusClosed;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->admin = User::factory()->create([
            'user_role' => UserRoleEnum::ADMIN,
            'is_active' => true,
        ]);

        $this->author = User::factory()->create([
            'user_role' => UserRoleEnum::EXECUTOR,
            'is_active' => true,
        ]);

        $this->otherUser = User::factory()->create([
            'user_role' => UserRoleEnum::EXECUTOR,
            'is_active' => true,
        ]);

        $this->entity = CustomEntity::create([
            'name' => 'Processo Comentários',
            'description' => 'Processo de teste para edição de comentários',
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $this->client = Client::create([
            'name' => 'Cliente Comentários',
            'is_active' => true,
        ]);

        $this->statusNew = ProcessStatus::findBySystemKey('new');
        $this->statusClosed = ProcessStatus::findBySystemKey('closed');

        $nextStatus = ProcessStatus::factory()->create(['created_by' => $this->admin->id]);
        StatusTransition::create([
            'entity_id' => $this->entity->id,
            'from_status_id' => $this->statusNew->id,
            'to_status_id' => $nextStatus->id,
            'allowed_role_ids' => ['__requester__'],
            'display_order' => 1,
        ]);
    }

    private function createDemand(array $overrides = []): Demand
    {
        return Demand::factory()->create($overrides + [
            'entity_id' => $this->entity->id,
            'client_id' => $this->client->id,
            'process_status_id' => $this->statusNew->id,
            'requested_by' => $this->author->id,
            'created_by' => $this->author->id,
            'status' => DemandStatusEnum::ACTIVE,
            'parent_demand_id' => null,
        ]);
    }

    public function test_autor_pode_editar_comentario_em_demanda_aberta_e_exibe_registro_de_edicao(): void
    {
        $demand = $this->createDemand();
        $comment = DemandComment::create([
            'demand_id' => $demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Comentário original',
        ]);

        $this->actingAs($this->author);

        Livewire::test(ViewDemand::class, ['record' => $demand->getKey()])
            ->assertSee('Comentário original')
            ->assertSeeHtml("startEditingComment('{$comment->id}')")
            ->assertDontSee('(mensagem editada')
            ->call('startEditingComment', $comment->id)
            ->assertSet('editingCommentId', $comment->id)
            ->assertSet('editingCommentText', 'Comentário original')
            ->set('editingCommentText', 'Comentário revisado')
            ->call('saveEditedComment')
            ->assertSet('editingCommentId', null)
            ->assertSee('Comentário revisado')
            ->assertSee('(mensagem editada em ');

        $comment->refresh();
        $this->assertSame('Comentário revisado', $comment->comment);
        $this->assertNotNull($comment->edited_at);

        $log = ActivityLog::where('auditable_type', DemandComment::class)
            ->where('auditable_id', $comment->id)
            ->where('event', 'updated')
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($this->author->id, $log->user_id);
        $this->assertSame('Comentário original', $log->old_values['comment'] ?? null);
        $this->assertSame('Comentário revisado', $log->new_values['comment'] ?? null);

        // Também funciona na tela de edição da demanda
        Livewire::test(EditDemand::class, ['record' => $demand->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', 'Comentário revisado pela edição')
            ->call('saveEditedComment')
            ->assertSee('Comentário revisado pela edição')
            ->assertSee('(mensagem editada em ');

        $this->assertSame('Comentário revisado pela edição', $comment->fresh()->comment);

        // edited_at não pode ser apagado via mass-assignment
        $comment->refresh();
        $editedAt = $comment->edited_at;
        $comment->update(['edited_at' => null]);
        $this->assertTrue($comment->fresh()->edited_at->equalTo($editedAt));
    }

    public function test_salvar_com_texto_inalterado_nao_marca_como_editado(): void
    {
        $demand = $this->createDemand();
        $comment = DemandComment::create([
            'demand_id' => $demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Texto sem mudança',
        ]);

        $this->actingAs($this->author);

        Livewire::test(ViewDemand::class, ['record' => $demand->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', '  Texto sem mudança  ')
            ->call('saveEditedComment')
            ->assertSet('editingCommentId', null)
            ->assertDontSee('(mensagem editada');

        $this->assertNull($comment->fresh()->edited_at);
        $this->assertFalse(
            ActivityLog::where('auditable_type', DemandComment::class)
                ->where('auditable_id', $comment->id)
                ->where('event', 'updated')
                ->exists()
        );
    }

    public function test_salvar_com_texto_vazio_nao_altera_comentario(): void
    {
        $demand = $this->createDemand();
        $comment = DemandComment::create([
            'demand_id' => $demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Texto protegido',
        ]);

        $this->actingAs($this->author);

        Livewire::test(ViewDemand::class, ['record' => $demand->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', '   ')
            ->call('saveEditedComment')
            ->assertSet('editingCommentId', $comment->id);

        $comment->refresh();
        $this->assertSame('Texto protegido', $comment->comment);
        $this->assertNull($comment->edited_at);
    }

    public function test_outro_usuario_inclusive_admin_nao_pode_editar_comentario_de_terceiro(): void
    {
        $demand = $this->createDemand();
        $comment = DemandComment::create([
            'demand_id' => $demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Comentário exclusivo do autor',
        ]);

        foreach ([$this->otherUser, $this->admin] as $user) {
            $this->actingAs($user);
            $this->assertFalse($comment->canBeEditedBy($user, $demand));

            Livewire::test(ViewDemand::class, ['record' => $demand->getKey()])
                ->assertDontSeeHtml("startEditingComment('{$comment->id}')")
                ->call('startEditingComment', $comment->id)
                ->assertForbidden();
        }

        $comment->refresh();
        $this->assertSame('Comentário exclusivo do autor', $comment->comment);
        $this->assertNull($comment->edited_at);
    }

    public static function estadosFinalizados(): array
    {
        return [
            'encerrada' => [DemandStatusEnum::CLOSED, 'closed'],
            'cancelada' => [DemandStatusEnum::CANCELED, 'canceled'],
            'avaliada' => [DemandStatusEnum::EVALUATED, 'evaluated'],
            'concluida' => [DemandStatusEnum::COMPLETED, 'new'],
        ];
    }

    #[DataProvider('estadosFinalizados')]
    public function test_nao_permite_editar_comentario_quando_demanda_nao_esta_aberta(
        DemandStatusEnum $status,
        string $systemKey,
    ): void {
        $demand = $this->createDemand([
            'status' => $status,
            'process_status_id' => ProcessStatus::findBySystemKey($systemKey)->id,
        ]);

        $comment = DemandComment::create([
            'demand_id' => $demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Comentário imutável',
        ]);

        $this->actingAs($this->author);

        $this->assertFalse($demand->isOpen());
        $this->assertFalse($comment->canBeEditedBy($this->author, $demand));

        Livewire::test(ViewDemand::class, ['record' => $demand->getKey()])
            ->assertDontSeeHtml("startEditingComment('{$comment->id}')")
            ->call('startEditingComment', $comment->id)
            ->assertForbidden();

        $comment->refresh();
        $this->assertSame('Comentário imutável', $comment->comment);
        $this->assertNull($comment->edited_at);
    }

    public function test_bloqueia_salvamento_se_demanda_for_encerrada_durante_a_edicao(): void
    {
        $demand = $this->createDemand();
        $comment = DemandComment::create([
            'demand_id' => $demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Comentário antes do encerramento',
        ]);

        $this->actingAs($this->author);

        $component = Livewire::test(ViewDemand::class, ['record' => $demand->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', 'Tentativa após encerramento');

        // Demanda é encerrada enquanto o autor estava editando
        $demand->update([
            'status' => DemandStatusEnum::CLOSED,
            'process_status_id' => $this->statusClosed->id,
        ]);

        $component->call('saveEditedComment')
            ->assertForbidden();

        $comment->refresh();
        $this->assertSame('Comentário antes do encerramento', $comment->comment);
        $this->assertNull($comment->edited_at);
    }

    public function test_nao_permite_editar_comentario_de_outra_demanda(): void
    {
        $demandA = $this->createDemand(['title' => 'Demanda A']);
        $demandB = $this->createDemand(['title' => 'Demanda B']);

        $commentB = DemandComment::create([
            'demand_id' => $demandB->id,
            'user_id' => $this->author->id,
            'comment' => 'Comentário da demanda B',
        ]);

        $this->actingAs($this->author);

        Livewire::test(ViewDemand::class, ['record' => $demandA->getKey()])
            ->call('startEditingComment', $commentB->id)
            ->assertNotFound();

        $this->assertSame('Comentário da demanda B', $commentB->fresh()->comment);
    }

    public function test_autor_pode_editar_comentario_em_demanda_em_rascunho(): void
    {
        $demand = $this->createDemand([
            'status' => DemandStatusEnum::DRAFT,
        ]);

        $comment = DemandComment::create([
            'demand_id' => $demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Rascunho inicial',
        ]);

        $this->actingAs($this->author);

        Livewire::test(EditDemand::class, ['record' => $demand->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', 'Rascunho atualizado')
            ->call('saveEditedComment')
            ->assertSee('Rascunho atualizado')
            ->assertSee('(mensagem editada em ');

        $this->assertTrue($comment->fresh()->isEdited());
    }

    public function test_relatorio_pdf_exibe_indicador_de_mensagem_editada(): void
    {
        $demand = $this->createDemand();
        $editedComment = DemandComment::create([
            'demand_id' => $demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Original',
        ]);
        $editedComment->update(['comment' => 'Editado para PDF']);

        $demand->load([
            'entity.macroprocess',
            'processStatus',
            'client',
            'project',
            'requester',
            'assignee',
            'creator',
            'children.processStatus',
            'children.assignee',
            'comments.user',
            'fieldValues.customField',
        ]);

        $html = view('pdf.demand-report', [
            'demand' => $demand,
            'transitionsHistory' => collect(),
            'canViewMoney' => false,
        ])->render();

        $this->assertStringContainsString('Editado para PDF', $html);
        $this->assertStringContainsString('(mensagem editada em ', $html);
    }
}
