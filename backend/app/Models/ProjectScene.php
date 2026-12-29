<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProjectScene extends Model
{
    use HasUuids;

    protected $fillable = [
        'project_id', 'scene_order', 'narration_text', 'illustration_image_path',
        'parsed_scene_prompt', 'duration_sec',
    ];

    protected function casts(): array
    {
        return [
            'parsed_scene_prompt' => 'array',
            'duration_sec' => 'float',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(VideoProject::class, 'project_id');
    }

    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'scene_characters', 'scene_id', 'character_id')
            ->withPivot('action_emotion')->withTimestamps();
    }
}
