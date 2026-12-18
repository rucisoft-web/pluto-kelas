<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubjectOffering extends Model
{
    protected $table = 'subject_offerings';
    protected $guarded = [];
    protected $casts = ['is_elective' => 'boolean'];

    public function subject() { return $this->belongsTo(Subject::class); }
    public function level() { return $this->belongsTo(EducationLevel::class, 'education_level_id'); }
    public function curriculumVersion() { return $this->belongsTo(CurriculumVersion::class); }
    public function program() { return $this->belongsTo(VocationalProgram::class, 'vocational_program_id'); }
    public function label(): string
    {
        return $this->subject?->name.' · '.$this->level?->code.' Kelas '.$this->grade.($this->program ? ' · '.$this->program->name : '');
    }
}
