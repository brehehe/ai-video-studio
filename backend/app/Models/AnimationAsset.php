<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AnimationAsset extends Model
{
    use HasUuids;

    protected $fillable = ['asset_key', 'version', 'kind', 'label', 'label_en', 'manifest', 'status'];

    protected function casts(): array
    {
        return ['manifest' => 'array'];
    }
}
