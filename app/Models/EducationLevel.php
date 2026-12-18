<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EducationLevel extends Model
{
    protected $table = 'education_levels';
    protected $guarded = [];
    public $timestamps = false;

    public function grades() { return $this->hasMany(Grade::class); }
}
