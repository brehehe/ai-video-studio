<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkRequest extends Model
{
    use HasUuid7;
    protected $table = 'kk_requests';
    protected $fillable = ['team_id','reservation_id','attempt','trace_id','provider_request_id','body_hash','status','error_code','retry_at'];
    protected function casts(): array { return ['retry_at'=>'datetime','attempt'=>'integer']; }
}
