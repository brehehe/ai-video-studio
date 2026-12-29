<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkAsset extends Model
{
    use HasUuid7;
    protected $table = 'kk_assets';
    protected $fillable = ['team_id','catalog_id','kind','logical_id','variant','relative_path','bytes','checksum','meta','active'];
    protected function casts(): array { return ['meta'=>'array','active'=>'boolean','bytes'=>'integer']; }
    public function catalog() { return $this->belongsTo(KkCatalog::class, 'catalog_id'); }
}
