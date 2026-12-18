<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MediaRight extends Model
{
    protected $table = 'media_rights';
    protected $guarded = [];
    protected $casts = ['expires_on' => 'date'];

    public function media() { return $this->belongsTo(Media::class); }
}
