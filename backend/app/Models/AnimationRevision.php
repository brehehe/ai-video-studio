<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnimationRevision extends Model
{
    use HasUuids;

    protected $fillable = ['project_id', 'parent_id', 'version', 'kind', 'plan', 'meta', 'sha256', 'status'];

    protected function casts(): array
    {
        return ['plan' => 'array', 'meta' => 'array', 'version' => 'integer'];
    }

    public function project(): BelongsTo { return $this->belongsTo(AnimationProject::class, 'project_id'); }

    public function shots(): HasMany { return $this->hasMany(AnimationShot::class, 'revision_id')->orderBy('position'); }
}
