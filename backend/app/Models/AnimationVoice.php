<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AnimationVoice extends Model
{
    use HasUuids;

    protected $fillable = ['voice_key', 'engine', 'model', 'label', 'language', 'gender', 'ready', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'ready' => 'boolean'];
    }
}
