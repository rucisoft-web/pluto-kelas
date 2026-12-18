<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityEvent extends Model
{
    protected $table = 'activity_events';
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['payload' => 'array', 'occurred_at' => 'datetime', 'received_at' => 'datetime'];
}
