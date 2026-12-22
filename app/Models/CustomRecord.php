<?php

namespace App\Models;

use App\Concerns\HasCreator;
use App\Concerns\HasSequentialCode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CustomRecord extends Model
{
    use HasCreator, HasFactory, HasSequentialCode, HasUuids, SoftDeletes;

    protected string $sequentialCodePrefix = 'REC';
    protected string $sequentialCodeColumn = 'code';

    protected $fillable = [
        'code',
        'custom_record_type_id',
        'created_by',
        'data_json',
    ];

    /**
     * Valores padrão para atributos.
     */
    protected $attributes = [
        'data_json' => '{}',
    ];

    /**
     * Gerar UUID7 para a chave primária
     */
    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /**
     * Casts de atributos
     */
    protected function casts(): array
    {
        return [
            'data_json' => 'array',
        ];
    }

    public function recordType(): BelongsTo
    {
        return $this->belongsTo(CustomRecordType::class, 'custom_record_type_id');
    }
}
