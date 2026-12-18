<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LessonPlan extends Model
{
    use HasUuids;

    protected $table = 'lesson_plans';
    protected $guarded = [];
    protected $casts = ['scheduled_at' => 'datetime', 'activities' => 'array', 'snapshot' => 'array', 'cross_grade_confirmed' => 'boolean'];

    public function classroom() { return $this->belongsTo(Classroom::class); }
    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }
    public function offering() { return $this->belongsTo(SubjectOffering::class, 'subject_offering_id'); }
    public function mediaVersion() { return $this->belongsTo(MediaVersion::class); }
    public function objectives() { return $this->hasMany(LessonObjective::class)->orderBy('sort'); }
    public function sessions() { return $this->hasMany(ClassSession::class); }
}
