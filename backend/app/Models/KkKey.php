<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class KkKey extends Model
{
    use HasUuid7, SoftDeletes;
    protected $table = 'kk_keys';
    protected $fillable = ['id', 'team_id','pool_id','label','ciphertext','kek_version','hmac_fingerprint','masked_suffix','purpose','environment','priority','service_account_user_id','provider_key_id','enabled','status','own_limit','own_used','internal_cap','sync_at','expires_at','cooldown_until','allowed_permissions','capabilities','problem'];
    protected $hidden = ['ciphertext','hmac_fingerprint'];
    protected function casts(): array { return ['enabled'=>'boolean','own_limit'=>'float','own_used'=>'float','internal_cap'=>'float','sync_at'=>'datetime','expires_at'=>'datetime','cooldown_until'=>'datetime','allowed_permissions'=>'array','capabilities'=>'array','priority'=>'integer']; }
    public function pool() { return $this->belongsTo(KkPool::class, 'pool_id'); }
    public function snapshots() { return $this->hasMany(KkSnapshot::class, 'key_id'); }
}
