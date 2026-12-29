<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkReservation extends Model
{
    use HasUuid7;
    protected $table = 'kk_reservations';
    protected $fillable = ['team_id','pool_id','key_id','revision_id','segment_id','operation_id','purpose','period_id','estimated','actual','unit','state','reflected_at'];
    protected function casts(): array { return ['estimated'=>'float','actual'=>'float','reflected_at'=>'datetime']; }
    public function pool() { return $this->belongsTo(KkPool::class, 'pool_id'); }
    public function key() { return $this->belongsTo(KkKey::class, 'key_id'); }
}
