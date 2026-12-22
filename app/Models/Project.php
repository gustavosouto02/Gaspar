<?php

namespace App\Models;

use App\Concerns\HasCreator;
use App\Concerns\HasCustomFields;
use App\Concerns\HasSequentialCode;
use App\Concerns\LogsActivity;
use App\Enums\ProjectStatusEnum;
use App\Enums\SatisfactionRatingEnum;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Project extends Model
{
    use HasCreator, HasCustomFields, HasFactory, HasSequentialCode, HasUuids, LogsActivity;

    protected string $sequentialCodePrefix = 'PRJ';

    protected string $sequentialCodeColumn = 'number';

    protected $fillable = [
        'client_id',
        'number',
        'acronym',
        'name',
        'description',
        'is_active',
        'entity_id',
        'status',
        'start_date_forecast',
        'end_date_forecast',
        'end_date',
        'contact_name',
        'sponsor_name',
        'scrum_master_name',
        'product_owner_name',
        'budget',
        'spent',
        'sponsor_rating',
        'sponsor_comment',
        'attachments',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'status' => ProjectStatusEnum::class,
        'start_date_forecast' => 'date',
        'end_date_forecast' => 'date',
        'end_date' => 'date',
        'budget' => 'decimal:2',
        'spent' => 'decimal:2',
        'attachments' => 'array',
        'sponsor_rating' => SatisfactionRatingEnum::class,
    ];

    protected static function booted()
    {
        static::updating(function ($project) {
            // Encerrar exige que todas as demandas do projeto estejam finalizadas.
            if ($project->isDirty('status') && $project->status === ProjectStatusEnum::CLOSED) {
                $openDemandsCount = $project->demands()->whereHas('processStatus', function ($q) {
                    $q->whereNotIn('name', ['Encerrada', 'Encerrado', 'Concluída', 'Concluído', 'Finalizado', 'Quitada', 'Cancelada', 'Avaliada']);
                })->count();

                if ($openDemandsCount > 0) {
                    throw ValidationException::withMessages([
                        'status' => 'Não é possível encerrar o projeto. Existem '.$openDemandsCount.' demandas abertas atreladas a ele.',
                    ]);
                }
            }
        });
    }

    /**
     * Indica se o projeto ainda está aberto (não encerrado nem cancelado).
     */
    public function isOpen(): bool
    {
        return ! ($this->status?->isFinal() ?? false);
    }

    /**
     * Indica se o usuário é um dos gestores do projeto.
     */
    public function isManagedBy(?User $user): bool
    {
        return $user !== null && $this->managers()->whereKey($user->getKey())->exists();
    }

    /**
     * Gestores do projeto (um ou mais): só eles podem editá-lo.
     */
    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_manager', 'project_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * Nome para exibição: a sigla sempre vem antes do nome do projeto.
     */
    public function getDisplayNameAttribute(): string
    {
        return filled($this->acronym) ? $this->acronym.' - '.$this->name : (string) $this->name;
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(CustomEntity::class, 'entity_id');
    }

    public function demands(): HasMany
    {
        return $this->hasMany(Demand::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user');
    }

    public function progresses(): HasMany
    {
        return $this->hasMany(ProjectProgress::class)->latest();
    }
}
