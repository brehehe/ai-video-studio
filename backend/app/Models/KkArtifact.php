<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkArtifact extends Model
{
    use HasUuid7;
    protected $table = 'kk_artifacts';
    protected $fillable = ['team_id','revision_id','kind','private_path','checksum','bytes','expires_at','metadata'];
    protected function casts(): array { return ['metadata'=>'array','expires_at'=>'datetime','bytes'=>'integer']; }
    public function revision() { return $this->belongsTo(KkRevision::class, 'revision_id'); }
}
