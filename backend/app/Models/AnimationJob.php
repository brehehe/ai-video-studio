<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnimationJob extends Model
{
    use HasUuids;

    protected $fillable = [
        'project_id', 'revision_id', 'user_id', 'status', 'stage', 'progress', 'frames_total', 'message',
        'warnings', 'error', 'runner', 'options', 'attempts', 'locked_by', 'locked_until', 'started_at',
        'heartbeat_at', 'finished_at', 'timings', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'warnings' => 'array', 'options' => 'array', 'timings' => 'array',
            'progress' => 'integer', 'frames_total' => 'integer', 'attempts' => 'integer',
            'locked_until' => 'datetime', 'started_at' => 'datetime', 'heartbeat_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo { return $this->belongsTo(AnimationProject::class, 'project_id'); }
}
