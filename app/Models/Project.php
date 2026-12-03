<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Project extends Model
{
    protected $guarded = [];
    protected $casts = ['links' => 'array', 'published_at' => 'datetime'];
    protected static function booted(): void
    {
        static::creating(fn($p) => $p->token = Str::random(32));
    }
    public function getRouteKeyName(): string { return 'token'; }
    public function sources() { return $this->hasMany(Source::class); }
    public function facts() { return $this->hasMany(Fact::class); }
    public function questions() { return $this->hasMany(Question::class); }
    public function sections() { return $this->hasMany(Section::class)->orderBy('position'); }
    public function openQuestions() { return $this->questions()->where('resolved', false); }
}
