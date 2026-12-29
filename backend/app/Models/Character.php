<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Character extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id', 'name', 'age', 'gender', 'style_type', 'is_saved', 'asset_path',
        'voice_profile_id', 'prompt_dna', 'description', 'aliases', 'appearance',
    ];

    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'is_saved' => 'boolean',
            'aliases' => 'array',
            'appearance' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scenes(): BelongsToMany
    {
        return $this->belongsToMany(ProjectScene::class, 'scene_characters', 'character_id', 'scene_id')
            ->withPivot('action_emotion')->withTimestamps();
    }
}
