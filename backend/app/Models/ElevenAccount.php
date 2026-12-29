<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Hidden(['api_key', 'workspace', 'user_id'])]
class ElevenAccount extends Model
{
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'enabled' => 'boolean',
            'voices' => 'array',
            'reset_at' => 'datetime',
            'checked_at' => 'datetime',
            'credits' => 'integer',
            'remaining' => 'integer',
        ];
    }
}
