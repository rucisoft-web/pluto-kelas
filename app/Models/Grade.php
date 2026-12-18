<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Grade extends Model
{
    protected $table = 'grades';
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['four_year_only' => 'boolean'];
}
