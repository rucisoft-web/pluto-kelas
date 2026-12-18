<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MediaVersion extends Model
{
    protected $table = 'media_versions';
    protected $guarded = [];
    protected $casts = ['objectives' => 'array', 'coverage' => 'array', 'pages_index' => 'array'];

    protected $hidden = ['manifest'];
    public function media() { return $this->belongsTo(Media::class); }
}
