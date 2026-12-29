<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class StudioTask extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['user_id', 'kind', 'status', 'message', 'input', 'result', 'path'];

    protected $hidden = ['user_id', 'path'];

    protected $appends = ['url'];

    protected function casts(): array
    {
        return ['input' => 'array', 'result' => 'array'];
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path && $this->status === 'ready' ? '/nonu/tasks/'.$this->id.'/image' : null;
    }

    public static function imageFor(User $user, string $id): self
    {
        abort_unless(Str::isUuid($id), 404);

        return self::where('user_id', $user->id)->where('status', 'ready')->whereNotNull('path')->findOrFail($id);
    }
}
