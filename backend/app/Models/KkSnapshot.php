<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkSnapshot extends Model
{
    use HasUuid7;
    protected $table = 'kk_snapshots';
    protected $fillable = ['team_id','pool_id','key_id','observed_at','scope','unit','source','limit_kind','observed_limit','observed_usage','reset_at','period_id','sanitized'];
    protected function casts(): array { return ['observed_at'=>'datetime','reset_at'=>'datetime','observed_limit'=>'float','observed_usage'=>'float','sanitized'=>'array']; }
}
