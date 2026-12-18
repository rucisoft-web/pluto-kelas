<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CurriculumVersion extends Model
{
    protected $table = 'curriculum_versions';
    protected $guarded = [];
    protected $casts = ['effective_from' => 'date'];

    public function curriculum() { return $this->belongsTo(Curriculum::class); }
}
