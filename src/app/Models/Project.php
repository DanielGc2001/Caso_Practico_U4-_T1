<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'tenant_id'])]
class Project extends Model
{
    use BelongsToTenant;

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
