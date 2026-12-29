<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AnimationKaggleRun extends Model
{
    use HasUuids;

    protected $fillable = ['project_id', 'job_id', 'status', 'kernel', 'started_at', 'finished_at', 'seconds_used', 'error', 'meta'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'meta' => 'array', 'seconds_used' => 'integer'];
    }
}
