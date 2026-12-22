<?php

namespace Tests\Feature;

use App\Enums\DemandStatusEnum;
use App\Enums\ProjectStatusEnum;
use App\Enums\UserRoleEnum;
use App\Filament\Resources\DemandResource\Pages\ViewDemand;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Models\Client;
use App\Models\CustomEntity;
use App\Models\Demand;
use App\Models\DemandComment;
use App\Models\Macroprocess;
use App\Models\ProcessMember;
use App\Models\ProcessRole;
use App\Models\ProcessStatus;
use App\Models\Project;
use App\Models\ProjectProgress;
use App\Models\User;
use App\Notifications\CommentMentionNotification;
use App\Notifications\DemandActivityNotification;
use App\Services\CommentMentions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class CommentMentionsTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private User $member;

    private User $manager;

    private User $macroManager;

    private User $outsider;

    private User $inactiveMember;

    private CustomEntity $entity;

    private Client $client;

    private Demand $demand;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->author = User::factory()->create(['name' => 'Carlos Autor', 'user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);
        $this->member = User::factory()->create(['name' => 'Maria Eduarda', 'user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);
        $this->manager = User::factory()->create(['name' => 'Gestor Processo', 'user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);
        $this->macroManager = User::factory()->create(['name' => 'Gestor Macro', 'user_role' => UserRoleEnum::GESTOR, 'is_active' => true]);
        $this->outsider = User::factory()->create(['name' => 'Externo Fora', 'user_role' => UserRoleEnum::EXECUTOR, 'is_active' => true]);
        $this->inactiveMember = User::factory()->create(['name' => 'Membro Inativo', 'user_role' => UserRoleEnum::EXECUTOR, 'is_active' => false]);

        $macro = Macroprocess::create([
            'name' => 'Macro Menções',
            'acronym' => 'MCM',
            'is_active' => true,
            'manager_id' => $this->macroManager->id,
        ]);

        $this->entity = CustomEntity::factory()->create([
            'manager_id' => $this->manager->id,
            'macroprocess_id' => $macro->id,
        ]);

        $role = ProcessRole::factory()->create(['name' => 'Analista']);
        ProcessMember::create(['entity_id' => $this->entity->id, 'user_id' => $this->member->id, 'process_role_id' => $role->id]);
        ProcessMember::create(['entity_id' => $this->entity->id, 'user_id' => $this->inactiveMember->id, 'process_role_id' => $role->id]);

        $this->client = Client::create(['name' => 'Cliente Menções', 'is_active' => true]);

        $this->demand = Demand::factory()->create([
            'entity_id' => $this->entity->id,
            'client_id' => $this->client->id,
            'process_status_id' => ProcessStatus::findBySystemKey('new')->id,
            'requested_by' => $this->author->id,
            'created_by' => $this->author->id,
            'assigned_to' => $this->member->id,
            'status' => DemandStatusEnum::ACTIVE,
        ]);
    }

    public function test_participantes_da_demanda_inclui_apenas_ativos_do_processo_e_exclui_externos(): void
    {
        $ids = CommentMentions::participants($this->demand)->pluck('id')->all();

        $this->assertContains($this->author->id, $ids);
        $this->assertContains($this->member->id, $ids);
        $this->assertContains($this->manager->id, $ids);
        $this->assertContains($this->macroManager->id, $ids);
        $this->assertNotContains($this->outsider->id, $ids);
        $this->assertNotContains($this->inactiveMember->id, $ids);
    }

    public function test_participantes_do_projeto_inclui_gestores_membros_e_equipe_e_exclui_externos(): void
    {
        $sponsor = User::factory()->create(['name' => 'Sponsor Projeto', 'is_active' => true]);
        $projectMember = User::factory()->create(['name' => 'Membro Projeto', 'is_active' => true]);

        $project = Project::create([
            'client_id' => $this->client->id,
            'acronym' => 'PRJM',
            'name' => 'Projeto Menções',
            'is_active' => true,
            'status' => ProjectStatusEnum::EXECUTION,
            'contact_name' => $this->author->name,
            'sponsor_name' => $sponsor->name,
            'scrum_master_name' => $this->author->name,
            'product_owner_name' => $this->author->name,
            'budget' => 1000,
        ]);
        $project->managers()->attach($this->manager->id);
        $project->members()->attach($projectMember->id);

        $ids = CommentMentions::participants($project)->pluck('id')->all();

        $this->assertContains($this->manager->id, $ids);
        $this->assertContains($projectMember->id, $ids);
        $this->assertContains($sponsor->id, $ids);
        $this->assertContains($this->author->id, $ids);
        $this->assertNotContains($this->outsider->id, $ids);
    }

    public function test_mencao_em_comentario_de_demanda_envia_email_e_mantem_notificacao_padrao(): void
    {
        $shortNameUser = User::factory()->create(['name' => 'Maria', 'is_active' => true]);
        $role = ProcessRole::first();
        ProcessMember::create(['entity_id' => $this->entity->id, 'user_id' => $shortNameUser->id, 'process_role_id' => $role->id]);

        $commentText = 'Olá @Maria Eduarda, por favor confira! Repetindo @Maria Eduarda e @Carlos Autor e @Externo Fora.';

        DemandComment::create([
            'demand_id' => $this->demand->id,
            'user_id' => $this->author->id,
            'comment' => $commentText,
        ]);

        // Mencionado (que também é assignee) recebe ambos: menção + notificação padrão de novo relato
        Notification::assertSentToTimes($this->member, CommentMentionNotification::class, 1);
        Notification::assertSentTo($this->member, DemandActivityNotification::class);

        Notification::assertSentTo($this->member, CommentMentionNotification::class, function (CommentMentionNotification $notification) use ($commentText) {
            $mail = $notification->toMail($this->member);
            $lines = implode("\n", $mail->introLines);

            return str_contains($lines, "@Carlos Autor te marcou em um comentário {$commentText}")
                && str_contains($mail->subject, '@Carlos Autor te marcou em um comentário');
        });

        // "Maria" (prefixo de "Maria Eduarda") não é notificada indevidamente
        Notification::assertNotSentTo($shortNameUser, CommentMentionNotification::class);
        // Autor não é notificado por se mencionar
        Notification::assertNotSentTo($this->author, CommentMentionNotification::class);
        // Usuário fora do processo não é notificado
        Notification::assertNotSentTo($this->outsider, CommentMentionNotification::class);
    }

    public function test_mencao_em_comentario_de_projeto_envia_email_com_link_do_projeto(): void
    {
        $project = Project::create([
            'client_id' => $this->client->id,
            'acronym' => 'PRJN',
            'name' => 'Projeto Notificação',
            'is_active' => true,
            'status' => ProjectStatusEnum::EXECUTION,
            'contact_name' => $this->author->name,
            'sponsor_name' => $this->member->name,
            'scrum_master_name' => $this->author->name,
            'product_owner_name' => $this->author->name,
            'budget' => 5000,
        ]);
        $project->managers()->attach($this->manager->id);

        ProjectProgress::create([
            'project_id' => $project->id,
            'user_id' => $this->author->id,
            'content' => 'Alinhado com @Gestor Processo sobre a entrega.',
        ]);

        Notification::assertSentTo($this->manager, CommentMentionNotification::class, function (CommentMentionNotification $notification) {
            $mail = $notification->toMail($this->manager);
            $lines = implode("\n", $mail->introLines);

            return str_contains($lines, '@Carlos Autor te marcou em um comentário Alinhado com @Gestor Processo sobre a entrega.')
                && str_contains($mail->actionUrl, '/projects/');
        });

        Notification::assertNotSentTo($this->outsider, CommentMentionNotification::class);
    }

    public function test_editar_comentario_notifica_apenas_novas_mencoes(): void
    {
        $comment = DemandComment::create([
            'demand_id' => $this->demand->id,
            'user_id' => $this->author->id,
            'comment' => 'Inicial com @Maria Eduarda.',
        ]);

        Notification::assertSentToTimes($this->member, CommentMentionNotification::class, 1);
        Notification::assertNotSentTo($this->manager, CommentMentionNotification::class);

        // Edição mantendo @Maria Eduarda e adicionando @Gestor Processo
        $comment->update([
            'comment' => 'Editado com @Maria Eduarda e @Gestor Processo.',
        ]);

        // @Maria Eduarda não recebe duplicata; @Gestor Processo recebe 1 notificação
        Notification::assertSentToTimes($this->member, CommentMentionNotification::class, 1);
        Notification::assertSentToTimes($this->manager, CommentMentionNotification::class, 1);
    }

    public function test_interface_de_demanda_e_projeto_lista_participantes_e_destaca_mencoes_com_seguranca(): void
    {
        $this->actingAs($this->author);

        $demandScreen = Livewire::test(ViewDemand::class, ['record' => $this->demand->id])
            ->set('new_treatment', '<b>Oi</b> @Maria Eduarda, veja isso!')
            ->call('addTreatment')
            ->assertSuccessful()
            ->assertSeeHtml('&lt;b&gt;Oi&lt;/b&gt;')
            ->assertSeeHtml('>@Maria Eduarda</span>');

        $demandMentionNames = $demandScreen->instance()->mentionableUsers()->pluck('name')->all();
        $this->assertContains('Maria Eduarda', $demandMentionNames);
        $this->assertNotContains('Externo Fora', $demandMentionNames);
        Notification::assertSentTo($this->member, CommentMentionNotification::class);

        $project = Project::create([
            'client_id' => $this->client->id,
            'acronym' => 'PRJU',
            'name' => 'Projeto UI',
            'is_active' => true,
            'status' => ProjectStatusEnum::EXECUTION,
            'contact_name' => $this->author->name,
            'sponsor_name' => $this->member->name,
            'scrum_master_name' => $this->author->name,
            'product_owner_name' => $this->author->name,
            'budget' => 2500,
        ]);
        $project->managers()->attach($this->manager->id);

        $projectScreen = Livewire::test(ViewProject::class, ['record' => $project->id])
            ->set('new_treatment', 'Validar com @Gestor Processo')
            ->call('addTreatment')
            ->assertSuccessful()
            ->assertSeeHtml('>@Gestor Processo</span>');

        $projectMentionNames = $projectScreen->instance()->mentionableUsers()->pluck('name')->all();
        $this->assertContains('Gestor Processo', $projectMentionNames);
        $this->assertNotContains('Externo Fora', $projectMentionNames);
        Notification::assertSentTo($this->manager, CommentMentionNotification::class);
    }
}
