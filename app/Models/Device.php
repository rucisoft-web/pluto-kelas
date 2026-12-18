<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Device extends Model
{
    use HasUuids;

    protected $table = 'devices';
    protected $guarded = [];
    protected $casts = ['last_seen_at' => 'datetime', 'last_sync_at' => 'datetime', 'pairing_expires_at' => 'datetime', 'last_storage' => 'array'];

    protected $hidden = ['secret_hash'];
}
