<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RenderJob extends Model
{
    use HasUuids;

    protected $fillable = [
        'project_id', 'scene_id', 'scene_order', 'stage', 'target_worker', 'status', 'payload', 'result',
        'result_path', 'worker_id', 'attempts', 'max_attempts', 'error_message', 'lease_until', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array', 'result' => 'array',
            'attempts' => 'integer', 'max_attempts' => 'integer', 'scene_order' => 'integer',
            'lease_until' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(VideoProject::class, 'project_id');
    }
}
