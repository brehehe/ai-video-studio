<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoProject extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id', 'title', 'narrative_raw', 'visual_style', 'status', 'output_mp4_path',
        'stage', 'progress', 'message', 'options', 'settings', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'progress' => 'integer',
            'options' => 'array',
            'settings' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(ProjectScene::class, 'project_id')->orderBy('scene_order');
    }
}
