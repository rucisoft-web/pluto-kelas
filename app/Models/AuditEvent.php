<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEvent extends Model
{
    protected $table = 'audit_events';
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['data' => 'array', 'created_at' => 'datetime'];

    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }

    /** Catat jejak audit. $subject boleh model atau null. */
    public static function log(string $action, $subject = null, array $data = [], ?User $actor = null, ?int $schoolId = null): self
    {
        $actor ??= auth()->user() ?? (app()->bound('kelas.api_user') ? app('kelas.api_user') : null);
        $req = request();
        return self::create([
            'school_id' => $schoolId ?? ($subject->school_id ?? null) ?? $actor?->school_id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'data' => $data ?: null,
            'ip' => $req?->ip(),
            'user_agent' => $req ? substr((string) $req->userAgent(), 0, 250) : null,
            'created_at' => now(),
        ]);
    }
}
