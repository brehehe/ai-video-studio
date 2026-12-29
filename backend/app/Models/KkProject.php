<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class KkProject extends Model
{
    use HasUuid7, SoftDeletes;
    protected $table = 'kk_projects';
    protected $fillable = ['team_id','owner_id','title','latest_revision_id'];
    public function revisions() { return $this->hasMany(KkRevision::class, 'project_id'); }
    public function latestRevision() { return $this->belongsTo(KkRevision::class, 'latest_revision_id'); }
    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
}
