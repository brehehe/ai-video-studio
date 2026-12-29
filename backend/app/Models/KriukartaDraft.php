<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KriukartaDraft extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id', 'title', 'concept', 'logline', 'duration_sec', 'ratio', 'caption', 'title_mode',
        'cast_ids', 'scenes', 'status', 'error', 'assembled_project_id',
    ];

    protected function casts(): array
    {
        return [
            'cast_ids' => 'array',
            'scenes' => 'array',
            'duration_sec' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
