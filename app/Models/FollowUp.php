<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FollowUp extends Model
{
    use HasUuids;

    protected $table = 'follow_ups';
    protected $guarded = [];
    protected $casts = ['due_on' => 'date', 'completed_at' => 'datetime'];

    public function session() { return $this->belongsTo(ClassSession::class, 'session_id'); }
    public function classroom() { return $this->belongsTo(Classroom::class); }
    public function author() { return $this->belongsTo(User::class, 'author_id'); }
    public function nextPlan() { return $this->belongsTo(LessonPlan::class, 'next_lesson_plan_id'); }
}
