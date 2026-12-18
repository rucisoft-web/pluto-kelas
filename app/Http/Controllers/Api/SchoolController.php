<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\ClassSubject;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\EducationLevel;
use App\Models\Enrollment;
use App\Models\RubricLevel;
use App\Models\SchoolProgram;
use App\Models\SchoolSubjectSetting;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Access;
use App\Services\Catalog;
use App\Services\Present;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Operator sekolah: tahun ajaran, kelas, siswa, guru, penugasan, perangkat (KL-MD-01..04). */
class SchoolController extends Controller
{
    // ── Tahun ajaran ───────────────────────────────────────────────
    public function years()
    {
        $sid = $this->schoolId();
        return AcademicYear::with('curriculumVersion')->where('school_id', $sid)->orderByDesc('starts_on')->get()->map(fn ($y) => [
            'id' => $y->id, 'name' => $y->name, 'starts_on' => $y->starts_on->toDateString(), 'ends_on' => $y->ends_on->toDateString(), 'is_active' => $y->is_active,
            'curriculum_version_id' => $y->curriculum_version_id, 'curriculum' => $y->curriculumVersion?->name,
            'classrooms' => Classroom::where('academic_year_id', $y->id)->count(),
        ]);
    }

    public function saveYear(Request $r, ?int $id = null)
    {
        $this->operatorOnly();
        $sid = $this->schoolId();
        $d = $r->validate(['name' => 'required|string|max:40', 'starts_on' => 'required|date', 'ends_on' => 'required|date|after:starts_on',
            'curriculum_version_id' => 'required|exists:curriculum_versions,id', 'is_active' => 'boolean']);
        $y = $id ? AcademicYear::where('school_id', $sid)->findOrFail($id) : new AcademicYear(['school_id' => $sid]);
        DB::transaction(function () use ($y, $d, $sid) {
            if (! empty($d['is_active'])) {
                AcademicYear::where('school_id', $sid)->update(['is_active' => false]);
            }
            $y->fill($d)->save();
        });
        AuditEvent::log($id ? 'tahun_ajaran_diubah' : 'tahun_ajaran_dibuat', $y, $d);
        return ['id' => $y->id];
    }

    // ── Kelas / rombongan belajar ──────────────────────────────────
    public function classrooms(Request $r)
    {
        $u = $this->user();
        $sid = $this->schoolId();
        $q = Classroom::with('level', 'program', 'academicYear', 'homeroom')->where('school_id', $sid);
        if ($r->filled('academic_year_id')) {
            $q->where('academic_year_id', $r->academic_year_id);
        } else {
            $q->whereIn('academic_year_id', AcademicYear::where('school_id', $sid)->where('is_active', true)->pluck('id'));
        }
        if ($ids = Access::classroomIds($u)) {
            $q->whereIn('id', $ids);
        } elseif ($u->isTeacher()) {
            return [];
        }
        return $q->orderBy('grade')->orderBy('name')->get()->map(fn ($c) => Present::classroom($c, true));
    }

    public function classroom(string $id)
    {
        $c = Classroom::with('level', 'program', 'academicYear', 'homeroom')->findOrFail($id);
        $this->ensure(Access::canViewClassroom($this->user(), $c), 'melihat kelas ini');
        $ident = Access::canSeeIdentities($this->user(), $c);
        $out = Present::classroom($c, true);
        $out['can_see_identities'] = $ident;
        $out['subjects'] = ClassSubject::with('offering.subject', 'offering.program')->where('classroom_id', $c->id)->get()->map(fn ($x) => [
            'id' => $x->id, 'subject_offering_id' => $x->subject_offering_id, 'subject' => $x->offering?->subject?->name, 'group' => $x->offering?->subject?->group,
            'program' => $x->offering?->program?->name, 'status' => $x->status]);
        $out['assignments'] = TeacherAssignment::with('user', 'offering.subject', 'delegator', 'delegatedFrom')->where('classroom_id', $c->id)->orderByDesc('starts_on')->get()->map(fn ($a) => $this->presentAssignment($a));
        $out['students'] = $ident ? Enrollment::with('student')->where('classroom_id', $c->id)->orderByDesc('status')->get()->map(fn ($e) => [
            'enrollment_id' => $e->id, 'student_id' => $e->student_id, 'name' => $e->student?->display_name, 'code' => $e->student?->internal_code,
            'effective_from' => $e->effective_from?->toDateString(), 'effective_to' => $e->effective_to?->toDateString(), 'status' => $e->status,
        ])->sortBy('name')->values() : null;
        $out['offerings'] = Catalog::offeringsFor($c)->map(fn ($o) => ['id' => $o->id, 'subject' => $o->subject->name, 'group' => $o->subject->group, 'program' => $o->program?->name, 'local' => (bool) $o->subject->school_id])->values();
        return $out;
    }

    public function saveClassroom(Request $r, ?string $id = null)
    {
        $this->operatorOnly();
        $sid = $this->schoolId();
        $d = $r->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $sid)],
            'level' => 'required|in:SD,SMP,SMA,SMK', 'grade' => 'required|integer|min:1|max:13', 'vocational_program_id' => 'nullable|integer',
            'code' => 'required|string|max:30', 'name' => 'required|string|max:80', 'homeroom_teacher_id' => 'nullable|integer',
            'schedule' => 'nullable|string|max:250', 'roster_enabled' => 'boolean', 'status' => 'nullable|in:aktif,nonaktif,arsip',
        ]);
        if ($err = Catalog::validateGrade($sid, $d['level'], (int) $d['grade'], $d['vocational_program_id'] ?? null)) {
            abort(422, $err);
        }
        if (! empty($d['homeroom_teacher_id']) && ! User::where('id', $d['homeroom_teacher_id'])->where('school_id', $sid)->where('role', 'guru')->exists()) {
            abort(422, 'Wali kelas harus guru di sekolah ini.');
        }
        $dupe = Classroom::where('school_id', $sid)->where('academic_year_id', $d['academic_year_id'])->where('code', $d['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        abort_if($dupe, 422, 'Kode kelas sudah dipakai pada tahun ajaran ini.');
        $c = $id ? Classroom::where('school_id', $sid)->findOrFail($id) : new Classroom(['school_id' => $sid]);
        $c->fill([
            'academic_year_id' => $d['academic_year_id'], 'education_level_id' => Catalog::levelId($d['level']), 'grade' => $d['grade'],
            'vocational_program_id' => $d['vocational_program_id'] ?? null, 'code' => $d['code'], 'name' => $d['name'], 'homeroom_teacher_id' => $d['homeroom_teacher_id'] ?? null,
            'schedule' => $d['schedule'] ?? null, 'roster_enabled' => $d['roster_enabled'] ?? true, 'status' => $d['status'] ?? 'aktif',
        ])->save();
        AuditEvent::log($id ? 'kelas_diubah' : 'kelas_dibuat', $c, $d);
        return ['id' => $c->id];
    }

    public function saveClassSubjects(Request $r, string $id)
    {
        $this->operatorOnly();
        $c = Classroom::where('school_id', $this->schoolId())->findOrFail($id);
        $ids = array_map('intval', (array) $r->input('subject_offering_ids', []));
        foreach ($ids as $oid) {
            $o = SubjectOffering::findOrFail($oid);
            if ($err = Catalog::validateOffering($c, $o)) {
                abort(422, $o->subject?->name.': '.$err);
            }
        }
        DB::transaction(function () use ($c, $ids) {
            ClassSubject::where('classroom_id', $c->id)->whereNotIn('subject_offering_id', $ids)->update(['status' => 'nonaktif']);
            foreach ($ids as $oid) {
                ClassSubject::updateOrCreate(['classroom_id' => $c->id, 'subject_offering_id' => $oid], ['status' => 'aktif']);
            }
        });
        AuditEvent::log('mapel_kelas_diubah', $c, ['offerings' => $ids]);
        return ['ok' => true];
    }

    // ── Siswa & keanggotaan ────────────────────────────────────────
    public function students(Request $r)
    {
        $this->ensure($this->user()->isOperator(), 'melihat daftar siswa sekolah');
        $sid = $this->schoolId();
        $q = Student::where('school_id', $sid);
        if ($r->filled('q')) {
            $q->where(fn ($w) => $w->where('display_name', 'like', '%'.$r->q.'%')->orWhere('internal_code', 'like', '%'.$r->q.'%'));
        }
        if ($r->filled('status')) {
            $q->where('status', $r->status);
        }
        $list = $q->orderBy('display_name')->limit(500)->get();
        $active = Enrollment::with('classroom')->whereIn('student_id', $list->pluck('id'))->where('status', 'aktif')->whereNull('effective_to')->get()->keyBy('student_id');
        return $list->map(fn ($s) => ['id' => $s->id, 'code' => $s->internal_code, 'name' => $s->display_name, 'status' => $s->status,
            'classroom' => $active[$s->id]->classroom->name ?? null, 'classroom_id' => $active[$s->id]->classroom_id ?? null]);
    }

    public function saveStudent(Request $r, ?string $id = null)
    {
        $this->ensure($this->user()->isOperator(), 'mengelola siswa');
        $sid = $this->schoolId();
        $d = $r->validate(['internal_code' => 'required|string|max:30', 'display_name' => 'required|string|max:120', 'status' => 'nullable|in:aktif,pindah,lulus,nonaktif',
            'classroom_id' => 'nullable|string']);
        $dupe = Student::where('school_id', $sid)->where('internal_code', $d['internal_code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        abort_if($dupe, 422, 'ID internal siswa sudah dipakai.');
        $s = $id ? Student::where('school_id', $sid)->findOrFail($id) : new Student(['school_id' => $sid]);
        DB::transaction(function () use ($s, $d, $sid) {
            $s->fill(['internal_code' => $d['internal_code'], 'display_name' => $d['display_name'], 'status' => $d['status'] ?? 'aktif'])->save();
            if (array_key_exists('classroom_id', $d)) {
                $this->moveStudent($s, $d['classroom_id'], $sid);
            }
            if (($d['status'] ?? 'aktif') !== 'aktif') {
                $this->moveStudent($s, null, $sid);
            }
        });
        AuditEvent::log($id ? 'siswa_diubah' : 'siswa_dibuat', $s, ['code' => $d['internal_code']]);
        return ['id' => $s->id];
    }

    /** Pindah kelas: keanggotaan lama ditutup (effective_to), yang baru dibuka; riwayat sesi tidak berubah (KL-AT-02). */
    private function moveStudent(Student $s, ?string $classroomId, int $sid): void
    {
        $cur = Enrollment::where('student_id', $s->id)->where('status', 'aktif')->whereNull('effective_to')->first();
        if ($cur && $cur->classroom_id === $classroomId) {
            return;
        }
        if ($cur) {
            $cur->update(['effective_to' => now()->subDay()->toDateString(), 'status' => 'keluar']);
        }
        if ($classroomId) {
            Classroom::where('school_id', $sid)->findOrFail($classroomId);
            Enrollment::create(['school_id' => $sid, 'student_id' => $s->id, 'classroom_id' => $classroomId, 'effective_from' => now()->toDateString(), 'status' => 'aktif', 'created_by' => $this->user()->id]);
        }
    }

    /**
     * Impor daftar siswa (CSV: id_internal;nama;kode_kelas). Mode "pratinjau" memvalidasi duplikasi dan perubahan keanggotaan tanpa menyimpan.
     */
    public function importStudents(Request $r)
    {
        $this->ensure($this->user()->isOperator(), 'mengimpor siswa');
        $sid = $this->schoolId();
        $r->validate(['file' => 'required|file|max:2048', 'commit' => 'boolean']);
        $text = file_get_contents($r->file('file')->getRealPath());
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $lines = preg_split('/\r\n|\r|\n/', trim($text));
        $sep = substr_count($lines[0] ?? '', ';') >= substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $year = AcademicYear::where('school_id', $sid)->where('is_active', true)->first();
        abort_if(! $year, 422, 'Belum ada tahun ajaran aktif.');
        $classes = Classroom::where('school_id', $sid)->where('academic_year_id', $year->id)->get()->keyBy(fn ($c) => strtoupper($c->code));
        $rows = [];
        $seen = [];
        foreach ($lines as $i => $line) {
            $cols = array_map('trim', str_getcsv($line, $sep));
            if ($i === 0 && preg_match('/id|nis|kode/i', $cols[0] ?? '') && preg_match('/nama/i', $cols[1] ?? '')) {
                continue;
            }
            if (count(array_filter($cols)) === 0) {
                continue;
            }
            [$code, $name, $cls] = array_pad($cols, 3, '');
            $row = ['line' => $i + 1, 'code' => $code, 'name' => $name, 'class' => $cls, 'action' => null, 'errors' => [], 'notes' => []];
            if ($code === '' || $name === '') {
                $row['errors'][] = 'ID internal dan nama wajib diisi.';
            }
            if (isset($seen[$code])) {
                $row['errors'][] = 'ID internal ganda di berkas (baris '.$seen[$code].').';
            }
            $seen[$code] = $i + 1;
            $c = $cls !== '' ? ($classes[strtoupper($cls)] ?? null) : null;
            if ($cls !== '' && ! $c) {
                $row['errors'][] = 'Kode kelas "'.$cls.'" tidak ada di tahun ajaran aktif.';
            }
            $existing = $code !== '' ? Student::where('school_id', $sid)->where('internal_code', $code)->first() : null;
            if ($existing) {
                $cur = Enrollment::with('classroom')->where('student_id', $existing->id)->where('status', 'aktif')->whereNull('effective_to')->first();
                $row['action'] = 'perbarui';
                if ($existing->display_name !== $name) {
                    $row['notes'][] = 'Nama berubah: "'.$existing->display_name.'" → "'.$name.'"';
                }
                if ($c && $cur?->classroom_id !== $c->id) {
                    $row['notes'][] = 'Pindah kelas: '.($cur?->classroom?->name ?? 'belum ada kelas').' → '.$c->name;
                }
                if (! $row['notes']) {
                    $row['action'] = 'tetap';
                }
            } else {
                $row['action'] = 'baru';
                $similar = $name !== '' ? Student::where('school_id', $sid)->where('display_name', $name)->value('internal_code') : null;
                if ($similar) {
                    $row['notes'][] = 'Nama sama dengan siswa ber-ID '.$similar.'. Pastikan bukan orang yang sama.';
                }
            }
            $row['classroom_id'] = $c?->id;
            $rows[] = $row;
        }
        $ok = array_filter($rows, fn ($x) => ! $x['errors']);
        $summary = ['total' => count($rows), 'baru' => count(array_filter($ok, fn ($x) => $x['action'] === 'baru')), 'perbarui' => count(array_filter($ok, fn ($x) => $x['action'] === 'perbarui')),
            'tetap' => count(array_filter($ok, fn ($x) => $x['action'] === 'tetap')), 'galat' => count($rows) - count($ok)];
        if ($r->boolean('commit')) {
            abort_if($summary['galat'] > 0, 422, 'Perbaiki '.$summary['galat'].' baris bergalat sebelum menyimpan.');
            DB::transaction(function () use ($ok, $sid) {
                foreach ($ok as $x) {
                    $s = Student::firstOrNew(['school_id' => $sid, 'internal_code' => $x['code']]);
                    $s->fill(['display_name' => $x['name'], 'status' => 'aktif'])->save();
                    if ($x['classroom_id']) {
                        $this->moveStudent($s, $x['classroom_id'], $sid);
                    }
                }
            });
            AuditEvent::log('siswa_diimpor', null, $summary);
            return ['saved' => true, 'summary' => $summary];
        }
        return ['saved' => false, 'summary' => $summary, 'rows' => $rows];
    }

    // ── Guru & penugasan ───────────────────────────────────────────
    public function staff()
    {
        $u = $this->user();
        $this->ensure($u->isOperator() || $u->isPrincipal() || $u->isAdmin(), 'melihat daftar guru');
        $sid = $this->schoolId();
        return User::where('school_id', $sid)->orderByRaw("case role when 'kepala_sekolah' then 0 when 'operator' then 1 else 2 end")->orderBy('name')->get()->map(fn ($x) => [
            'id' => $x->id, 'name' => $x->name, 'email' => $x->email, 'role' => $x->role, 'role_label' => $x->roleLabel(), 'nip' => $x->nip, 'status' => $x->status,
            'last_login_at' => $x->last_login_at?->toIso8601String(),
            'assignments' => TeacherAssignment::with('classroom', 'offering.subject')->where('user_id', $x->id)->current()->get()->map(fn ($a) => ($a->classroom?->name).' · '.($a->offering?->subject?->name ?? ucfirst($a->role)).($a->role === 'pengganti' ? ' (pengganti)' : ''))->values(),
        ]);
    }

    public function saveStaff(Request $r, ?int $id = null)
    {
        $this->operatorOnly();
        $sid = $this->schoolId();
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($id)],
            'role' => 'required|in:guru,operator,kepala_sekolah', 'nip' => 'nullable|string|max:30', 'status' => 'nullable|in:aktif,nonaktif', 'password' => 'nullable|string|min:8']);
        $x = $id ? User::where('school_id', $sid)->findOrFail($id) : new User(['school_id' => $sid]);
        $x->fill(['name' => $d['name'], 'email' => strtolower($d['email']), 'role' => $d['role'], 'nip' => $d['nip'] ?? null, 'status' => $d['status'] ?? 'aktif']);
        $temp = null;
        if (! empty($d['password'])) {
            $x->password = $d['password'];
        } elseif (! $id) {
            $temp = Str::password(10, symbols: false);
            $x->password = $temp;
        }
        $x->save();
        if (($d['status'] ?? 'aktif') === 'nonaktif') {
            ApiToken::where('user_id', $x->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        }
        AuditEvent::log($id ? 'pengguna_diubah' : 'pengguna_dibuat', $x, ['role' => $d['role'], 'status' => $d['status'] ?? 'aktif']);
        return ['id' => $x->id, 'temp_password' => $temp];
    }

    public function resetPassword(int $id)
    {
        $this->operatorOnly();
        $x = User::where('school_id', $this->schoolId())->findOrFail($id);
        $temp = Str::password(10, symbols: false);
        $x->update(['password' => $temp]);
        ApiToken::where('user_id', $x->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        AuditEvent::log('sandi_direset', $x);
        return ['temp_password' => $temp];
    }

    private function presentAssignment(TeacherAssignment $a): array
    {
        $today = now()->toDateString();
        $active = $a->status === 'aktif' && $a->starts_on->toDateString() <= $today && (! $a->ends_on || $a->ends_on->toDateString() >= $today);
        return ['id' => $a->id, 'user_id' => $a->user_id, 'teacher' => $a->user?->name, 'classroom_id' => $a->classroom_id, 'classroom' => $a->classroom?->name,
            'subject_offering_id' => $a->subject_offering_id, 'subject' => $a->offering?->subject?->name, 'role' => $a->role,
            'starts_on' => $a->starts_on?->toDateString(), 'ends_on' => $a->ends_on?->toDateString(), 'reason' => $a->reason,
            'delegated_by' => $a->delegator?->name, 'delegated_from' => $a->delegatedFrom?->name, 'status' => $a->status, 'active_now' => $active];
    }

    public function assignments(Request $r)
    {
        $u = $this->user();
        $this->ensure($u->isOperator() || $u->isPrincipal(), 'melihat penugasan');
        $q = TeacherAssignment::with('user', 'classroom', 'offering.subject', 'delegator', 'delegatedFrom')->where('school_id', $this->schoolId());
        if ($r->filled('user_id')) {
            $q->where('user_id', $r->user_id);
        }
        if ($r->filled('role')) {
            $q->where('role', $r->role);
        }
        return $q->orderByDesc('status')->orderByDesc('starts_on')->limit(500)->get()->map(fn ($a) => $this->presentAssignment($a));
    }

    /** Penugasan & delegasi guru pengganti (KL-MD-04): pengganti wajib periode dan alasan. */
    public function saveAssignment(Request $r, ?int $id = null)
    {
        $this->operatorOnly();
        $sid = $this->schoolId();
        $d = $r->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('school_id', $sid)->where('role', 'guru')],
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $sid)],
            'subject_offering_id' => 'nullable|integer', 'role' => 'required|in:pengampu,wali,pengganti',
            'starts_on' => 'required|date', 'ends_on' => 'nullable|date|after_or_equal:starts_on', 'reason' => 'nullable|string|max:250',
            'delegated_from_user_id' => 'nullable|integer', 'status' => 'nullable|in:aktif,berakhir,dicabut',
        ]);
        if ($d['role'] === 'pengganti') {
            abort_if(empty($d['ends_on']) || empty($d['reason']), 422, 'Guru pengganti wajib memiliki periode (tanggal selesai) dan alasan delegasi.');
        }
        $c = Classroom::findOrFail($d['classroom_id']);
        if (! empty($d['subject_offering_id'])) {
            $o = SubjectOffering::findOrFail($d['subject_offering_id']);
            if ($err = Catalog::validateOffering($c, $o)) {
                abort(422, $err);
            }
        }
        $a = $id ? TeacherAssignment::where('school_id', $sid)->findOrFail($id) : new TeacherAssignment(['school_id' => $sid]);
        $a->fill($d + ['delegated_by' => $d['role'] === 'pengganti' ? $this->user()->id : null, 'status' => $d['status'] ?? 'aktif'])->save();
        AuditEvent::log($d['role'] === 'pengganti' ? 'delegasi_guru' : ($id ? 'penugasan_diubah' : 'penugasan_dibuat'), $a, $d);
        return ['id' => $a->id];
    }

    // ── Perangkat IFP ──────────────────────────────────────────────
    public function devices()
    {
        $u = $this->user();
        $this->ensure($u->isOperator() || $u->isPrincipal() || $u->isAdmin(), 'melihat perangkat');
        $stale = config('kelas.device_stale_hours');
        return Device::where('school_id', $this->schoolId())->orderBy('name')->get()->map(fn ($d) => [
            'id' => $d->id, 'name' => $d->name, 'location' => $d->location, 'status' => $d->status, 'app_version' => $d->app_version,
            'pairing_code' => $d->status === 'menunggu_pasang' && $d->pairing_expires_at?->isFuture() ? $d->pairing_code : null,
            'pairing_expires_at' => $d->pairing_expires_at?->toIso8601String(),
            'last_seen_at' => $d->last_seen_at?->toIso8601String(), 'last_sync_at' => $d->last_sync_at?->toIso8601String(),
            'stale' => $d->status === 'aktif' && (! $d->last_sync_at || $d->last_sync_at->lt(now()->subHours($stale))),
            'pending_reported' => $d->pending_reported, 'storage' => $d->last_storage,
            'active_tokens' => ApiToken::where('device_id', $d->id)->whereNull('revoked_at')->where('expires_at', '>', now())->count(),
            'sessions' => \App\Models\ClassSession::where('device_id', $d->id)->count(),
        ]);
    }

    public function saveDevice(Request $r, ?string $id = null)
    {
        $this->operatorOnly();
        $sid = $this->schoolId();
        $d = $r->validate(['name' => 'required|string|max:80', 'location' => 'nullable|string|max:120']);
        $dev = $id ? Device::where('school_id', $sid)->findOrFail($id) : new Device(['school_id' => $sid, 'status' => 'menunggu_pasang', 'registered_by' => $this->user()->id]);
        $dev->fill($d)->save();
        if (! $id) {
            $this->newPairing($dev);
        }
        AuditEvent::log($id ? 'perangkat_diubah' : 'perangkat_didaftarkan', $dev, $d);
        return ['id' => $dev->id, 'pairing_code' => $dev->pairing_code];
    }

    private function newPairing(Device $dev): void
    {
        do {
            $code = strtoupper(Str::random(4).'-'.Str::random(4));
            $code = strtr($code, ['0' => 'X', 'O' => 'Y', 'I' => 'Z', '1' => 'W', 'L' => 'K']);
        } while (Device::where('pairing_code', $code)->exists());
        $dev->forceFill(['pairing_code' => $code, 'pairing_expires_at' => now()->addDays(2)])->save();
    }

    public function repairDevice(string $id)
    {
        $this->operatorOnly();
        $dev = Device::where('school_id', $this->schoolId())->findOrFail($id);
        ApiToken::where('device_id', $dev->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $dev->forceFill(['status' => 'menunggu_pasang', 'secret_hash' => null])->save();
        $this->newPairing($dev);
        AuditEvent::log('perangkat_pasang_ulang', $dev);
        return ['pairing_code' => $dev->pairing_code];
    }

    public function revokeDevice(string $id)
    {
        $this->operatorOnly();
        $dev = Device::where('school_id', $this->schoolId())->findOrFail($id);
        ApiToken::where('device_id', $dev->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $dev->forceFill(['status' => 'dicabut', 'secret_hash' => null, 'pairing_code' => null])->save();
        AuditEvent::log('perangkat_dicabut', $dev);
        return ['ok' => true];
    }

    // ── Rubrik, mapel aktif, program SMK ───────────────────────────
    public function rubric()
    {
        return RubricLevel::where('school_id', $this->schoolId())->orderBy('sort')->get();
    }

    public function saveRubric(Request $r)
    {
        $this->operatorOnly();
        $sid = $this->schoolId();
        $levels = $r->validate(['levels' => 'required|array|min:2|max:6', 'levels.*.code' => 'required|string|max:10', 'levels.*.name' => 'required|string|max:80',
            'levels.*.description' => 'nullable|string|max:250', 'levels.*.id' => 'nullable|integer'])['levels'];
        DB::transaction(function () use ($levels, $sid) {
            $keep = [];
            foreach ($levels as $i => $l) {
                $row = ! empty($l['id']) ? RubricLevel::where('school_id', $sid)->find($l['id']) : null;
                $row ??= new RubricLevel(['school_id' => $sid]);
                $row->fill(['code' => $l['code'], 'name' => $l['name'], 'description' => $l['description'] ?? null, 'sort' => $i, 'status' => 'aktif'])->save();
                $keep[] = $row->id;
            }
            RubricLevel::where('school_id', $sid)->whereNotIn('id', $keep)->update(['status' => 'nonaktif']);
        });
        AuditEvent::log('rubrik_diubah', null, ['levels' => array_column($levels, 'code')]);
        return ['ok' => true];
    }

    public function subjectSettings()
    {
        $sid = $this->schoolId();
        $year = AcademicYear::where('school_id', $sid)->where('is_active', true)->first();
        $school = \App\Models\School::find($sid);
        $levels = $school->jenjang === 'SMK' ? ['SMK'] : [$school->jenjang];
        $q = SubjectOffering::with('subject', 'level', 'program')->whereIn('education_level_id', EducationLevel::whereIn('code', $levels)->pluck('id'))
            ->whereHas('subject', fn ($w) => $w->whereNull('school_id')->orWhere('school_id', $sid));
        if ($year) {
            $q->where('curriculum_version_id', $year->curriculum_version_id);
        }
        $progs = SchoolProgram::where('school_id', $sid)->where('status', 'aktif')->pluck('vocational_program_id');
        $q->where(fn ($w) => $w->whereNull('vocational_program_id')->orWhereIn('vocational_program_id', $progs));
        $off = SchoolSubjectSetting::where('school_id', $sid)->pluck('active', 'subject_offering_id');
        return $q->orderBy('grade')->get()->map(fn ($o) => ['id' => $o->id, 'subject' => $o->subject->name, 'code' => $o->subject->code, 'group' => $o->subject->group,
            'local' => (bool) $o->subject->school_id, 'level' => $o->level->code, 'grade' => $o->grade, 'program' => $o->program?->name, 'active' => (bool) ($off[$o->id] ?? true)]);
    }

    public function saveSubjectSetting(Request $r, int $offeringId)
    {
        $this->operatorOnly();
        $sid = $this->schoolId();
        $active = $r->boolean('active');
        SchoolSubjectSetting::updateOrCreate(['school_id' => $sid, 'subject_offering_id' => $offeringId], ['active' => $active, 'changed_by' => $this->user()->id]);
        AuditEvent::log('mapel_sekolah_diubah', null, ['offering' => $offeringId, 'active' => $active]);
        return ['ok' => true];
    }

    public function programs()
    {
        return SchoolProgram::with('program')->where('school_id', $this->schoolId())->get()->map(fn ($p) => ['id' => $p->id, 'program_id' => $p->vocational_program_id,
            'code' => $p->program->code, 'name' => $p->program->name, 'field' => $p->program->field, 'duration_years' => $p->program->duration_years, 'four_year' => $p->four_year, 'status' => $p->status]);
    }

    public function savePrograms(Request $r)
    {
        $this->operatorOnly();
        $sid = $this->schoolId();
        $d = $r->validate(['program_id' => 'required|exists:vocational_programs,id', 'four_year' => 'boolean', 'status' => 'required|in:aktif,nonaktif']);
        $prog = \App\Models\VocationalProgram::findOrFail($d['program_id']);
        abort_if(! empty($d['four_year']) && $prog->duration_years < 4, 422, 'Program ini bukan program empat tahun.');
        SchoolProgram::updateOrCreate(['school_id' => $sid, 'vocational_program_id' => $d['program_id']], ['four_year' => $d['four_year'] ?? false, 'status' => $d['status']]);
        AuditEvent::log('program_sekolah_diubah', null, $d);
        return ['ok' => true];
    }
}
