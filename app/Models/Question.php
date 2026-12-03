<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    protected $guarded = []; protected $casts = ['options' => 'array', 'resolved' => 'boolean'];
    public function project() { return $this->belongsTo(Project::class); }
    public function source() { return $this->belongsTo(Source::class); }
}
