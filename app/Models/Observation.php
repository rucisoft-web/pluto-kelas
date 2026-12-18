<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Observation extends Model
{
    protected $table = 'observations';
    protected $guarded = [];

    public function level() { return $this->belongsTo(RubricLevel::class, 'rubric_level_id'); }
}
