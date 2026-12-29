<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnimationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['project_id', 'job_id', 'stage', 'level', 'message', 'data', 'created_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }
}
