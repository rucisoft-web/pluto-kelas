<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncConflict extends Model
{
    protected $table = 'sync_conflicts';
    protected $guarded = [];
    protected $casts = ['server_value' => 'array', 'device_value' => 'array', 'resolved_value' => 'array', 'resolved_at' => 'datetime'];

    public function session() { return $this->belongsTo(ClassSession::class, 'session_id'); }
    public function resolver() { return $this->belongsTo(User::class, 'resolved_by'); }
}
