<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeacherAssignment extends Model
{
    protected $table = 'teacher_assignments';
    protected $guarded = [];
    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];

    public function user() { return $this->belongsTo(User::class); }
    public function classroom() { return $this->belongsTo(Classroom::class); }
    public function offering() { return $this->belongsTo(SubjectOffering::class, 'subject_offering_id'); }
    public function delegator() { return $this->belongsTo(User::class, 'delegated_by'); }
    public function delegatedFrom() { return $this->belongsTo(User::class, 'delegated_from_user_id'); }
    /** Penugasan yang berlaku pada tanggal tertentu. */
    public function scopeCurrent($q, $date = null)
    {
        $d = ($date ? \Illuminate\Support\Carbon::parse($date) : now())->toDateString();
        return $q->where('status', 'aktif')->where('starts_on', '<=', $d)->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>=', $d));
    }
}
