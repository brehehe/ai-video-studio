<?php

namespace App\Models;

use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, HasUuid7, Notifiable;

    protected $fillable = ['name', 'email', 'password'];
    protected $hidden = ['password', 'remember_token'];
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function teams()
    {
        return $this->belongsToMany(Team::class, 'team_members')->withPivot('role')->withTimestamps();
    }

    public function memberships()
    {
        return $this->hasMany(TeamMember::class);
    }

    public function currentTeam(): ?Team
    {
        return $this->teams()->first();
    }

    public function currentRole(): string
    {
        return (string) ($this->memberships()->first()?->role ?? 'viewer');
    }

    public function isAdmin(): bool
    {
        return in_array($this->currentRole(), ['owner', 'admin'], true);
    }
}
