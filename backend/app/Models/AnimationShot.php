<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnimationShot extends Model
{
    use HasUuids;

    protected $fillable = ['project_id', 'revision_id', 'shot_key', 'position', 'data', 'duration_ms', 'dirty'];

    protected function casts(): array
    {
        return ['data' => 'array', 'position' => 'integer', 'duration_ms' => 'integer', 'dirty' => 'boolean'];
    }

    public function revision(): BelongsTo { return $this->belongsTo(AnimationRevision::class, 'revision_id'); }
}
