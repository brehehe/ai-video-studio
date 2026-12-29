<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class Team extends Model
{
    use HasUuid7;
    protected $fillable = ['name', 'slug'];
    public function members() { return $this->hasMany(TeamMember::class); }
    public function users() { return $this->belongsToMany(User::class, 'team_members')->withPivot('role'); }
}
