<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkSetting extends Model
{
    use HasUuid7;
    protected $table = 'kk_settings';
    protected $fillable = ['team_id','key','value'];
    protected function casts(): array { return ['value'=>'array']; }
}
