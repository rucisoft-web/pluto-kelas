<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ClassSession extends Model
{
    use HasUuids;

    protected $table = 'class_sessions';
    protected $guarded = [];
    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime', 'snapshot' => 'array', 'clock_warning' => 'boolean', 'attendance_finalized_at' => 'datetime', 'results_finalized_at' => 'datetime', 'received_at' => 'datetime', 'synced_at' => 'datetime'];

    public function classroom() { return $this->belongsTo(Classroom::class); }
    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }
    public function plan() { return $this->belongsTo(LessonPlan::class, 'lesson_plan_id'); }
    public function device() { return $this->belongsTo(Device::class); }
    public function offering() { return $this->belongsTo(SubjectOffering::class, 'subject_offering_id'); }
    public function roster() { return $this->hasMany(SessionRoster::class, 'session_id')->orderBy('display_name'); }
    public function attendances() { return $this->hasMany(Attendance::class, 'session_id'); }
    public function events() { return $this->hasMany(ActivityEvent::class, 'session_id')->orderBy('occurred_at')->orderBy('sequence_no'); }
    public function results() { return $this->hasMany(ClassResult::class, 'session_id'); }
    public function observations() { return $this->hasMany(Observation::class, 'session_id'); }
    public function notes() { return $this->hasMany(TeacherNote::class, 'session_id'); }
    public function followUps() { return $this->hasMany(FollowUp::class, 'session_id'); }
    public function conflicts() { return $this->hasMany(SyncConflict::class, 'session_id'); }
    public function durationMinutes(): ?int
    {
        if (! $this->started_at || ! $this->ended_at) return null;
        return max(0, (int) round(($this->ended_at->getTimestamp() - $this->started_at->getTimestamp() - $this->paused_seconds) / 60));
    }
}
