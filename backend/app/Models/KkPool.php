<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkPool extends Model
{
    use HasUuid7;
    protected $table = 'kk_pools';
    protected $fillable = ['team_id','provider_workspace_id','billing_scope','tier','unit','plan_limit','plan_used','reset_at','sync_at','safety_floor','status','meta'];
    protected function casts(): array { return ['plan_limit'=>'float','plan_used'=>'float','safety_floor'=>'float','reset_at'=>'datetime','sync_at'=>'datetime','meta'=>'array']; }
    public function keys() { return $this->hasMany(KkKey::class, 'pool_id'); }
    public function snapshots() { return $this->hasMany(KkSnapshot::class, 'pool_id'); }
    public function voices() { return $this->hasMany(KkVoice::class, 'pool_id'); }
}
