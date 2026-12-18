<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\ClassSession;
use App\Models\Classroom;
use App\Models\TeacherAssignment;
use App\Models\TeacherNote;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Pemeriksaan hak akses terpusat (IMP-01, bagian 2 & 10).
 * Semua query, API, laporan dan unduhan memeriksa school_id serta penugasan, bukan hanya menu.
 */
class Access
{
    /** ID kelas yang boleh dilihat pengguna. null = semua kelas di sekolahnya (operator/kepala sekolah) atau semua (admin). */
    public static function classroomIds(User $u, $date = null): ?array
    {
        if ($u->isAdmin() || $u->isOperator() || $u->isPrincipal()) {
            return null;
        }
        return TeacherAssignment::where('user_id', $u->id)->where('school_id', $u->school_id)->current($date)
            ->pluck('classroom_id')->unique()->values()->all();
    }

    /** ID kelas yang pernah atau sedang ditugaskan (untuk melihat riwayat sesi miliknya). */
    public static function historicalClassroomIds(User $u): array
    {
        return TeacherAssignment::where('user_id', $u->id)->where('school_id', $u->school_id)->whereIn('status', ['aktif', 'berakhir'])
            ->pluck('classroom_id')->unique()->values()->all();
    }

    /** Batasi query berdasarkan sekolah pengguna. */
    public static function scopeSchool($q, User $u, string $col = 'school_id')
    {
        if (! $u->isAdmin()) {
            $q->where($col, $u->school_id);
        }
        return $q;
    }

    /** Batasi query sesi sesuai peran. Guru: sesi miliknya + sesi di kelas yang ditugaskan saat ini. */
    public static function scopeSessions($q, User $u)
    {
        self::scopeSchool($q, $u, 'class_sessions.school_id');
        if ($u->isTeacher()) {
            $ids = self::classroomIds($u);
            $q->where(fn ($w) => $w->where('class_sessions.teacher_id', $u->id)->orWhereIn('class_sessions.classroom_id', $ids));
        }
        return $q;
    }

    public static function canViewClassroom(User $u, Classroom $c): bool
    {
        if ($u->isAdmin()) {
            return true;
        }
        if ($u->school_id !== $c->school_id) {
            return false;
        }
        if ($u->isOperator() || $u->isPrincipal()) {
            return true;
        }
        return in_array($c->id, self::classroomIds($u), true) || in_array($c->id, self::historicalClassroomIds($u), true);
    }

    /** Guru dengan penugasan aktif di kelas pada tanggal tertentu (pengampu, wali, atau pengganti dalam periode delegasi). */
    public static function isAssigned(User $u, string $classroomId, $date = null): bool
    {
        return TeacherAssignment::where('user_id', $u->id)->where('classroom_id', $classroomId)->current($date)->exists();
    }

    /** Identitas siswa (nama, kehadiran individu) hanya untuk guru yang ditugaskan dan operator sekolah. */
    public static function canSeeIdentities(User $u, Classroom $c): bool
    {
        if ($u->school_id !== $c->school_id) {
            return false;
        }
        if ($u->isOperator()) {
            return true;
        }
        return $u->isTeacher() && (self::isAssigned($u, $c->id) || $c->homeroom_teacher_id === $u->id);
    }

    public static function canViewSession(User $u, ClassSession $s): bool
    {
        if ($u->isAdmin()) {
            return true;
        }
        if ($u->school_id !== $s->school_id) {
            return false;
        }
        if ($u->isOperator() || $u->isPrincipal()) {
            return true;
        }
        return $s->teacher_id === $u->id || self::isAssigned($u, $s->classroom_id);
    }

    /** Koreksi hasil/kehadiran/catatan: hanya guru pelaksana sesi atau pengampu kelas saat ini. Operator tidak mengubah hasil belajar. */
    public static function canEditSession(User $u, ClassSession $s): bool
    {
        if ($u->school_id !== $s->school_id || ! $u->isTeacher()) {
            return false;
        }
        return $s->teacher_id === $u->id || self::isAssigned($u, $s->classroom_id);
    }

    public static function canSeeNote(User $u, TeacherNote $n, ClassSession $s): bool
    {
        if ($n->author_id === $u->id) {
            return true;
        }
        return $n->visibility === 'sekolah' && ! $u->isAdmin() && self::canViewSession($u, $s);
    }

    public static function deny(string $what, array $data = []): never
    {
        AuditEvent::log('akses_ditolak', null, ['what' => $what, 'path' => request()->path()] + $data);
        abort(403, 'Anda tidak berwenang '.$what.'.');
    }

    public static function today(): Carbon
    {
        return now();
    }
}
