<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkEvent extends Model
{
    use HasUuid7;
    protected $table = 'kk_events';
    public $timestamps = false;
    protected $fillable = ['team_id','revision_id','actor_id','stage','progress','safe_fields','created_at'];
    protected function casts(): array { return ['safe_fields'=>'array','created_at'=>'datetime','progress'=>'integer']; }
}
