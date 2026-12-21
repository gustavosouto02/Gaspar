<?php

namespace Tests\Feature;

use App\Enums\ProjectStatusEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProjectCommentEditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $author;

    private User $otherUser;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'user_role' => UserRoleEnum::ADMIN,
            'is_active' => true,
        ]);

        $this->author = User::factory()->create([
            'user_role' => UserRoleEnum::GESTOR,
            'is_active' => true,
        ]);

        $this->otherUser = User::factory()->create([
            'user_role' => UserRoleEnum::EXECUTOR,
            'is_active' => true,
        ]);

        $this->client = Client::create([
            'name' => 'Cliente Projeto Comentários',
            'is_active' => true,
        ]);
    }

    private function createProject(array $overrides = []): Project
    {
        $project = Project::create($overrides + [
            'client_id' => $this->client->id,
            'acronym' => 'PRJ',
            'name' => 'Projeto Teste Comentários',
            'description' => 'Descrição do projeto',
            'status' => ProjectStatusEnum::EXECUTION,
            'is_active' => true,
            'contact_name' => $this->author->name,
            'sponsor_name' => $this->author->name,
            'scrum_master_name' => $this->author->name,
            'product_owner_name' => $this->author->name,
            'budget' => 1000,
        ]);

        $project->managers()->attach($this->author->id);

        return $project;
    }

    public function test_autor_pode_editar_comentario_em_projeto_aberto_e_exibe_registro_de_edicao(): void
    {
        $project = $this->createProject();
        $comment = ProjectProgress::create([
            'project_id' => $project->id,
            'user_id' => $this->author->id,
            'content' => 'Andamento original',
        ]);

        $this->actingAs($this->author);

        Livewire::test(ViewProject::class, ['record' => $project->getKey()])
            ->assertSee('Andamento original')
            ->assertSeeHtml("startEditingComment('{$comment->id}')")
            ->assertDontSee('(mensagem editada')
            ->call('startEditingComment', $comment->id)
            ->assertSet('editingCommentId', $comment->id)
            ->assertSet('editingCommentText', 'Andamento original')
            ->set('editingCommentText', 'Andamento revisado')
            ->call('saveEditedComment')
            ->assertSet('editingCommentId', null)
            ->assertSee('Andamento revisado')
            ->assertSee('(mensagem editada em ');

        $comment->refresh();
        $this->assertSame('Andamento revisado', $comment->content);
        $this->assertNotNull($comment->edited_at);

        $log = ActivityLog::where('auditable_type', ProjectProgress::class)
            ->where('auditable_id', $comment->id)
            ->where('event', 'updated')
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($this->author->id, $log->user_id);
        $this->assertSame('Andamento original', $log->old_values['content'] ?? null);
        $this->assertSame('Andamento revisado', $log->new_values['content'] ?? null);
        $this->assertSame((string) $project->number, $log->auditable_number);

        // Também funciona na tela de edição do projeto
        Livewire::test(EditProject::class, ['record' => $project->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', 'Andamento revisado na edição')
            ->call('saveEditedComment')
            ->assertSee('Andamento revisado na edição')
            ->assertSee('(mensagem editada em ');

        $this->assertSame('Andamento revisado na edição', $comment->fresh()->content);
    }

    public function test_salvar_com_texto_inalterado_nao_marca_como_editado(): void
    {
        $project = $this->createProject();
        $comment = ProjectProgress::create([
            'project_id' => $project->id,
            'user_id' => $this->author->id,
            'content' => 'Sem mudanças',
        ]);

        $this->actingAs($this->author);

        Livewire::test(ViewProject::class, ['record' => $project->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', '  Sem mudanças  ')
            ->call('saveEditedComment')
            ->assertSet('editingCommentId', null)
            ->assertDontSee('(mensagem editada');

        $this->assertNull($comment->fresh()->edited_at);
        $this->assertFalse(
            ActivityLog::where('auditable_type', ProjectProgress::class)
                ->where('auditable_id', $comment->id)
                ->where('event', 'updated')
                ->exists()
        );
    }

    public function test_salvar_com_texto_vazio_nao_altera_comentario(): void
    {
        $project = $this->createProject();
        $comment = ProjectProgress::create([
            'project_id' => $project->id,
            'user_id' => $this->author->id,
            'content' => 'Conteúdo protegido',
        ]);

        $this->actingAs($this->author);

        Livewire::test(ViewProject::class, ['record' => $project->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', '   ')
            ->call('saveEditedComment')
            ->assertSet('editingCommentId', $comment->id);

        $comment->refresh();
        $this->assertSame('Conteúdo protegido', $comment->content);
        $this->assertNull($comment->edited_at);
    }

    public function test_outro_usuario_inclusive_admin_nao_pode_editar_comentario_de_terceiro(): void
    {
        $project = $this->createProject();
        $comment = ProjectProgress::create([
            'project_id' => $project->id,
            'user_id' => $this->author->id,
            'content' => 'Comentário exclusivo do autor',
        ]);

        foreach ([$this->otherUser, $this->admin] as $user) {
            $this->actingAs($user);
            $this->assertFalse($comment->canBeEditedBy($user, $project));

            Livewire::test(ViewProject::class, ['record' => $project->getKey()])
                ->assertDontSeeHtml("startEditingComment('{$comment->id}')")
                ->call('startEditingComment', $comment->id)
                ->assertForbidden();
        }

        $comment->refresh();
        $this->assertSame('Comentário exclusivo do autor', $comment->content);
        $this->assertNull($comment->edited_at);
    }

    public static function situacoesFinalizadas(): array
    {
        return [
            'encerrado' => [ProjectStatusEnum::CLOSED],
            'cancelado' => [ProjectStatusEnum::CANCELED],
        ];
    }

    #[DataProvider('situacoesFinalizadas')]
    public function test_nao_permite_editar_comentario_quando_projeto_nao_esta_aberto(ProjectStatusEnum $status): void
    {
        $project = $this->createProject(['status' => $status]);
        $comment = ProjectProgress::create([
            'project_id' => $project->id,
            'user_id' => $this->author->id,
            'content' => 'Comentário imutável',
        ]);

        $this->actingAs($this->author);

        $this->assertFalse($project->isOpen());
        $this->assertFalse($comment->canBeEditedBy($this->author, $project));

        Livewire::test(ViewProject::class, ['record' => $project->getKey()])
            ->assertDontSeeHtml("startEditingComment('{$comment->id}')")
            ->call('startEditingComment', $comment->id)
            ->assertForbidden();

        $comment->refresh();
        $this->assertSame('Comentário imutável', $comment->content);
        $this->assertNull($comment->edited_at);
    }

    public function test_bloqueia_salvamento_se_projeto_for_encerrado_durante_a_edicao(): void
    {
        $project = $this->createProject();
        $comment = ProjectProgress::create([
            'project_id' => $project->id,
            'user_id' => $this->author->id,
            'content' => 'Antes do encerramento',
        ]);

        $this->actingAs($this->author);

        $component = Livewire::test(ViewProject::class, ['record' => $project->getKey()])
            ->call('startEditingComment', $comment->id)
            ->set('editingCommentText', 'Depois do encerramento');

        $project->update(['status' => ProjectStatusEnum::CLOSED]);

        $component->call('saveEditedComment')
            ->assertForbidden();

        $comment->refresh();
        $this->assertSame('Antes do encerramento', $comment->content);
        $this->assertNull($comment->edited_at);
    }

    public function test_nao_permite_editar_comentario_de_outro_projeto(): void
    {
        $projectA = $this->createProject(['acronym' => 'PJA', 'name' => 'Projeto A']);
        $projectB = $this->createProject(['acronym' => 'PJB', 'name' => 'Projeto B']);

        $commentB = ProjectProgress::create([
            'project_id' => $projectB->id,
            'user_id' => $this->author->id,
            'content' => 'Comentário do projeto B',
        ]);

        $this->actingAs($this->author);

        Livewire::test(ViewProject::class, ['record' => $projectA->getKey()])
            ->call('startEditingComment', $commentB->id)
            ->assertNotFound();

        $this->assertSame('Comentário do projeto B', $commentB->fresh()->content);
    }
}
