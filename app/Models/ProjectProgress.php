<?php

namespace App\Models;

use App\Concerns\EditableComment;
use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ProjectProgress extends Model
{
    use EditableComment, HasFactory, HasUuids, LogsActivity;

    protected $table = 'project_progress';

    protected $fillable = [
        'project_id',
        'user_id',
        'content',
    ];

    protected $casts = [
        'edited_at' => 'datetime',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function commentTextAttribute(): string
    {
        return 'content';
    }

    protected function commentOwner(): ?Model
    {
        return $this->project;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
