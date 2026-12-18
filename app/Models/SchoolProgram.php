<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolProgram extends Model
{
    protected $table = 'school_programs';
    protected $guarded = [];
    protected $casts = ['four_year' => 'boolean'];

    public function program() { return $this->belongsTo(VocationalProgram::class, 'vocational_program_id'); }
}
