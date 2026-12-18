<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClassSubject extends Model
{
    protected $table = 'class_subjects';
    protected $guarded = [];

    public function offering() { return $this->belongsTo(SubjectOffering::class, 'subject_offering_id'); }
}
