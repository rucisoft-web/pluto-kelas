<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceRevision extends Model
{
    protected $table = 'attendance_revisions';
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['changed_at' => 'datetime'];

    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
