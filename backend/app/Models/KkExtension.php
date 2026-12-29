<?php

namespace App\Models;

use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;

class KkExtension extends Model
{
    use HasUuid7;

    protected $table = 'kk_extensions';
    protected $fillable = ['team_id', 'family', 'state', 'slug', 'private_path', 'format', 'bytes', 'checksum', 'meta'];
    protected function casts(): array
    {
        return ['meta' => 'array', 'bytes' => 'integer'];
    }
}
