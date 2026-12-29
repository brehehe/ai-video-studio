<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class KkKeyVoice extends Model
{
    protected $table = 'kk_key_voices';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['team_id','pool_id','key_id','voice_row_id','status','checked_at'];
    protected function casts(): array { return ['checked_at'=>'datetime']; }
}
