<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    public const ROLES = [
        'admin_platform' => 'Admin platform',
        'operator' => 'Operator sekolah',
        'kepala_sekolah' => 'Kepala sekolah',
        'guru' => 'Guru',
    ];

    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'last_login_at' => 'datetime', 'password' => 'hashed'];
    }

    public function school() { return $this->belongsTo(School::class); }
    public function assignments() { return $this->hasMany(TeacherAssignment::class); }

    public function isAdmin(): bool { return $this->role === 'admin_platform'; }
    public function isOperator(): bool { return $this->role === 'operator'; }
    public function isPrincipal(): bool { return $this->role === 'kepala_sekolah'; }
    public function isTeacher(): bool { return $this->role === 'guru'; }
    public function roleLabel(): string { return self::ROLES[$this->role] ?? $this->role; }

    /** Boleh mengelola struktur sekolah (kelas, siswa, guru, perangkat). */
    public function canManageSchool(?int $schoolId = null): bool
    {
        return $this->isOperator() && ($schoolId === null || $this->school_id === $schoolId);
    }
}
