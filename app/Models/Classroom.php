<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Classroom extends Model
{
    use HasUuids;

    protected $table = 'classrooms';
    protected $guarded = [];
    protected $casts = ['roster_enabled' => 'boolean'];

    public function school() { return $this->belongsTo(School::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function level() { return $this->belongsTo(EducationLevel::class, 'education_level_id'); }
    public function program() { return $this->belongsTo(VocationalProgram::class, 'vocational_program_id'); }
    public function homeroom() { return $this->belongsTo(User::class, 'homeroom_teacher_id'); }
    public function subjects() { return $this->hasMany(ClassSubject::class); }
    public function assignments() { return $this->hasMany(TeacherAssignment::class); }
    public function enrollments() { return $this->hasMany(Enrollment::class); }
    /** Siswa aktif pada tanggal tertentu (default hari ini). */
    public function activeStudents($date = null)
    {
        $d = ($date ? \Illuminate\Support\Carbon::parse($date) : now())->toDateString();
        return Student::whereIn('id', Enrollment::where('classroom_id', $this->id)->where('effective_from', '<=', $d)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $d))->pluck('student_id'))
            ->orderBy('display_name')->get();
    }
}
