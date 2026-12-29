<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class AnimationProject extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'user_id', 'title', 'prompt', 'options', 'status', 'message', 'active_revision_id',
        'active_job_id', 'idempotency_key', 'settings', 'prompt_hash',
    ];

    protected function casts(): array
    {
        return ['options' => 'array', 'settings' => 'array'];
    }

    public function revisions(): HasMany { return $this->hasMany(AnimationRevision::class, 'project_id'); }

    public function shots(): HasMany { return $this->hasMany(AnimationShot::class, 'project_id'); }

    public function jobs(): HasMany { return $this->hasMany(AnimationJob::class, 'project_id'); }

    public function exports(): HasMany { return $this->hasMany(AnimationExport::class, 'project_id'); }

    public function events(): HasMany { return $this->hasMany(AnimationEvent::class, 'project_id'); }

    public function activeRevision(): HasOne { return $this->hasOne(AnimationRevision::class, 'id', 'active_revision_id'); }

    public function activeJob(): HasOne { return $this->hasOne(AnimationJob::class, 'id', 'active_job_id'); }
}
