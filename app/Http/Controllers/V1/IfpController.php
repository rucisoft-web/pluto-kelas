<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\ClassSession;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\MediaVersion;
use App\Models\RubricLevel;
use App\Models\SubjectOffering;
use App\Models\SyncConflict;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Access;
use App\Services\Catalog;
use App\Services\MediaLibrary;
use App\Services\PlanService;
use App\Services\Present;
use App\Services\Reports;
use App\Services\SessionEditor;
use App\Services\SyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Kontrak API v1 untuk Pluto Kelas IFP (Lampiran B). Respons memakai envelope {data, meta, errors}.
 * Semua endpoint memeriksa sekolah, peran, penugasan, dan hak media di server.
 */
class IfpController extends Controller
{
    private function ok($data, array $meta = [], int $status = 200)
    {
        return response()->json(['data' => $data, 'meta' => $meta + ['server_time' => now()->toIso8601String()], 'errors' => []], $status);
    }

    private function err(string $code, string $message, int $status = 422, ?string $field = null)
    {
        return response()->json(['data' => null, 'meta' => ['server_time' => now()->toIso8601String()], 'errors' => [array_filter(['code' => $code, 'message' => $message, 'field' => $field])]], $status);
    }

    private function device(): Device
    {
        return app('kelas.device');
    }

    // ── Pemasangan perangkat & masuk guru ─────────────────────────
    public function pair(Request $r)
    {
        $code = strtoupper(trim((string) $r->input('pairing_code')));
        $dev = Device::with([])->where('pairing_code', $code)->where('status', 'menunggu_pasang')->first();
        if (! $dev || ! $dev->pairing_expires_at || $dev->pairing_expires_at->isPast()) {
            AuditEvent::log('pasang_perangkat_gagal', null, ['code' => $code]);
            return $this->err('KODE_TIDAK_BERLAKU', 'Kode pasang tidak dikenal atau sudah kedaluwarsa. Minta kode baru dari operator.', 422, 'pairing_code');
        }
        $secret = 'pld_'.Str::random(48);
        $dev->forceFill(['secret_hash' => hash('sha256', $secret), 'status' => 'aktif', 'pairing_code' => null, 'pairing_expires_at' => null,
            'app_version' => substr((string) $r->input('app_version'), 0, 20), 'last_seen_at' => now()])->save();
        $school = $dev->school_id ? \App\Models\School::find($dev->school_id) : null;
        AuditEvent::log('perangkat_dipasang', $dev, [], null, $dev->school_id);
        return $this->ok(['device_id' => $dev->id, 'device_secret' => $secret, 'device_name' => $dev->name, 'location' => $dev->location,
            'school' => ['id' => $school->id, 'name' => $school->name, 'code' => $school->code, 'timezone' => $school->timezone]]);
    }

    public function login(Request $r)
    {
        $dev = Device::find((string) $r->input('device_id'));
        if (! $dev || $dev->status !== 'aktif' || ! $dev->secret_hash || ! hash_equals($dev->secret_hash, hash('sha256', (string) $r->input('device_secret')))) {
            return $this->err('PERANGKAT_TIDAK_BERHAK', 'IFP ini belum dipasangkan atau sudah dicabut. Minta kode pasang ke operator.', 403);
        }
        $u = User::where('email', strtolower((string) $r->input('email')))->where('status', 'aktif')->first();
        if (! $u || ! Hash::check((string) $r->input('password'), $u->password)) {
            AuditEvent::log('masuk_ifp_gagal', $dev, ['email' => $r->input('email')], null, $dev->school_id);
            return $this->err('KREDENSIAL_SALAH', 'Email atau kata sandi salah.', 422, 'email');
        }
        if (! $u->isTeacher() || $u->school_id !== $dev->school_id) {
            AuditEvent::log('akses_ditolak', $dev, ['what' => 'masuk IFP sekolah lain / bukan guru', 'user' => $u->id], $u, $dev->school_id);
            return $this->err('BUKAN_GURU_SEKOLAH_INI', 'Akun ini bukan guru di sekolah pemilik IFP.', 403);
        }
        ApiToken::where('user_id', $u->id)->where('device_id', $dev->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $raw = 'plk_'.Str::random(56);
        $days = config('kelas.offline_permit_days');
        $t = ApiToken::create(['user_id' => $u->id, 'device_id' => $dev->id, 'token_hash' => hash('sha256', $raw), 'expires_at' => now()->addDays($days)]);
        $u->forceFill(['last_login_at' => now()])->save();
        AuditEvent::log('masuk_ifp', $dev, ['user' => $u->id], $u, $dev->school_id);
        return $this->ok(['token' => $raw, 'expires_at' => $t->expires_at->toIso8601String(), 'permit_days' => $days,
            'user' => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role]]);
    }

    public function logout()
    {
        app('kelas.token')->forceFill(['revoked_at' => now()])->save();
        AuditEvent::log('keluar_ifp', $this->device());
        return $this->ok(['ok' => true]);
    }

    public function me()
    {
        $u = $this->user();
        return $this->ok(['user' => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role], 'device' => ['id' => $this->device()->id, 'name' => $this->device()->name],
            'token_expires_at' => app('kelas.token')->expires_at->toIso8601String()]);
    }

    // ── Cache berizin ──────────────────────────────────────────────
    private function assignedClassrooms(Request $r)
    {
        $u = $this->user();
        $until = now()->addDays(config('kelas.offline_permit_days'));
        $ids = TeacherAssignment::where('user_id', $u->id)->where('school_id', $u->school_id)->where('status', 'aktif')
            ->where('starts_on', '<=', $until->toDateString())->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString()))->pluck('classroom_id');
        $q = Classroom::with('level', 'program', 'academicYear')->whereIn('id', $ids)->where('school_id', $u->school_id)->where('status', 'aktif');
        if ($r->filled('academic_year_id')) {
            $q->where('academic_year_id', $r->academic_year_id);
        }
        return $q->orderBy('grade')->orderBy('name')->get();
    }

    private function classroomPayload(Classroom $c): array
    {
        $x = Present::classroom($c);
        // Data siswa minimal: hanya ID internal dan nama tampilan, hanya untuk kelas yang ditugaskan dengan roster aktif
        $x['roster'] = $c->roster_enabled ? $c->activeStudents()->map(fn ($s) => ['student_id' => $s->id, 'internal_code' => $s->internal_code, 'display_name' => $s->display_name])->values() : [];
        $x['subjects'] = Catalog::offeringsFor($c)->map(fn ($o) => ['subject_offering_id' => $o->id, 'subject' => $o->subject->name, 'group' => $o->subject->group])->values();
        return $x;
    }

    public function classrooms(Request $r)
    {
        return $this->ok($this->assignedClassrooms($r)->map(fn ($c) => $this->classroomPayload($c))->values());
    }

    private function assignmentRows()
    {
        $u = $this->user();
        return TeacherAssignment::with('classroom', 'offering.subject')->where('user_id', $u->id)->where('status', 'aktif')
            ->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString()))->get()->map(fn ($a) => [
                'id' => $a->id, 'classroom_id' => $a->classroom_id, 'classroom' => $a->classroom?->name, 'subject_offering_id' => $a->subject_offering_id, 'subject' => $a->offering?->subject?->name,
                'role' => $a->role, 'starts_on' => $a->starts_on?->toDateString(), 'ends_on' => $a->ends_on?->toDateString(), 'reason' => $a->reason])->values();
    }

    public function assignments()
    {
        return $this->ok($this->assignmentRows());
    }

    public function subjectOfferings(Request $r)
    {
        $u = $this->user();
        $q = SubjectOffering::with('subject', 'program')->where('status', 'aktif');
        if ($r->filled('level')) {
            $q->where('education_level_id', Catalog::levelId($r->level));
        }
        if ($r->filled('grade')) {
            $q->where('grade', (int) $r->grade);
        }
        $q->whereHas('subject', fn ($w) => $w->whereNull('school_id')->orWhere('school_id', $u->school_id));
        $page = $q->orderBy('grade')->paginate(min(200, (int) $r->input('per_page', 100)));
        return $this->ok(collect($page->items())->map(fn ($o) => ['id' => $o->id, 'subject' => $o->subject->name, 'group' => $o->subject->group, 'grade' => $o->grade, 'program' => $o->program?->name]),
            ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]);
    }

    public function lessonPlans(Request $r)
    {
        $u = $this->user();
        $r->merge(['from' => $r->input('from', now()->subDays(7)->toDateString()), 'to' => $r->input('to', now()->addDays(config('kelas.offline_permit_days'))->toDateString())]);
        $plans = PlanController::query($u, $r)->whereIn('status', ['siap', 'dipakai'])->where('teacher_id', $u->id)->orderBy('scheduled_at')->limit(200)->get();
        return $this->ok($plans->map(fn ($p) => Present::plan($p) + ['pages' => $p->mediaVersion?->pages_index ?? []])->values());
    }

    public function storeLessonPlan(Request $r)
    {
        $p = PlanService::save($this->user(), $r->all());
        return $this->ok(Present::plan($p), [], 201);
    }

    /** Paket cache offline: kelas & roster berizin, rencana, media berhak, rubrik, masa berlaku izin (KL-PL-02, IMP-04, IMP-07). */
    public function offlinePackage(Request $r)
    {
        $u = $this->user();
        $classes = $this->assignedClassrooms($r);
        $r->merge(['from' => now()->subDays(7)->toDateString(), 'to' => now()->addDays(config('kelas.offline_permit_days'))->toDateString()]);
        $plans = PlanController::query($u, $r)->whereIn('status', ['siap', 'dipakai'])->where('teacher_id', $u->id)->orderBy('scheduled_at')->limit(200)->get();
        $rightIds = MediaLibrary::rightsQuery($u->school_id)->pluck('media_id');
        $media = MediaVersion::with('media')->whereIn('media_id', $rightIds)->get()
            ->groupBy('media_id')->map(fn ($vs) => $vs->sortByDesc('id')->first())
            ->merge(MediaVersion::with('media')->whereIn('id', $plans->pluck('media_version_id')->filter())->get())
            ->unique('id')->values();
        $levels = RubricLevel::where('school_id', $u->school_id)->where('status', 'aktif')->orderBy('sort')->get(['code', 'name', 'description']);
        $year = AcademicYear::where('school_id', $u->school_id)->where('is_active', true)->first();
        AuditEvent::log('cache_offline_diunduh', $this->device(), ['classrooms' => $classes->count(), 'plans' => $plans->count()]);
        return $this->ok([
            'teacher' => ['id' => $u->id, 'name' => $u->name],
            'academic_year' => $year ? ['id' => $year->id, 'name' => $year->name] : null,
            'classrooms' => $classes->map(fn ($c) => $this->classroomPayload($c))->values(),
            'assignments' => $this->assignmentRows(),
            'lesson_plans' => $plans->map(fn ($p) => Present::plan($p) + ['pages' => $p->mediaVersion?->pages_index ?? []])->values(),
            'media' => $media->map(fn ($v) => ['media_id' => $v->media->media_uid, 'version' => $v->version, 'version_id' => $v->id, 'title' => $v->title, 'size' => $v->size, 'sha256' => $v->sha256,
                'jenjang' => $v->media->jenjang, 'grade' => $v->media->grade, 'subject' => $v->media->subject_name, 'objectives' => $v->objectives, 'pages' => $v->pages_index,
                'download_url' => url('/api/v1/media/'.$v->id.'/download')])->values(),
            'rubric_levels' => $levels,
            'attendance_statuses' => Present::ATT,
            'permit_until' => app('kelas.token')->expires_at->toIso8601String(),
            'annotation' => ['max_kb' => config('kelas.annotation_max_kb'), 'retention_days' => config('kelas.annotation_retention_days')],
            'schema_version' => '1.0',
        ], ['cache_valid_until' => app('kelas.token')->expires_at->toIso8601String()]);
    }

    public function mediaDownload(int $id)
    {
        $v = MediaVersion::with('media')->findOrFail($id);
        if (! MediaLibrary::schoolHasRight($this->user()->school_id, $v->media_id)) {
            AuditEvent::log('akses_ditolak', $v, ['what' => 'unduh media tanpa hak', 'path' => request()->path()]);
            return $this->err('MEDIA_TIDAK_BERHAK', 'Media ini bukan hak pakai sekolah.', 403);
        }
        AuditEvent::log('media_diunduh_ifp', $v, ['device' => $this->device()->id]);
        return Storage::disk('local')->download($v->path, Str::slug($v->title).'-'.$v->version.'.pluto', ['Content-Type' => 'application/zip', 'X-Content-SHA256' => $v->sha256]);
    }

    // ── Sinkronisasi ───────────────────────────────────────────────
    public function sync(Request $r)
    {
        [$status, $env] = (new SyncService($this->user(), $this->device()))->handle($r->all(), $r->ip());
        return response()->json($env, $status);
    }

    public function session(string $id)
    {
        $s = ClassSession::find($id);
        if (! $s) {
            return $this->err('TIDAK_DITEMUKAN', 'Sesi belum ada di server.', 404);
        }
        if (! Access::canViewSession($this->user(), $s)) {
            AuditEvent::log('akses_ditolak', $s, ['what' => 'lihat sesi via API', 'path' => request()->path()]);
            return $this->err('AKSES_DITOLAK', 'Anda tidak berwenang melihat sesi ini.', 403);
        }
        return $this->ok([
            'local_session_id' => $s->id, 'status' => $s->status, 'sync_state' => $s->sync_state, 'server_revision' => $s->revision,
            'started_at' => $s->started_at?->toIso8601String(), 'ended_at' => $s->ended_at?->toIso8601String(), 'event_count' => $s->event_count,
            'revisions' => SyncService::revisionMap($s->id),
            'conflicts' => SyncConflict::where('session_id', $s->id)->orderByDesc('id')->get()->map(fn ($c) => SyncService::presentConflict($c)),
            'duplicate_review' => $s->duplicate_review,
        ]);
    }

    public function resolveConflict(Request $r, string $id)
    {
        $s = ClassSession::findOrFail($id);
        if (! Access::canEditSession($this->user(), $s)) {
            AuditEvent::log('akses_ditolak', $s, ['what' => 'selesaikan konflik', 'path' => request()->path()]);
            return $this->err('AKSES_DITOLAK', 'Hanya guru pelaksana/pengampu yang dapat menyelesaikan konflik.', 403);
        }
        $c = SyncConflict::where('session_id', $s->id)->find((int) $r->input('conflict_id'));
        if (! $c) {
            return $this->err('TIDAK_DITEMUKAN', 'Konflik tidak ditemukan.', 404, 'conflict_id');
        }
        if ($c->status !== 'terbuka') {
            return response()->json(['data' => SyncService::presentConflict($c), 'meta' => ['revisions' => SyncService::revisionMap($s->id)],
                'errors' => [['code' => 'SUDAH_DISELESAIKAN', 'message' => 'Konflik sudah diselesaikan oleh '.($c->resolver?->name ?? 'pengguna lain').'.']]], 409);
        }
        $c = (new SessionEditor($this->user(), $s, 'ifp'))->resolve($c, (string) $r->input('choice'), $r->input('value'), $r->input('reason'));
        return $this->ok(SyncService::presentConflict($c), ['revisions' => SyncService::revisionMap($s->id), 'sync_state' => $s->fresh()->sync_state]);
    }

    public function reportClassrooms(Request $r)
    {
        $rep = new Reports($this->user(), $r->all());
        return $this->ok(['usage' => $rep->usage(), 'attendance' => $rep->attendance()], ['completeness' => $rep->completeness()]);
    }
}
