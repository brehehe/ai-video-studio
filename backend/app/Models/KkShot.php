<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkShot extends Model
{
    use HasUuid7;
    protected $table = 'kk_shots';
    protected $fillable = ['team_id','revision_id','seq','shot','frame_start','frame_end','status'];
    protected function casts(): array { return ['shot'=>'array','frame_start'=>'integer','frame_end'=>'integer']; }
    public function revision() { return $this->belongsTo(KkRevision::class, 'revision_id'); }
}
