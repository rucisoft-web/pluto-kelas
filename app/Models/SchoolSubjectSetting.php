<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolSubjectSetting extends Model
{
    protected $table = 'school_subject_settings';
    protected $guarded = [];
    protected $casts = ['active' => 'boolean'];
}
