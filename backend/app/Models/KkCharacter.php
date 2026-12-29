<?php
namespace App\Models;
use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Model;
class KkCharacter extends Model
{
    use HasUuid7;
    protected $table = 'kk_characters';
    protected $fillable = ['team_id','catalog_id','slug','source_index','kind','profile'];
    protected function casts(): array { return ['profile'=>'array','source_index'=>'integer']; }
}
