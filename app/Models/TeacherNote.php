<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TeacherNote extends Model
{
    use HasUuids;

    protected $table = 'teacher_notes';
    protected $guarded = [];

    public function author() { return $this->belongsTo(User::class, 'author_id'); }
}
