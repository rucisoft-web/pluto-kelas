<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Curriculum extends Model
{
    protected $table = 'curricula';
    protected $guarded = [];

    public function versions() { return $this->hasMany(CurriculumVersion::class); }
}
