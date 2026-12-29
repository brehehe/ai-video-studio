<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkSegment extends Model
{
    use HasUuid7;
    protected $table = 'kk_segments';
    protected $fillable = ['team_id','revision_id','seq','source_start','source_end','raw_text','spoken_text','display_text','type','speaker','voice_snapshot','sample_start','sample_end','cache_key','status','alignment','audio_path','cost_estimate','cost_actual','cache_hit'];
    protected function casts(): array { return ['voice_snapshot'=>'array','alignment'=>'array','cost_estimate'=>'float','cost_actual'=>'float','cache_hit'=>'boolean','seq'=>'integer','source_start'=>'integer','source_end'=>'integer','sample_start'=>'integer','sample_end'=>'integer']; }
    public function revision() { return $this->belongsTo(KkRevision::class, 'revision_id'); }
}
