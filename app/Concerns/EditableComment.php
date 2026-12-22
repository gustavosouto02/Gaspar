<?php

namespace App\Concerns;

use App\Models\User;
use App\Services\CommentMentions;
use Illuminate\Database\Eloquent\Model;

/**
 * Comportamento comum de comentários editáveis (demandas e projetos):
 * marca `edited_at` ao alterar o texto, restringe edição ao autor
 * enquanto o registro-pai estiver aberto e notifica usuários mencionados.
 */
trait EditableComment
{
    public static function bootEditableComment(): void
    {
        static::created(function (Model $model) {
            if ($owner = $model->commentOwner()) {
                CommentMentions::notify($model, $owner);
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty($model->commentTextAttribute())) {
                $model->edited_at = now();
            }
        });

        static::updated(function (Model $model) {
            $attr = $model->commentTextAttribute();
            if ($model->wasChanged($attr) && ($owner = $model->commentOwner())) {
                CommentMentions::notify($model, $owner, (string) $model->getOriginal($attr));
            }
        });
    }

    public function commentTextAttribute(): string
    {
        return 'comment';
    }

    public function commentText(): string
    {
        return (string) $this->getAttribute($this->commentTextAttribute());
    }

    /** Indica se o comentário foi editado após a criação */
    public function isEdited(): bool
    {
        return $this->edited_at !== null;
    }

    /**
     * Somente o autor pode editar o comentário e apenas enquanto o registro-pai
     * estiver aberto. A regra de autoria vale inclusive para ADMIN.
     */
    public function canBeEditedBy(?User $user, ?Model $owner = null): bool
    {
        if (! $user) {
            return false;
        }

        if ((string) $this->user_id !== (string) $user->id) {
            return false;
        }

        $owner ??= $this->commentOwner();

        return $owner !== null && method_exists($owner, 'isOpen') && $owner->isOpen();
    }

    abstract protected function commentOwner(): ?Model;
}
