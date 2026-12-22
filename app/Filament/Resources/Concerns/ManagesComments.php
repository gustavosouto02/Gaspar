<?php

namespace App\Filament\Resources\Concerns;

use App\Models\Demand;
use App\Models\Project;
use App\Services\CommentMentions;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

trait ManagesComments
{
    public string $new_treatment = '';

    #[Locked]
    public ?string $editingCommentId = null;

    public string $editingCommentText = '';

    public function addTreatment(): void
    {
        $text = trim($this->new_treatment);
        if ($text === '') {
            return;
        }

        $relation = $this->commentRelation($this->record);
        $textAttribute = $relation->getRelated()->commentTextAttribute();

        $relation->create([
            'user_id' => auth()->id(),
            $textAttribute => $text,
        ]);

        $this->new_treatment = '';

        Notification::make()
            ->title('Comentário registrado com sucesso!')
            ->success()
            ->send();
    }

    public function timelineComments(): Collection
    {
        if (! $this->record) {
            return collect();
        }

        return $this->commentRelation($this->record)
            ->with('user.processRole')
            ->latest('id')
            ->get();
    }

    public function mentionableUsers(): Collection
    {
        if (! $this->record) {
            return collect();
        }

        return CommentMentions::participants($this->record);
    }

    public function startEditingComment(string $commentId): void
    {
        $comment = $this->findEditableComment($commentId);

        $this->editingCommentId = (string) $comment->getKey();
        $this->editingCommentText = $comment->commentText();
    }

    public function cancelEditingComment(): void
    {
        $this->editingCommentId = null;
        $this->editingCommentText = '';
    }

    public function saveEditedComment(): void
    {
        if (! $this->editingCommentId) {
            return;
        }

        $comment = $this->findEditableComment($this->editingCommentId);
        $newText = trim($this->editingCommentText);

        if ($newText === '') {
            Notification::make()
                ->title('O comentário não pode ficar vazio.')
                ->warning()
                ->send();

            return;
        }

        if ($newText === trim($comment->commentText())) {
            $this->cancelEditingComment();

            return;
        }

        $comment->update([
            $comment->commentTextAttribute() => $newText,
        ]);

        $this->cancelEditingComment();

        Notification::make()
            ->title('Comentário editado com sucesso!')
            ->success()
            ->send();
    }

    /**
     * Garante no servidor que o comentário pertence ao registro atual,
     * foi criado pelo usuário autenticado e o registro ainda está aberto.
     */
    private function findEditableComment(string $commentId): Model
    {
        $owner = $this->freshCommentOwner();
        $comment = $owner ? $this->commentRelation($owner)->whereKey($commentId)->first() : null;

        abort_if(! $comment, 404, 'Comentário não encontrado.');

        abort_unless(
            (string) $comment->user_id === (string) auth()->id(),
            403,
            'Apenas o autor do comentário pode editá-lo.',
        );

        abort_unless(
            $owner->isOpen(),
            403,
            $this->closedCommentOwnerMessage($owner),
        );

        return $comment;
    }

    private function freshCommentOwner(): ?Model
    {
        if ($this->record instanceof Demand) {
            return $this->record->fresh(['processStatus']);
        }

        return $this->record?->fresh();
    }

    private function commentRelation(Model $owner): HasMany
    {
        return match (true) {
            $owner instanceof Demand => $owner->comments(),
            $owner instanceof Project => $owner->progresses(),
            default => throw new \LogicException('Modelo não suportado para comentários: '.$owner::class),
        };
    }

    private function closedCommentOwnerMessage(Model $owner): string
    {
        return match (true) {
            $owner instanceof Project => 'Só é possível editar comentários enquanto o projeto estiver aberto.',
            default => 'Só é possível editar comentários enquanto a demanda estiver aberta.',
        };
    }
}
