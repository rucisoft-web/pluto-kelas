<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncBatch extends Model
{
    protected $table = 'sync_batches';
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['device_time' => 'datetime', 'received_at' => 'datetime'];
}
