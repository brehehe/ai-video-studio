<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AnimationSegment extends Model
{
    use HasUuids;

    protected $fillable = ['project_id', 'revision_id', 'shot_key', 'kind', 'cache_key', 'path', 'frames', 'duration_ms', 'status', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'frames' => 'integer', 'duration_ms' => 'integer'];
    }
}
