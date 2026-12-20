<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'is_done', 'project_id', 'user_id', 'tenant_id'])]
class Task extends Model
{
    use BelongsToTenant;

    /**
     * Sin contexto de tenant (seeders, consola), la tarea hereda
     * el tenant de su proyecto.
     */
    protected static function booted(): void
    {
        static::creating(function (Task $task): void {
            $task->tenant_id ??= $task->project?->tenant_id;
        });
    }

    protected function casts(): array
    {
        return [
            'is_done' => 'boolean',
        ];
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
