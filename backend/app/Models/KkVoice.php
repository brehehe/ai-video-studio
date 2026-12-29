<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkVoice extends Model
{
    use HasUuid7;
    protected $table = 'kk_voices';
    protected $fillable = ['team_id','pool_id','voice_id','name','attributes','access_status','last_seen'];
    protected function casts(): array { return ['attributes'=>'array','last_seen'=>'datetime']; }
    public function pool() { return $this->belongsTo(KkPool::class, 'pool_id'); }
}
