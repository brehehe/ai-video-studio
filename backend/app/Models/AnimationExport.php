<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnimationExport extends Model
{
    use HasUuids;

    protected $fillable = ['project_id', 'revision_id', 'job_id', 'kind', 'path', 'disk', 'mime', 'bytes', 'sha256', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'bytes' => 'integer'];
    }

    public function project(): BelongsTo { return $this->belongsTo(AnimationProject::class, 'project_id'); }
}
