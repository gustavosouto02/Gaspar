<?php

namespace App\Models;

use App\Concerns\HasCreator;
use App\Concerns\HasSequentialCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomRecordType extends Model
{
    use HasCreator, HasFactory, HasSequentialCode, HasUuids;

    protected string $sequentialCodePrefix = 'TPC';

    protected string $sequentialCodeColumn = 'code';

    protected $fillable = [
        'code',
        'name',
        'slug',
        'is_active',
        'model_class',
        'is_system',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_system' => 'boolean',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /**
     * Gestores do cadastro (um ou mais; valem para todos os registros do cadastro)
     */
    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'custom_record_type_manager', 'custom_record_type_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * O cadastro de sistema "Projetos" não tem gestores próprios: cada projeto tem os seus.
     */
    public function isProjectType(): bool
    {
        return $this->model_class === Project::class;
    }

    /**
     * Gestores exibidos na lista de cadastros. Para "Projetos", é a união dos gestores
     * de todos os projetos (somente leitura); nos demais, os gestores do próprio cadastro.
     */
    public function displayManagers(): Collection
    {
        if ($this->isProjectType()) {
            return User::query()
                ->whereIn('id', DB::table('project_manager')->select('user_id'))
                ->orderBy('name')
                ->get();
        }

        return $this->managers;
    }

    public function fields(): BelongsToMany
    {
        return $this->belongsToMany(CustomField::class, 'custom_record_type_custom_field', 'custom_record_type_id', 'custom_field_id')
                    ->withPivot('field_order')
                    ->orderByPivot('field_order')
                    ->withTimestamps();
    }
}
