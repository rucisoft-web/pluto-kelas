<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ClassSession;
use App\Models\FollowUp;
use App\Models\LessonPlan;
use App\Models\School;
use App\Models\SyncConflict;
use App\Models\TeacherAssignment;
use App\Services\Access;
use App\Services\Present;
use App\Services\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class MeController extends Controller
{
    public function me()
    {
        $u = $this->user();
        $u->loadMissing('school');
        $year = $u->school_id ? AcademicYear::where('school_id', $u->school_id)->where('is_active', true)->first() : null;
        return [
            'user' => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_label' => $u->roleLabel(), 'nip' => $u->nip,
                'school' => $u->school ? ['id' => $u->school->id, 'name' => $u->school->name, 'jenjang' => $u->school->jenjang, 'code' => $u->school->code, 'timezone' => $u->school->timezone] : null,
                'is_admin' => $u->isAdmin(), 'is_operator' => $u->isOperator(), 'is_principal' => $u->isPrincipal(), 'is_teacher' => $u->isTeacher(),
            ],
            'active_year' => $year ? ['id' => $year->id, 'name' => $year->name] : null,
            'schools' => $u->isAdmin() ? School::orderBy('name')->get(['id', 'name', 'jenjang', 'code']) : [],
            'labels' => Present::labels(),
            'settings' => ['studio_url' => config('kelas.studio_url'), 'player_url' => config('kelas.player_url'), 'marketplace_url' => config('kelas.marketplace_url'),
                'offline_permit_days' => config('kelas.offline_permit_days'), 'stale_hours' => config('kelas.device_stale_hours')],
            'counts' => $this->counts(),
        ];
    }

    private function counts(): array
    {
        $u = $this->user();
        if ($u->isAdmin()) {
            return [];
        }
        $sq = Access::scopeSessions(ClassSession::query(), $u);
        $conf = SyncConflict::where('status', 'terbuka')->whereIn('session_id', (clone $sq)->select('class_sessions.id'));
        $dup = (clone $sq)->where('duplicate_review', 'perlu_tinjau');
        $fu = FollowUp::where('status', 'terbuka')->where('school_id', $u->school_id);
        if ($u->isTeacher()) {
            $fu->where('author_id', $u->id);
        }
        return ['conflicts' => $conf->count(), 'duplicates' => $dup->count(), 'follow_ups' => $fu->count()];
    }

    /** Beranda sesuai peran. */
    public function home()
    {
        $u = $this->user();
        if ($u->isAdmin()) {
            return ['role' => 'admin', 'schools' => School::withCount([])->orderBy('name')->get()->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'jenjang' => $s->jenjang, 'sessions' => ClassSession::where('school_id', $s->id)->count(),
                'devices' => \App\Models\Device::where('school_id', $s->id)->where('status', 'aktif')->count(),
                'last_sync' => \App\Models\Device::where('school_id', $s->id)->max('last_sync_at'),
                'batches_rejected_7d' => \App\Models\SyncBatch::where('school_id', $s->id)->where('received_at', '>=', now()->subDays(7))->where('rejected_count', '>', 0)->count(),
            ])];
        }
        $rep = new Reports($u, ['from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString()]);
        $upcoming = LessonPlan::with('classroom', 'teacher', 'offering.subject', 'mediaVersion.media', 'objectives')->where('school_id', $u->school_id)
            ->where('scheduled_at', '>=', now()->startOfDay())->whereIn('status', ['siap', 'draf'])->orderBy('scheduled_at');
        if ($u->isTeacher()) {
            $upcoming->where('teacher_id', $u->id);
        }
        $recent = Access::scopeSessions(ClassSession::with('teacher', 'device'), $u)->orderByDesc('started_at')->limit(6)->get();
        $out = [
            'role' => $u->role,
            'completeness' => $rep->completeness(),
            'school' => $rep->school(),
            'upcoming' => $upcoming->limit(6)->get()->map(fn ($p) => Present::plan($p)),
            'recent' => $recent->map(fn ($s) => Present::sessionRow($s)),
            'difficulties' => array_slice($rep->difficulties()['objectives'], 0, 5),
        ];
        if ($u->isTeacher()) {
            $out['classes'] = TeacherAssignment::with('classroom.level', 'offering.subject')->where('user_id', $u->id)->current()->get()->map(fn ($a) => [
                'classroom_id' => $a->classroom_id, 'classroom' => $a->classroom?->name, 'subject' => $a->offering?->subject?->name, 'role' => $a->role,
                'ends_on' => $a->ends_on?->toDateString(), 'reason' => $a->reason,
            ]);
            $out['follow_ups'] = FollowUp::where('author_id', $u->id)->where('status', 'terbuka')->orderBy('due_on')->limit(6)->get()->map(fn ($f) => Present::followUp($f));
        }
        return $out;
    }

    public function updatePassword(Request $r)
    {
        $d = $r->validate(['current' => 'required', 'password' => ['required', 'confirmed', Password::min(8)]], ['password.confirmed' => 'Konfirmasi kata sandi tidak sama.']);
        abort_if(! Hash::check($d['current'], $this->user()->password), 422, 'Kata sandi lama salah.');
        $this->user()->update(['password' => $d['password']]);
        \App\Models\AuditEvent::log('ganti_sandi', $this->user());
        return ['ok' => true];
    }
}
