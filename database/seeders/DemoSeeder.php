<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\ClassSession;
use App\Models\ClassSubject;
use App\Models\Classroom;
use App\Models\CurriculumVersion;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\LessonPlan;
use App\Models\MediaVersion;
use App\Models\RubricLevel;
use App\Models\School;
use App\Models\SchoolProgram;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\TeacherAssignment;
use App\Models\TeacherNote;
use App\Models\User;
use App\Models\VocationalProgram;
use App\Services\Catalog;
use App\Services\MediaLibrary;
use App\Services\PlanService;
use App\Services\SessionEditor;
use App\Services\SyncService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Data contoh Pluto Kelas: 4 sekolah (SD, SMP, SMA, SMK), guru, kelas, siswa, IFP, Pustaka Media,
 * rencana sesi, dan ±120 sesi yang dikirim melalui jalur sinkronisasi yang sama dengan IFP sungguhan.
 * Semua akun memakai kata sandi PlutoDemo2026.
 */
class DemoSeeder extends Seeder
{
    private string $pw;
    private array $media = [];   // file => MediaVersion
    private array $staff = [];   // key => User
    private array $classes = []; // key => Classroom
    private array $devices = []; // key => Device
    private array $off = [];     // cache offering
    private int $nameIdx = 0;

    private const FIRST = ['Aditya', 'Aisyah', 'Alya', 'Andika', 'Anisa', 'Arif', 'Ayu', 'Bagas', 'Bayu', 'Bella', 'Bima', 'Cahya', 'Citra', 'Daffa', 'Dewi', 'Dimas', 'Dinda', 'Eka', 'Fadil', 'Fajar',
        'Farah', 'Fikri', 'Gilang', 'Hana', 'Hafiz', 'Indah', 'Intan', 'Irfan', 'Jihan', 'Kevin', 'Kirana', 'Laras', 'Lutfi', 'Maya', 'Nabila', 'Naufal', 'Nisa', 'Novi', 'Oki', 'Putri', 'Qori',
        'Raka', 'Rara', 'Reza', 'Rizki', 'Salsa', 'Sekar', 'Tegar', 'Tiara', 'Umar', 'Vina', 'Wulan', 'Yoga', 'Yusuf', 'Zahra', 'Zaki', 'Galang', 'Keisha', 'Rafi', 'Syifa', 'Tasya', 'Aurel',
        'Bintang', 'Damar', 'Elsa', 'Gita', 'Haikal', 'Ilham', 'Joko', 'Kayla', 'Lintang', 'Mutiara', 'Nadia', 'Pandu', 'Ratna', 'Satria', 'Teguh', 'Wahyu', 'Yasmin', 'Zidan'];
    private const LAST = ['Pratama', 'Saputra', 'Lestari', 'Wijaya', 'Ramadhan', 'Kusuma', 'Hidayat', 'Nugroho', 'Permata', 'Siregar', 'Rahmawati', 'Purnomo', 'Santoso', 'Utami', 'Setiawan', 'Maharani',
        'Firmansyah', 'Anggraini', 'Simanjuntak', 'Wibowo', 'Putra', 'Puspita', 'Halim', 'Nasution', 'Hakim', 'Sari', 'Daulay', 'Gunawan', 'Wulandari', 'Pangestu', 'Tanjung', 'Harahap'];

    public function run(): void
    {
        mt_srand(2026);
        $this->pw = config('kelas.demo_password', 'PlutoDemo2026');
        $this->user('Admin Platform Pluto', 'admin@pluto-demo.id', 'admin_platform', null);

        $this->schoolSD();
        $this->schoolSMP();
        $this->schoolSMA();
        $this->schoolSMK();
        Auth::logout();
    }

    // ── Pembantu umum ──────────────────────────────────────────────
    private function user(string $name, string $email, string $role, ?int $schoolId, ?string $nip = null): User
    {
        return User::updateOrCreate(['email' => $email], ['name' => $name, 'role' => $role, 'school_id' => $schoolId, 'password' => $this->pw, 'status' => 'aktif', 'nip' => $nip]);
    }

    private function students(School $s, Classroom $c, int $n, string $prefix, ?string $from = null): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $name = self::FIRST[($this->nameIdx * 13 + 5) % count(self::FIRST)].' '.self::LAST[($this->nameIdx * 7 + intdiv($this->nameIdx, 80) * 3) % count(self::LAST)];
            $this->nameIdx++;
            $st = Student::create(['school_id' => $s->id, 'internal_code' => $prefix.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'display_name' => $name]);
            Enrollment::create(['school_id' => $s->id, 'student_id' => $st->id, 'classroom_id' => $c->id, 'effective_from' => $from ?? $c->academicYear->starts_on, 'status' => 'aktif']);
            $out[] = $st;
        }
        return $out;
    }

    private function classroom(School $s, AcademicYear $y, string $level, int $grade, string $code, string $name, ?User $homeroom, ?string $prog = null, bool $roster = true, ?string $schedule = null): Classroom
    {
        $c = Classroom::create(['school_id' => $s->id, 'academic_year_id' => $y->id, 'education_level_id' => Catalog::levelId($level), 'grade' => $grade,
            'vocational_program_id' => $prog ? VocationalProgram::where('code', $prog)->value('id') : null, 'code' => $code, 'name' => $name,
            'homeroom_teacher_id' => $homeroom?->id, 'roster_enabled' => $roster, 'schedule' => $schedule]);
        if ($homeroom) {
            TeacherAssignment::create(['school_id' => $s->id, 'user_id' => $homeroom->id, 'classroom_id' => $c->id, 'role' => 'wali', 'starts_on' => $y->starts_on, 'ends_on' => $y->ends_on]);
        }
        $c->setRelation('academicYear', $y);
        return $c;
    }

    private function offering(Classroom $c, string $subjectCode): SubjectOffering
    {
        $k = $c->id.$subjectCode;
        if (! isset($this->off[$k])) {
            $sid = Subject::where('code', $subjectCode)->whereNull('school_id')->value('id') ?? Subject::where('code', $subjectCode)->where('school_id', $c->school_id)->value('id');
            $q = SubjectOffering::where('subject_id', $sid)->where('education_level_id', $c->education_level_id)->where('grade', $c->grade)
                ->where('curriculum_version_id', $c->academicYear->curriculum_version_id)
                ->where(fn ($w) => $w->whereNull('vocational_program_id')->orWhere('vocational_program_id', $c->vocational_program_id));
            $this->off[$k] = $q->firstOrFail();
            ClassSubject::firstOrCreate(['classroom_id' => $c->id, 'subject_offering_id' => $this->off[$k]->id]);
        }
        return $this->off[$k];
    }

    private function assign(Classroom $c, User $u, string $subjectCode, string $role = 'pengampu', ?string $from = null, ?string $to = null, ?string $reason = null, ?User $by = null, ?User $fromUser = null): void
    {
        $o = $this->offering($c, $subjectCode);
        TeacherAssignment::create(['school_id' => $c->school_id, 'user_id' => $u->id, 'classroom_id' => $c->id, 'subject_offering_id' => $o->id, 'role' => $role,
            'starts_on' => $from ?? $c->academicYear->starts_on, 'ends_on' => $to ?? $c->academicYear->ends_on, 'reason' => $reason, 'delegated_by' => $by?->id, 'delegated_from_user_id' => $fromUser?->id]);
    }

    private function device(School $s, string $name, string $loc, ?User $by = null): Device
    {
        return Device::create(['school_id' => $s->id, 'name' => $name, 'location' => $loc, 'status' => 'aktif', 'secret_hash' => hash('sha256', 'pld_demo_'.Str::random(20)),
            'app_version' => '1.0.0', 'registered_by' => $by?->id, 'last_seen_at' => now()]);
    }

    private function rubric(School $s): void
    {
        foreach ([['BB', 'Belum berkembang', 'Sebagian besar kelas belum menunjukkan capaian tujuan.'], ['MB', 'Mulai berkembang', 'Sebagian kelas mulai menunjukkan capaian dengan bantuan.'],
            ['BSH', 'Berkembang sesuai harapan', 'Sebagian besar kelas mencapai tujuan secara mandiri.'], ['BSB', 'Berkembang sangat baik', 'Kelas melampaui tujuan dan mampu menjelaskan kepada teman.']] as $i => [$c, $n, $d]) {
            RubricLevel::create(['school_id' => $s->id, 'code' => $c, 'name' => $n, 'description' => $d, 'sort' => $i]);
        }
    }

    private function importMedia(School $s, array $files, ?User $by): void
    {
        foreach ($files as $f) {
            $path = database_path('seeders/media/'.$f);
            $res = MediaLibrary::import($path, $f, $s->id, $by, str_contains($f, 'v1.1') ? 'studio' : 'contoh', 'Data contoh Pluto Edukasi');
            $this->media[$f] = $res['version'];
        }
    }

    private function plan(User $u, Classroom $c, string $subject, ?string $mediaFile, Carbon $at, int $minutes = 70, ?string $title = null, array $extra = []): LessonPlan
    {
        Auth::setUser($u);
        $mv = $mediaFile ? $this->media[$mediaFile] : null;
        return PlanService::save($u, $extra + [
            'classroom_id' => $c->id, 'subject_offering_id' => $this->offering($c, $subject)->id, 'media_version_id' => $mv?->id,
            'title' => $title ?? ($mv?->title ?? 'Sesi '.$c->name), 'target' => 'Kelas mencapai tujuan pembelajaran melalui aktivitas bersama di IFP.',
            'scheduled_at' => $at->toDateTimeString(), 'duration_minutes' => $minutes, 'status' => 'siap',
            'activities' => collect($mv?->pages_index ?? [])->filter(fn ($p) => $p['activities'])->map(fn ($p) => ['page_uid' => $p['uid'], 'page_no' => $p['no'], 'page_title' => $p['title'],
                'key' => $p['activities'][0]['key'], 'label' => $p['activities'][0]['label'], 'instruction' => $p['activities'][0]['instruction'], 'objective_ids' => $p['activities'][0]['objective_ids']])->values()->all(),
        ]);
    }

    private const TOTALS = ['quiz' => 5, 'collab' => 4, 'match' => 4, 'sequence' => 1, 'dragdrop' => 8, 'label' => 3, 'fraction' => 2];

    /**
     * Simulasikan satu sesi IFP lengkap lalu kirim lewat SyncService (jalur yang sama dengan IFP).
     * @return array [sessionId, response]
     */
    private function simulate(Device $dev, User $teacher, Classroom $c, ?LessonPlan $plan, Carbon $start, array $o = []): array
    {
        $mv = $plan?->mediaVersion ?? (isset($o['media']) ? $this->media[$o['media']] : null);
        $sid = (string) Str::uuid();
        $seq = 0;
        $t = $start->copy();
        $ev = [];
        $add = function (string $type, array $p = [], int $advance = 0) use (&$ev, &$seq, &$t) {
            $t->addSeconds($advance);
            $ev[] = ['event_id' => (string) Str::uuid(), 'sequence_no' => ++$seq, 'type' => $type, 'occurred_at' => $t->toIso8601String(), 'payload' => $p];
        };
        $add('session_started', ['mode' => 'kelas']);
        $roster = [];
        if ($c->roster_enabled) {
            foreach ($c->activeStudents($start) as $st) {
                $roster[] = ['student_id' => $st->id, 'internal_code' => $st->internal_code, 'display_name' => $st->display_name];
            }
            foreach ($roster as $i => $r) {
                $x = mt_rand(1, 100);
                $status = $x <= 90 ? 'hadir' : ($x <= 94 ? 'sakit' : ($x <= 97 ? 'izin' : 'alpa'));
                $add('attendance_set', ['student_id' => $r['student_id'], 'status' => $status, 'note' => $status === 'sakit' ? 'Surat dari orang tua' : null, 'base_revision' => 0], 4);
            }
            $add('attendance_finalized', [], 30);
        }
        $level = $o['skill'] ?? 0.78;
        $paused = 0;
        if ($mv) {
            foreach ($mv->pages_index as $i => $p) {
                $add('page_viewed', ['page_uid' => $p['uid'], 'page_no' => $p['no'], 'page_title' => $p['title']], mt_rand(120, 420));
                foreach ($p['activities'] as $a) {
                    $tpl = $a['template'];
                    $tot = self::TOTALS[$tpl] ?? null;
                    $hard = ($o['hard'] ?? null) === $p['no'];
                    $acc = max(0.15, min(1, $level + (mt_rand(-18, 14) / 100) - ($hard ? 0.38 : 0)));
                    $pl = ['activity_id' => $a['key'], 'template' => $tpl, 'title' => $a['label'].': '.Str::limit($a['instruction'] ?: $p['title'], 60), 'page_uid' => $p['uid'], 'page_title' => $p['title'],
                        'objective_ids' => $a['objective_ids'], 'completed' => true];
                    if ($tot) {
                        $pl['total'] = $tot;
                        $pl['correct'] = (int) round($tot * $acc);
                    }
                    $add('activity_completed', $pl, mt_rand(90, 300));
                    if ($hard && $tot) {
                        $add('result_recorded', ['activity_key' => $a['key'], 'activity_title' => $pl['title'], 'page_title' => $p['title'], 'template' => $tpl, 'objective_refs' => $a['objective_ids'],
                            'attempts' => 1, 'completed' => true, 'correct' => $pl['correct'], 'total' => $tot, 'difficulty_note' => $o['difficulty'] ?? 'Banyak siswa ragu saat menjawab; perlu contoh tambahan.',
                            'needs_repeat' => true, 'verified' => true, 'base_revision' => 0], 20);
                    }
                }
                if ($i === 3 && ! empty($o['pause'])) {
                    $add('session_paused', [], 30);
                    $paused = $o['pause'];
                    $add('session_resumed', [], $paused);
                }
            }
        }
        if ($o['cancel'] ?? false) {
            $add('session_cancelled', ['reason' => $o['cancel']], 300);
        }
        $objs = $plan ? $plan->objectives : collect();
        $levels = RubricLevel::where('school_id', $c->school_id)->orderBy('sort')->pluck('code')->all();
        foreach ($objs as $j => $obj) {
            $ix = min(3, max(0, (int) round($level * 4) - 1 + (($o['hard'] ?? null) && $j === 0 ? -1 : 0) + mt_rand(-1, 0)));
            $add('observation_set', ['objective_ref' => $obj->ref ?? ('g'.$obj->id), 'objective_code' => $obj->code, 'objective_text' => $obj->text, 'rubric_level_code' => $levels[$ix] ?? 'BSH', 'base_revision' => 0], 15);
        }
        foreach ($o['notes'] ?? [] as $n) {
            $add('note_saved', ['note_id' => (string) Str::uuid(), 'kind' => $n[0], 'body' => $n[1], 'visibility' => $n[2] ?? 'pribadi', 'base_revision' => 0], 40);
        }
        foreach ($o['follow'] ?? [] as $f) {
            $obj = $objs->get($f[1] ?? 0);
            $add('follow_up_saved', ['follow_up_id' => (string) Str::uuid(), 'action' => $f[0], 'objective_ref' => $obj ? ($obj->ref ?? 'g'.$obj->id) : null, 'objective_text' => $obj?->text,
                'description' => $f[2], 'due_on' => $start->copy()->addDays($f[3] ?? 7)->toDateString(), 'status' => $f[4] ?? 'terbuka'], 20);
        }
        if (! ($o['cancel'] ?? false) && ! ($o['running'] ?? false)) {
            $add('results_finalized', [], 30);
            $add('session_ended', [], 60);
        }
        $status = ($o['cancel'] ?? false) ? 'dibatalkan' : (($o['running'] ?? false) ? 'berlangsung' : 'menunggu_sinkron');
        $batch = [
            'schema_version' => '1.0', 'device_id' => $dev->id, 'idempotency_key' => (string) Str::uuid(), 'app_version' => '1.0.0',
            'sent_at' => isset($o['clock_skew']) ? now()->addSeconds($o['clock_skew'])->toIso8601String() : now()->toIso8601String(),
            'sessions' => [[
                'local_session_id' => $sid, 'lesson_plan_id' => $plan?->id, 'classroom_id' => $c->id, 'subject_offering_id' => $plan?->subject_offering_id ?? ($o['offering'] ?? null),
                'media_id' => $o['media_uid'] ?? $mv?->media->media_uid, 'media_version' => $o['media_version'] ?? $mv?->version, 'status' => $status,
                'started_at' => $start->toIso8601String(), 'ended_at' => ($o['running'] ?? false) ? null : $t->toIso8601String(), 'paused_seconds' => $paused, 'device_tz' => $c->school->timezone ?? 'Asia/Jakarta',
                'snapshot' => ['media_title' => $o['media_title'] ?? $mv?->title, 'plan_title' => $plan?->title],
                'roster_snapshot' => $roster, 'events' => $ev,
            ]],
        ];
        [, $res] = (new SyncService($teacher, $dev))->handle($batch, '10.0.0.'.mt_rand(2, 250));
        $dev->forceFill(['last_sync_at' => $t->copy()->addMinutes(mt_rand(2, 40))->min(now())])->save();
        return [$sid, $res, $batch];
    }

    /** Hari sekolah (Senin–Jumat) mundur dari kemarin. */
    private function schoolDays(int $n): array
    {
        $out = [];
        $d = now()->subDay()->startOfDay();
        while (count($out) < $n) {
            if (! $d->isWeekend()) {
                $out[] = $d->copy();
            }
            $d->subDay();
        }
        return array_reverse($out);
    }

    // ── SD Negeri Harapan Bangsa (data paling lengkap) ─────────────
    private function schoolSD(): void
    {
        $s = School::create(['code' => 'HARAPAN1', 'name' => 'SD Negeri Harapan Bangsa', 'npsn' => '90000001', 'jenjang' => 'SD', 'address' => 'Jl. Merdeka No. 12', 'city' => 'Kota Bandung']);
        $D = '@sdnharapan.sch.id';
        $op = $this->user('Siti Rahmawati, S.Pd.', 'siti.rahmawati'.$D, 'operator', $s->id, '198703122010012004');
        $this->user('Drs. Hendra Gunawan, M.Pd.', 'hendra.gunawan'.$D, 'kepala_sekolah', $s->id, '197005141995121002');
        $T = [];
        foreach ([['rina', 'Rina Kartika, S.Pd.', 'rina.kartika'], ['bambang', 'Bambang Sutrisno, S.Pd.', 'bambang.sutrisno'], ['nur', 'Nur Aini, S.Pd.', 'nur.aini'],
            ['yohanes', 'Yohanes Pratama, S.Pd.', 'yohanes.pratama'], ['ahmad', 'Ahmad Fauzi, S.Pd.', 'ahmad.fauzi'], ['dewi', 'Dewi Anggraini, S.Pd.', 'dewi.anggraini'],
            ['lestari', 'Lestari Wulandari, S.Pd.', 'lestari.wulandari']] as [$k, $n, $e]) {
            $T[$k] = $this->user($n, $e.$D, 'guru', $s->id);
        }
        $v22 = CurriculumVersion::where('code', 'KM-2022')->first();
        $v25 = CurriculumVersion::where('code', 'KM-2025')->first();
        $old = AcademicYear::create(['school_id' => $s->id, 'name' => '2025/2026', 'starts_on' => '2025-07-14', 'ends_on' => '2026-06-26', 'curriculum_version_id' => $v22->id, 'is_active' => false]);
        $y = AcademicYear::create(['school_id' => $s->id, 'name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-25', 'curriculum_version_id' => $v25->id, 'is_active' => true]);
        $this->rubric($s);

        // Kelas lama (2025/2026) untuk riwayat & AT-14
        $old4 = $this->classroom($s, $old, 'SD', 4, '4A', '4A (2025/2026)', $T['rina'], schedule: 'Senin–Jumat 07.00–12.30');
        $this->assign($old4, $T['rina'], 'MAT');
        $oldStudents = $this->students($s, $old4, 24, 'HB25-4A-', '2025-07-14');
        Enrollment::where('classroom_id', $old4->id)->update(['effective_to' => '2026-06-26', 'status' => 'keluar']);

        $C = [];
        $C['1A'] = $this->classroom($s, $y, 'SD', 1, '1A', 'Kelas 1A', $T['yohanes'], schedule: 'Senin–Jumat 07.00–10.30');
        $C['2A'] = $this->classroom($s, $y, 'SD', 2, '2A', 'Kelas 2A', $T['nur'], schedule: 'Senin–Jumat 07.00–11.00');
        $C['3A'] = $this->classroom($s, $y, 'SD', 3, '3A', 'Kelas 3A', $T['bambang'], schedule: 'Senin–Jumat 07.00–11.30');
        $C['4A'] = $this->classroom($s, $y, 'SD', 4, '4A', 'Kelas 4A', $T['rina'], schedule: 'Senin–Jumat 07.00–12.30');
        $C['4B'] = $this->classroom($s, $y, 'SD', 4, '4B', 'Kelas 4B', null, roster: false, schedule: 'Senin–Jumat 07.00–12.30 (tanpa roster: kehadiran dicatat di buku kelas)');
        $C['5A'] = $this->classroom($s, $y, 'SD', 5, '5A', 'Kelas 5A', $T['ahmad'], schedule: 'Senin–Jumat 07.00–12.30');
        $C['6A'] = $this->classroom($s, $y, 'SD', 6, '6A', 'Kelas 6A', $T['dewi'], schedule: 'Senin–Jumat 07.00–13.00');
        foreach (['1A' => 26, '2A' => 27, '3A' => 28, '4A' => 26, '5A' => 0, '6A' => 27] as $k => $n) {
            if ($n) {
                $this->students($s, $C[$k], $n, 'HB-'.$k.'-');
            }
        }
        // Siswa 4A tahun lalu naik ke 5A (keanggotaan baru, riwayat lama tetap)
        foreach ($oldStudents as $st) {
            Enrollment::create(['school_id' => $s->id, 'student_id' => $st->id, 'classroom_id' => $C['5A']->id, 'effective_from' => '2026-07-13', 'status' => 'aktif']);
        }
        $extra = $this->students($s, $C['5A'], 3, 'HB-5A-');
        // Satu siswa pindah sekolah bulan lalu (riwayat sesi sebelumnya tetap memuatnya)
        $moved = $oldStudents[5];

        $this->assign($C['1A'], $T['yohanes'], 'BIN');
        $this->assign($C['1A'], $T['yohanes'], 'MAT');
        $this->assign($C['1A'], $T['yohanes'], 'PJOK');
        $this->assign($C['2A'], $T['nur'], 'MULOK'); // Bahasa Inggris kelas II lewat muatan lokal (Permendikdasmen 13/2025: wajib mulai kelas III)
        $this->assign($C['2A'], $T['dewi'], 'PP');
        $this->assign($C['2A'], $T['dewi'], 'SB');
        $this->assign($C['3A'], $T['bambang'], 'MAT');
        $this->assign($C['3A'], $T['bambang'], 'IPAS');
        $this->assign($C['3A'], $T['bambang'], 'BIN');
        $this->assign($C['4A'], $T['rina'], 'MAT');
        $this->assign($C['4A'], $T['rina'], 'IPAS');
        $this->assign($C['4A'], $T['rina'], 'PP');
        $this->assign($C['4B'], $T['rina'], 'MAT');
        $this->assign($C['5A'], $T['ahmad'], 'MAT');
        $this->assign($C['5A'], $T['ahmad'], 'BIN');
        $this->assign($C['5A'], $T['dewi'], 'IPAS');
        $this->assign($C['5A'], $T['ahmad'], 'MULOK');
        $this->assign($C['6A'], $T['dewi'], 'IPAS');
        $this->assign($C['6A'], $T['nur'], 'BING');
        $this->assign($C['6A'], $T['ahmad'], 'MAT');
        // Delegasi guru pengganti (KL-MD-04): Lestari menggantikan Rina di 4A Matematika selama pelatihan
        $this->assign($C['4A'], $T['lestari'], 'MAT', 'pengganti', now()->subDays(4)->toDateString(), now()->addDays(10)->toDateString(),
            'Rina Kartika mengikuti pelatihan Guru Penggerak (surat tugas 421/2026)', $op, $T['rina']);

        $dev = [
            '4A' => $this->device($s, 'IFP Ruang 4A', 'Gedung B lantai 1', $op),
            '12' => $this->device($s, 'IFP Ruang 1A–2A', 'Gedung A (dipakai bergantian kelas 1A dan 2A)', $op),
            'lab' => $this->device($s, 'IFP Lab IPAS', 'Laboratorium IPAS', $op),
            '56' => $this->device($s, 'IFP Ruang 5A–6A', 'Gedung C', $op),
        ];
        $pending = Device::create(['school_id' => $s->id, 'name' => 'IFP Ruang 3A (baru)', 'location' => 'Gedung A lantai 2', 'status' => 'menunggu_pasang',
            'pairing_code' => 'HRPN-2026', 'pairing_expires_at' => now()->addDays(30), 'registered_by' => $op->id]);

        $sdFiles = array_values(array_filter(scandir(database_path('seeders/media')), fn ($f) => str_ends_with($f, '.pluto') && ! in_array($f, [
            'sistem-pernapasan-manusia.pluto', 'persamaan-linear-satu-variabel.pluto', 'hukum-newton-tentang-gerak.pluto', 'teks-eksposisi.pluto', 'k3-bengkel-jaringan.pluto',
            'algoritma-dan-pseudocode.pluto', 'keselamatan-proses-industri-kimia.pluto', 'mengenal-pecahan-v1.1.pluto'], true)));
        $this->importMedia($s, $sdFiles, $op);
        // Platform juga memberi akses materi SMP "Persamaan Linear" ke SD (untuk uji AT-12: ditolak karena lintas jenjang)
        $this->importMedia($s, ['persamaan-linear-satu-variabel.pluto'], $op);

        // Sesi tahun lalu (KM-2022, Mengenal Pecahan v1.0) → AT-14: snapshot tetap
        Auth::setUser($T['rina']);
        $pOld = $this->plan($T['rina'], $old4, 'MAT', 'mengenal-pecahan.pluto', Carbon::parse('2026-03-10 08:00'), 70, 'Mengenal Pecahan (2025/2026)');
        $this->simulate($dev['4A'], $T['rina'], $old4, $pOld, Carbon::parse('2026-03-10 08:05'), ['skill' => 0.7, 'hard' => 7,
            'notes' => [['refleksi', 'Siswa senang memotong pizza virtual. Penyebut masih sering tertukar dengan pembilang.', 'sekolah']],
            'follow' => [['ulang_materi', 1, 'Ulang pembilang/penyebut dengan kartu angka', 5, 'selesai']]]);

        // Pola mingguan: [kelas, guru, mapel, media, jam, perangkat, opsi]
        $weekly = [
            ['1A', 'yohanes', 'BIN', 'mengenal-huruf-vokal.pluto', '07:30', '12', ['skill' => 0.82]],
            ['1A', 'yohanes', 'MAT', 'penjumlahan-sampai-20.pluto', '09:15', '12', ['skill' => 0.74, 'hard' => 5]],
            ['2A', 'nur', 'MULOK', 'colors-and-shapes.pluto', '10:00', '12', ['skill' => 0.86]],
            ['2A', 'dewi', 'PP', 'aturan-di-rumah-dan-sekolah.pluto', '08:00', '12', ['skill' => 0.84]],
            ['3A', 'bambang', 'MAT', 'perkalian-sebagai-penjumlahan-berulang.pluto', '07:30', 'lab', ['skill' => 0.66, 'hard' => 6]],
            ['3A', 'bambang', 'IPAS', 'bagian-tubuh-tumbuhan.pluto', '09:45', 'lab', ['skill' => 0.8]],
            ['4A', 'rina', 'MAT', 'mengenal-pecahan.pluto', '07:30', '4A', ['skill' => 0.72, 'hard' => 6, 'pause' => 420]],
            ['4A', 'rina', 'IPAS', 'gaya-di-sekitar-kita.pluto', '10:15', '4A', ['skill' => 0.8]],
            ['4B', 'rina', 'MAT', 'mengenal-pecahan.pluto', '09:00', '4A', ['skill' => 0.69, 'hard' => 6]],
            ['5A', 'ahmad', 'MAT', 'luas-persegi-panjang-dan-segitiga.pluto', '07:30', '56', ['skill' => 0.71, 'hard' => 6]],
            ['5A', 'ahmad', 'BIN', 'menentukan-ide-pokok-paragraf.pluto', '10:00', '56', ['skill' => 0.62, 'hard' => 4]],
            ['5A', 'dewi', 'IPAS', 'keragaman-budaya-indonesia.pluto', '08:30', 'lab', ['skill' => 0.85]],
            ['6A', 'dewi', 'IPAS', 'sistem-tata-surya.pluto', '09:00', '56', ['skill' => 0.83]],
            ['6A', 'nur', 'BING', 'my-daily-activities.pluto', '11:00', '56', ['skill' => 0.77]],
            ['6A', 'ahmad', 'MAT', 'lingkaran-keliling-dan-luas.pluto', '07:30', '56', ['skill' => 0.64, 'hard' => 5]],
        ];
        $days = $this->schoolDays(25); // ±5 minggu
        $notesBank = [
            ['refleksi', 'Kelas antusias saat aktivitas seret-lepas; giliran maju perlu diatur agar semua kebagian.', 'pribadi'],
            ['kendala', 'IFP sempat tidak merespons sentuhan sekitar 3 menit; dimulai ulang dan sesi dilanjutkan.', 'sekolah'],
            ['respons', 'Sebagian besar siswa bisa menjelaskan kembali dengan bahasa sendiri.', 'sekolah'],
            ['perbaikan_materi', 'Instruksi pada layar 5 terlalu panjang untuk dibaca siswa; usulkan diperpendek di Studio.', 'sekolah'],
        ];
        foreach ($weekly as $wi => [$ck, $tk, $sub, $file, $hour, $dk, $opt]) {
            $c = $C[$ck];
            $dayIdx = $wi % 5; // tiap pola punya hari tetap dalam seminggu
            $count = 0;
            foreach ($days as $di => $d) {
                if ($di % 5 !== $dayIdx) {
                    continue;
                }
                $count++;
                $teacher = $T[$tk];
                // Lestari menggantikan Rina di 4A MAT selama periode delegasi
                if ($ck === '4A' && $sub === 'MAT' && $d->gte(now()->subDays(4)->startOfDay())) {
                    $teacher = $T['lestari'];
                }
                $file2 = $file;
                if ($file === 'mengenal-pecahan.pluto' && $count >= 4) {
                    $this->media['mengenal-pecahan-v1.1.pluto'] ??= MediaLibrary::import(database_path('seeders/media/mengenal-pecahan-v1.1.pluto'), 'mengenal-pecahan-v1.1.pluto', $s->id, $op, 'studio')['version'];
                    $file2 = 'mengenal-pecahan-v1.1.pluto';
                }
                [$h, $m] = explode(':', $hour);
                $start = $d->copy()->setTime((int) $h, (int) $m)->addMinutes(mt_rand(-5, 8));
                $plan = $this->plan($teacher, $c, $sub, $file2, $d->copy()->setTime((int) $h, (int) $m), 70);
                $o = $opt;
                if (mt_rand(1, 3) === 1) {
                    $o['notes'] = [$notesBank[mt_rand(0, count($notesBank) - 1)]];
                }
                if (! empty($o['hard']) && mt_rand(1, 2) === 1) {
                    $o['follow'] = [[mt_rand(0, 1) ? 'ulang_materi' : 'latihan_tambahan', 0, 'Ulang bagian yang sulit dengan contoh konkret di awal pertemuan berikutnya.', 7, $di < 15 ? 'selesai' : 'terbuka']];
                }
                $this->simulate($dev[$dk], $teacher, $c, $plan, $start, $o);
            }
        }

        // Sesi dibatalkan dengan alasan (bukan penghapusan diam-diam)
        $pc = $this->plan($T['bambang'], $C['3A'], 'BIN', 'kata-benda-kata-kerja-dan-kata-sifat.pluto', $days[20]->copy()->setTime(10, 0));
        $this->simulate($dev['lab'], $T['bambang'], $C['3A'], $pc, $days[20]->copy()->setTime(10, 3), ['cancel' => 'Kelas dipakai untuk simulasi evakuasi gempa dari BPBD.']);

        // KL-SY-08: rencana yang sama dimulai di dua IFP → perlu ditinjau guru
        $pd = $this->plan($T['dewi'], $C['6A'], 'IPAS', 'rangkaian-listrik-sederhana.pluto', $days[23]->copy()->setTime(9, 0));
        $this->simulate($dev['56'], $T['dewi'], $C['6A'], $pd, $days[23]->copy()->setTime(9, 2), ['skill' => 0.8]);
        $this->simulate($dev['lab'], $T['dewi'], $C['6A'], $pd, $days[23]->copy()->setTime(9, 6), ['skill' => 0.78]);

        // Jam perangkat salah (selisih 3 jam) → sesi ditandai
        $pj = $this->plan($T['yohanes'], $C['1A'], 'PJOK', 'gerak-dasar-lokomotor.pluto', $days[22]->copy()->setTime(8, 0));
        $this->simulate($dev['12'], $T['yohanes'], $C['1A'], $pj, $days[22]->copy()->setTime(8, 1), ['skill' => 0.88, 'clock_skew' => -10800]);

        // Ditolak: guru pengganti mengirim sesi kelas yang tidak didelegasikan (3A), dan media yang belum terdaftar
        Auth::setUser($T['lestari']);
        $this->simulate($dev['lab'], $T['lestari'], $C['3A'], null, $days[24]->copy()->setTime(11, 0), ['media' => 'perkalian-sebagai-penjumlahan-berulang.pluto', 'offering' => $this->offering($C['3A'], 'MAT')->id]);
        $this->simulate($dev['12'], $T['yohanes'], $C['1A'], null, $days[24]->copy()->setTime(9, 0), ['media_uid' => 'plm-0b1c2d3e-0000-4000-8000-flashdisk0001', 'media_version' => '1.0.0',
            'media_title' => 'Lagu Anak Nusantara (impor flashdisk)', 'offering' => $this->offering($C['1A'], 'SB')->id ?? null]);

        // Koreksi setelah sinkron + konflik (AT-05, AT-11, KL-HA-05)
        $last4A = ClassSession::where('classroom_id', $C['4A']->id)->where('teacher_id', $T['rina']->id)->where('status', 'tersinkron')->orderByDesc('started_at')->first();
        if ($last4A) {
            Auth::setUser($T['rina']);
            $ed = new SessionEditor($T['rina'], $last4A);
            $note = TeacherNote::create(['session_id' => $last4A->id, 'author_id' => $T['rina']->id, 'kind' => 'refleksi', 'visibility' => 'sekolah', 'updated_source' => 'ifp',
                'body' => 'Siswa mulai bisa membandingkan pecahan berpenyebut sama. Kelompok belakang perlu lebih banyak giliran.']);
            $ed->note($note, ['body' => 'Siswa mulai bisa membandingkan pecahan berpenyebut sama. Kelompok belakang (baris 4–5) perlu lebih banyak giliran di IFP; coba sistem kartu giliran.'], 'Melengkapi rencana perbaikan setelah diskusi dengan wali kelas');
            $res = $last4A->results()->where('needs_repeat', false)->whereNotNull('total')->first();
            if ($res) {
                $ed->result($res->id, ['attempts' => $res->attempts, 'completed' => true, 'correct' => max(0, $res->correct - 1), 'total' => $res->total, 'needs_repeat' => false],
                    'Satu jawaban tercatat benar padahal kelompok mengoreksi setelah waktu habis');
            }
            // Ubah kehadiran di dashboard, lalu IFP mengirim perubahan berbeda untuk siswa yang sama → konflik
            $r0 = $last4A->roster()->first();
            if ($r0) {
                $ed->attendance($r0->student_id, 'izin', 'Izin acara keluarga (konfirmasi wali murid)', 'Surat izin baru diterima wali kelas');
                $batch = ['schema_version' => '1.0', 'device_id' => $dev['4A']->id, 'idempotency_key' => (string) Str::uuid(), 'sent_at' => now()->toIso8601String(), 'sessions' => [[
                    'local_session_id' => $last4A->id, 'classroom_id' => $C['4A']->id, 'lesson_plan_id' => $last4A->lesson_plan_id, 'media_id' => $last4A->media_uid, 'media_version' => $last4A->media_version,
                    'status' => 'menunggu_sinkron', 'started_at' => $last4A->started_at->toIso8601String(), 'ended_at' => $last4A->ended_at?->toIso8601String(), 'paused_seconds' => $last4A->paused_seconds,
                    'events' => [['event_id' => (string) Str::uuid(), 'sequence_no' => $last4A->last_sequence_no + 1, 'type' => 'attendance_set', 'occurred_at' => $last4A->ended_at->copy()->addMinutes(20)->toIso8601String(),
                        'payload' => ['student_id' => $r0->student_id, 'status' => 'sakit', 'note' => 'Dijemput orang tua karena demam', 'base_revision' => 1, 'reason' => 'Koreksi setelah final dari IFP']]],
                ]]];
                (new SyncService($T['rina'], $dev['4A']))->handle($batch);
            }
        }

        // Rencana mendatang (pekan depan) dan dua rencana lampau tanpa data (memicu peringatan kelengkapan)
        $next = now()->next(Carbon::MONDAY);
        $this->plan($T['rina'], $C['4A'], 'MAT', 'mengenal-pecahan-v1.1.pluto', $next->copy()->setTime(7, 30), 70, 'Pecahan senilai (lanjutan)');
        $this->plan($T['rina'], $C['4A'], 'PP', 'makna-sila-sila-pancasila.pluto', $next->copy()->addDay()->setTime(9, 0));
        $this->plan($T['rina'], $C['4B'], 'MAT', 'mengenal-pecahan-v1.1.pluto', $next->copy()->addDay()->setTime(7, 30), 70, 'Pecahan senilai 4B');
        $this->plan($T['yohanes'], $C['1A'], 'MAT', 'penjumlahan-sampai-20.pluto', $next->copy()->setTime(9, 15));
        $this->plan($T['ahmad'], $C['5A'], 'MULOK', 'permainan-tradisional-nusantara.pluto', $next->copy()->addDays(2)->setTime(10, 0));
        $this->plan($T['dewi'], $C['6A'], 'IPAS', 'rangkaian-listrik-sederhana.pluto', $next->copy()->addDays(3)->setTime(9, 0), 80, 'Rangkaian listrik: seri dan paralel');
        $this->plan($T['nur'], $C['2A'], 'MULOK', 'colors-and-shapes.pluto', $next->copy()->addDays(1)->setTime(10, 0));
        $this->plan($T['bambang'], $C['3A'], 'IPAS', 'bagian-tubuh-tumbuhan.pluto', now()->subDays(2)->setTime(9, 45), 70, 'Bagian tubuh tumbuhan (praktik)');
        $this->plan($T['dewi'], $C['5A'], 'IPAS', 'keragaman-budaya-indonesia.pluto', now()->subDays(1)->setTime(8, 30), 70, 'Rumah adat Nusantara');

        // Status perangkat realistis: Lab IPAS tertinggal sinkron dan masih memiliki antrean (AT-17)
        $dev['lab']->forceFill(['last_sync_at' => now()->subDays(5)->setTime(12, 40), 'last_seen_at' => now()->subDays(5)->setTime(12, 41), 'pending_reported' => 3,
            'last_storage' => ['usage' => 412_000_000, 'quota' => 2_000_000_000]])->save();
        foreach (['4A', '12', '56'] as $k) {
            $dev[$k]->forceFill(['last_storage' => ['usage' => mt_rand(150, 600) * 1_000_000, 'quota' => 4_000_000_000], 'pending_reported' => 0])->save();
        }
        Student::where('id', $moved->id)->update(['status' => 'pindah']);
        Enrollment::where('student_id', $moved->id)->where('classroom_id', $C['5A']->id)->update(['effective_to' => now()->subDays(20)->toDateString(), 'status' => 'keluar']);
    }

    private function smallSchool(array $cfg): void
    {
        $s = School::create($cfg['school']);
        $D = '@'.$cfg['domain'];
        $op = $this->user($cfg['operator'][0], $cfg['operator'][1].$D, 'operator', $s->id);
        $this->user($cfg['head'][0], $cfg['head'][1].$D, 'kepala_sekolah', $s->id);
        $T = [];
        foreach ($cfg['teachers'] as $k => [$n, $e]) {
            $T[$k] = $this->user($n, $e.$D, 'guru', $s->id);
        }
        $y = AcademicYear::create(['school_id' => $s->id, 'name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-25',
            'curriculum_version_id' => CurriculumVersion::where('code', 'KM-2025')->value('id'), 'is_active' => true]);
        $this->rubric($s);
        foreach ($cfg['programs'] ?? [] as $code => $four) {
            SchoolProgram::create(['school_id' => $s->id, 'vocational_program_id' => VocationalProgram::where('code', $code)->value('id'), 'four_year' => $four]);
        }
        $C = [];
        foreach ($cfg['classes'] as $k => [$grade, $name, $wali, $n, $prog]) {
            $C[$k] = $this->classroom($s, $y, $s->jenjang, $grade, $k, $name, $T[$wali] ?? null, $prog);
            $this->students($s, $C[$k], $n, $cfg['prefix'].'-'.$k.'-');
        }
        foreach ($cfg['assign'] as [$ck, $tk, $sub]) {
            $this->assign($C[$ck], $T[$tk], $sub);
        }
        $dev = $this->device($s, $cfg['device'][0], $cfg['device'][1], $op);
        $this->importMedia($s, $cfg['media'], $op);
        $days = $this->schoolDays(15);
        foreach ($cfg['sessions'] as $i => [$ck, $tk, $sub, $file, $hour, $opt]) {
            foreach ($days as $di => $d) {
                if ($di % 5 !== $i % 5) {
                    continue;
                }
                [$h, $m] = explode(':', $hour);
                $plan = $this->plan($T[$tk], $C[$ck], $sub, $file, $d->copy()->setTime((int) $h, (int) $m), 80);
                $this->simulate($dev, $T[$tk], $C[$ck], $plan, $d->copy()->setTime((int) $h, (int) $m)->addMinutes(mt_rand(0, 6)), $opt + (mt_rand(1, 3) === 1 ? ['notes' => [['respons', 'Diskusi kelas berjalan baik; beberapa siswa masih ragu di bagian latihan.', 'sekolah']]] : []));
            }
        }
        $next = now()->next(Carbon::MONDAY);
        foreach ($cfg['sessions'] as $i => [$ck, $tk, $sub, $file, $hour]) {
            [$h, $m] = explode(':', $hour);
            $this->plan($T[$tk], $C[$ck], $sub, $file, $next->copy()->addDays($i % 5)->setTime((int) $h, (int) $m), 80);
        }
    }

    private function schoolSMP(): void
    {
        $this->smallSchool([
            'school' => ['code' => 'CAHAYA07', 'name' => 'SMP Negeri Cahaya Ilmu', 'npsn' => '90000011', 'jenjang' => 'SMP', 'address' => 'Jl. Pahlawan No. 8', 'city' => 'Kota Surabaya'],
            'domain' => 'smpcahaya.sch.id', 'prefix' => 'CI',
            'operator' => ['Fajar Nugroho, S.Kom.', 'fajar.nugroho'], 'head' => ['Dra. Sri Mulyani, M.Pd.', 'sri.mulyani'],
            'teachers' => ['wahyu' => ['Wahyu Setiawan, S.Pd.', 'wahyu.setiawan'], 'maria' => ['Maria Ulfa, S.Pd.', 'maria.ulfa']],
            'classes' => ['7A' => [7, 'Kelas 7A', 'maria', 30, null], '8A' => [8, 'Kelas 8A', 'wahyu', 31, null], '8B' => [8, 'Kelas 8B', null, 30, null]],
            'assign' => [['7A', 'maria', 'MAT'], ['8A', 'maria', 'MAT'], ['8A', 'wahyu', 'IPA'], ['8B', 'wahyu', 'IPA']],
            'device' => ['IFP Ruang Multimedia', 'Lantai 2, dipakai bergiliran'],
            'media' => ['sistem-pernapasan-manusia.pluto', 'persamaan-linear-satu-variabel.pluto'],
            'sessions' => [['8A', 'wahyu', 'IPA', 'sistem-pernapasan-manusia.pluto', '07:30', ['skill' => 0.76, 'hard' => 4]], ['8B', 'wahyu', 'IPA', 'sistem-pernapasan-manusia.pluto', '09:30', ['skill' => 0.7, 'hard' => 4]],
                ['7A', 'maria', 'MAT', 'persamaan-linear-satu-variabel.pluto', '10:30', ['skill' => 0.68, 'hard' => 4]], ['8A', 'maria', 'MAT', 'persamaan-linear-satu-variabel.pluto', '12:30', ['skill' => 0.82]]],
        ]);
    }

    private function schoolSMA(): void
    {
        $this->smallSchool([
            'school' => ['code' => 'BINTANG1', 'name' => 'SMA Negeri Bintang Timur', 'npsn' => '90000021', 'jenjang' => 'SMA', 'address' => 'Jl. Gatot Subroto No. 101', 'city' => 'Kota Medan'],
            'domain' => 'smabintang.sch.id', 'prefix' => 'BT',
            'operator' => ['Rizky Hasibuan, S.T.', 'rizky.hasibuan'], 'head' => ['Drs. Tigor Simanjuntak, M.Si.', 'tigor.simanjuntak'],
            'teachers' => ['benny' => ['Ir. Benny Siregar, M.Pd.', 'benny.siregar'], 'rahmi' => ['Rahmi Lubis, S.Pd.', 'rahmi.lubis']],
            'classes' => ['X-1' => [10, 'Kelas X-1', 'rahmi', 34, null], 'XI-F1' => [11, 'Kelas XI Fisika 1', 'benny', 32, null], 'XII-1' => [12, 'Kelas XII-1', null, 33, null]],
            'assign' => [['X-1', 'rahmi', 'BIN'], ['XI-F1', 'benny', 'FIS']],
            'device' => ['IFP Ruang X-1', 'Gedung utama'],
            'media' => ['hukum-newton-tentang-gerak.pluto', 'teks-eksposisi.pluto'],
            'sessions' => [['XI-F1', 'benny', 'FIS', 'hukum-newton-tentang-gerak.pluto', '08:00', ['skill' => 0.74, 'hard' => 6]], ['X-1', 'rahmi', 'BIN', 'teks-eksposisi.pluto', '10:00', ['skill' => 0.8]]],
        ]);
    }

    private function schoolSMK(): void
    {
        $this->smallSchool([
            'school' => ['code' => 'KARYA01', 'name' => 'SMK Negeri Karya Mandiri', 'npsn' => '90000031', 'jenjang' => 'SMK', 'address' => 'Jl. Industri Raya No. 5', 'city' => 'Kota Semarang'],
            'domain' => 'smkkarya.sch.id', 'prefix' => 'KM',
            'operator' => ['Yuliana Putri, S.Kom.', 'yuliana.putri'], 'head' => ['Ir. Bambang Hartono, M.T.', 'bambang.hartono'],
            'teachers' => ['agus' => ['Agus Prasetyo, S.T.', 'agus.prasetyo'], 'dian' => ['Dian Permatasari, S.Kom.', 'dian.permatasari'], 'endang' => ['Dra. Endang Kusumawati', 'endang.kusumawati']],
            'programs' => ['TJKT' => false, 'PPLG' => false, 'TKI' => true],
            'classes' => ['X-TJKT-1' => [10, 'X TJKT 1', 'agus', 32, 'TJKT'], 'XI-PPLG-1' => [11, 'XI PPLG 1', 'dian', 30, 'PPLG'], 'XIII-TKI-1' => [13, 'XIII TKI 1 (program 4 tahun)', 'endang', 24, 'TKI']],
            'assign' => [['X-TJKT-1', 'agus', 'DDTJKT'], ['XI-PPLG-1', 'dian', 'KKRPL'], ['XIII-TKI-1', 'endang', 'PKL']],
            'device' => ['IFP Bengkel TJKT', 'Bengkel jaringan'],
            'media' => ['k3-bengkel-jaringan.pluto', 'algoritma-dan-pseudocode.pluto', 'keselamatan-proses-industri-kimia.pluto'],
            'sessions' => [['X-TJKT-1', 'agus', 'DDTJKT', 'k3-bengkel-jaringan.pluto', '07:30', ['skill' => 0.84]], ['XI-PPLG-1', 'dian', 'KKRPL', 'algoritma-dan-pseudocode.pluto', '10:00', ['skill' => 0.66, 'hard' => 3]],
                ['XIII-TKI-1', 'endang', 'PKL', 'keselamatan-proses-industri-kimia.pluto', '13:00', ['skill' => 0.79]]],
        ]);
    }
}
