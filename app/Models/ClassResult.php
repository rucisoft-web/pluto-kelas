<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClassResult extends Model
{
    protected $table = 'class_results';
    protected $guarded = [];
    protected $casts = ['objective_refs' => 'array', 'completed' => 'boolean', 'needs_repeat' => 'boolean', 'verified' => 'boolean'];
}
