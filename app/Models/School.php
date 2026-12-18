<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class School extends Model
{
    protected $table = 'schools';
    protected $guarded = [];

    public function academicYears() { return $this->hasMany(AcademicYear::class); }
    public function activeYear() { return $this->hasOne(AcademicYear::class)->where('is_active', true); }
    public function programs() { return $this->hasMany(SchoolProgram::class); }
}
