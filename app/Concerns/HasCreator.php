<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registra automaticamente o usuário autenticado como criador (`created_by`)
 * no momento da criação e impede qualquer alteração posterior do valor.
 */
trait HasCreator
{
    public static function bootHasCreator(): void
    {
        static::creating(function (Model $model) {
            if (auth()->check()) {
                $model->created_by = auth()->id();
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('created_by')) {
                $model->created_by = $model->getOriginal('created_by');
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function creatorName(): string
    {
        return $this->creator?->name ?? 'Sistema';
    }
}
