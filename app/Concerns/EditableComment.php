<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Comportamento comum de comentários editáveis (demandas e projetos):
 * marca `edited_at` ao alterar o texto e restringe edição ao autor
 * enquanto o registro-pai estiver aberto.
 */
trait EditableComment
{
    public static function bootEditableComment(): void
    {
        static::updating(function (Model $model) {
            if ($model->isDirty($model->commentTextAttribute())) {
                $model->edited_at = now();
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
