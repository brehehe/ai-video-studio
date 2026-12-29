<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkCast extends Model
{
    use HasUuid7;
    protected $table = 'kk_cast';
    protected $fillable = ['team_id','series_slug','version','role_slug','voice_row_id','model_id','settings','approved','source','fallback','locked_at'];
    protected function casts(): array { return ['settings'=>'array','approved'=>'boolean','locked_at'=>'datetime','version'=>'integer']; }
    public function voice() { return $this->belongsTo(KkVoice::class, 'voice_row_id'); }
}
