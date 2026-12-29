<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkRevision extends Model
{
    use HasUuid7;
    protected $table = 'kk_revisions';
    protected $fillable = ['team_id','project_id','revision_no','title','narrative','profile','cast_version','catalog_id','manifest_hash','hash_input','status','progress','stage_message','error_code','error_message','idempotency_key','started_at','finished_at'];
    protected function casts(): array { return ['profile'=>'array','cast_version'=>'integer','revision_no'=>'integer','progress'=>'integer','started_at'=>'datetime','finished_at'=>'datetime']; }
    public function project() { return $this->belongsTo(KkProject::class, 'project_id'); }
    public function segments() { return $this->hasMany(KkSegment::class, 'revision_id')->orderBy('seq'); }
    public function shots() { return $this->hasMany(KkShot::class, 'revision_id')->orderBy('seq'); }
    public function artifacts() { return $this->hasMany(KkArtifact::class, 'revision_id'); }
    public function events() { return $this->hasMany(KkEvent::class, 'revision_id')->orderBy('created_at'); }
}
