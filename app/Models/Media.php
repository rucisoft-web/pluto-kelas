<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    protected $table = 'media';
    protected $guarded = [];

    public function versions() { return $this->hasMany(MediaVersion::class)->orderByDesc('id'); }
    public function latest() { return $this->hasOne(MediaVersion::class)->latestOfMany(); }
    public function rights() { return $this->hasMany(MediaRight::class); }
}
