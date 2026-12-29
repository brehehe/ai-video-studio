<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkCatalog extends Model
{
    use HasUuid7;
    protected $table = 'kk_catalogs';
    protected $fillable = ['team_id','version','fingerprint','manifest_hash'];
    public function assets() { return $this->hasMany(KkAsset::class, 'catalog_id'); }
    public function characters() { return $this->hasMany(KkCharacter::class, 'catalog_id'); }
}
