<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ClassResult;
use App\Models\ClassSession;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\FollowUp;
use App\Models\LessonPlan;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Laporan dashboard (KL-DB-03 s.d. KL-DB-09, AT-09, AT-17).
 * Definisi indikator eksplisit: sesi direncanakan ≠ sesi terlaksana tersinkron; persentase jawaban memakai jumlah respons terukur sebagai penyebut.
 * Hanya data tersinkron yang dihitung; sesi lokal yang belum terkirim tidak diklaim masuk laporan.
 */
class Reports
{
    public array $f;
    private User $u;
    private ?int $schoolId;

    public function __construct(User $u, array $filters)
    {
        $this->u = $u;
        $this->schoolId = $u->isAdmin() ? (isset($filters['school_id']) ? (int) $filters['school_id'] : null) : $u->school_id;
        $from = ! empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : now()->subDays(30)->startOfDay();
        $to = ! empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : now()->endOfDay();
        $this->f = array_filter([
            'from' => $from, 'to' => $to, 'classroom_id' => $filters['classroom_id'] ?? null, 'teacher_id' => $filters['teacher_id'] ?? null,
            'subject_id' => $filters['subject_id'] ?? null, 'level' => $filters['level'] ?? null, 'grade' => $filters['grade'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Sesi tersinkron yang masuk hitungan: tidak dibatalkan dan tidak ditandai duplikat. */
    public function sessions()
    {
        $q = ClassSession::query()->whereBetween('started_at', [$this->f['from'], $this->f['to']])
            ->where('status', '!=', 'dibatalkan')->where(fn ($w) => $w->whereNull('duplicate_review')->orWhere('duplicate_review', '!=', 'duplikat'));
        if ($this->schoolId) {
            $q->where('school_id', $this->schoolId);
        }
        Access::scopeSessions($q, $this->u);
        $this->applyFilters($q, 'class_sessions');
        return $q;
    }

    private function applyFilters($q, string $table)
    {
        if (isset($this->f['classroom_id'])) {
            $q->where($table.'.classroom_id', $this->f['classroom_id']);
        }
        if (isset($this->f['teacher_id'])) {
            $q->where($table.'.teacher_id', $this->f['teacher_id']);
        }
        if (isset($this->f['subject_id'])) {
            $q->whereIn($table.'.subject_offering_id', \App\Models\SubjectOffering::where('subject_id', $this->f['subject_id'])->pluck('id'));
        }
        if (isset($this->f['level']) || isset($this->f['grade'])) {
            $cq = Classroom::query();
            if (isset($this->f['level'])) {
                $cq->where('education_level_id', Catalog::levelId($this->f['level']));
            }
            if (isset($this->f['grade'])) {
                $cq->where('grade', (int) $this->f['grade']);
            }
            $q->whereIn($table.'.classroom_id', $cq->pluck('id'));
        }
        return $q;
    }

    private function plans()
    {
        $q = LessonPlan::query()->whereBetween('scheduled_at', [$this->f['from'], $this->f['to']])->where('status', '!=', 'batal');
        if ($this->schoolId) {
            $q->where('school_id', $this->schoolId);
        }
        if ($this->u->isTeacher()) {
            $ids = Access::classroomIds($this->u);
            $q->where(fn ($w) => $w->where('teacher_id', $this->u->id)->orWhereIn('classroom_id', $ids));
        }
        return $this->applyFilters($q, 'lesson_plans');
    }

    /** Status kelengkapan data (KL-DB-08, AT-09, AT-17). */
    public function completeness(): array
    {
        $devices = Device::query()->where('status', 'aktif');
        if ($this->schoolId) {
            $devices->where('school_id', $this->schoolId);
        }
        $devices = $devices->orderBy('name')->get();
        $staleH = config('kelas.device_stale_hours');
        $rows = [];
        $stale = 0;
        foreach ($devices as $d) {
            $isStale = ! $d->last_sync_at || $d->last_sync_at->lt(now()->subHours($staleH)) || $d->last_sync_at->lt($this->f['to']->copy()->min(now())->subHours($staleH));
            $pending = (int) $d->pending_reported;
            if ($isStale || $pending > 0) {
                $stale++;
            }
            $rows[] = ['id' => $d->id, 'name' => $d->name, 'location' => $d->location, 'last_sync_at' => $d->last_sync_at?->toIso8601String(), 'stale' => $isStale, 'pending_reported' => $pending];
        }
        $plannedNoData = $this->plans()->where('scheduled_at', '<', now())->whereDoesntHave('sessions')->count();
        $synced = (clone $this->sessions())->count();
        $last = (clone $this->sessions())->max('synced_at');
        $lastAny = Device::query()->when($this->schoolId, fn ($q) => $q->where('school_id', $this->schoolId))->max('last_sync_at');
        $warnings = [];
        if ($stale) {
            $warnings[] = $stale.' dari '.count($rows).' IFP belum menyinkronkan data dalam '.$staleH.' jam terakhir atau masih memiliki antrean. Angka di bawah mungkin belum lengkap.';
        }
        if ($plannedNoData) {
            $warnings[] = $plannedNoData.' rencana sesi yang jadwalnya sudah lewat belum memiliki data sesi tersinkron (mungkin belum dilaksanakan atau masih tersimpan di IFP).';
        }
        return [
            'period' => ['from' => $this->f['from']->toDateString(), 'to' => $this->f['to']->toDateString()],
            'synced_sessions' => $synced,
            'last_session_sync_at' => $last ? Carbon::parse($last)->toIso8601String() : null,
            'last_device_sync_at' => $lastAny ? Carbon::parse($lastAny)->toIso8601String() : null,
            'devices' => $rows, 'devices_stale' => $stale, 'planned_without_data' => $plannedNoData,
            'complete' => ! $warnings, 'warnings' => $warnings,
            'source' => 'Data sesi tersinkron di server Pluto Kelas. Sesi yang masih tersimpan lokal di IFP tidak termasuk.',
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /** Rekap penggunaan per kelas & mapel (KL-DB-03). */
    public function usage(): array
    {
        $sessions = $this->sessions()->get(['id', 'classroom_id', 'subject_offering_id', 'media_uid', 'started_at', 'ended_at', 'paused_seconds', 'snapshot', 'status']);
        $plans = $this->plans()->with('offering.subject')->get(['id', 'classroom_id', 'subject_offering_id', 'status']);
        $groups = [];
        $key = fn ($cid, $subject) => $cid.'|'.$subject;
        foreach ($plans as $p) {
            $k = $key($p->classroom_id, $p->offering?->subject?->name ?? '—');
            $groups[$k] ??= ['classroom_id' => $p->classroom_id, 'subject' => $p->offering?->subject?->name ?? '—', 'planned' => 0, 'done' => 0, 'minutes' => 0, 'media' => []];
            $groups[$k]['planned']++;
        }
        foreach ($sessions as $s) {
            $k = $key($s->classroom_id, $s->snapshot['subject'] ?? '—');
            $groups[$k] ??= ['classroom_id' => $s->classroom_id, 'subject' => $s->snapshot['subject'] ?? '—', 'planned' => 0, 'done' => 0, 'minutes' => 0, 'media' => []];
            $groups[$k]['done']++;
            $groups[$k]['minutes'] += (int) $s->durationMinutes();
            if ($s->media_uid) {
                $groups[$k]['media'][$s->media_uid] = $s->snapshot['media_title'] ?? $s->media_uid;
            }
        }
        $names = Classroom::whereIn('id', array_column($groups, 'classroom_id'))->pluck('name', 'id');
        $rows = array_map(fn ($g) => [
            'classroom_id' => $g['classroom_id'], 'classroom' => $names[$g['classroom_id']] ?? '—', 'subject' => $g['subject'],
            'planned' => $g['planned'], 'done' => $g['done'], 'minutes' => $g['minutes'], 'media_count' => count($g['media']), 'media' => array_values($g['media']),
        ], array_values($groups));
        usort($rows, fn ($a, $b) => [$a['classroom'], $a['subject']] <=> [$b['classroom'], $b['subject']]);
        $mediaUse = [];
        foreach ($sessions as $s) {
            if ($s->media_uid) {
                $k = $s->media_uid;
                $mediaUse[$k] ??= ['media_id' => $k, 'title' => $s->snapshot['media_title'] ?? $k, 'sessions' => 0, 'classrooms' => []];
                $mediaUse[$k]['sessions']++;
                $mediaUse[$k]['classrooms'][$s->classroom_id] = true;
            }
        }
        $mediaUse = array_map(fn ($m) => ['media_id' => $m['media_id'], 'title' => $m['title'], 'sessions' => $m['sessions'], 'classrooms' => count($m['classrooms'])], array_values($mediaUse));
        usort($mediaUse, fn ($a, $b) => strcmp($a['title'], $b['title']));
        return [
            'definitions' => [
                'planned' => 'Rencana sesi berjadwal dalam periode (tidak termasuk yang dibatalkan).',
                'done' => 'Sesi terlaksana yang sudah tersinkron ke server (tidak termasuk sesi dibatalkan atau ditandai duplikat).',
                'minutes' => 'Total durasi bersih sesi (waktu jeda dikurangi).',
            ],
            'totals' => ['planned' => $plans->count(), 'done' => $sessions->count(), 'minutes' => array_sum(array_column($rows, 'minutes')), 'media' => count($mediaUse)],
            'rows' => $rows, 'media' => $mediaUse,
        ];
    }

    /** Aktivitas/tujuan yang sering perlu diulang (KL-DB-04). Bukan diagnosis individual. */
    public function difficulties(): array
    {
        $ids = $this->sessions()->pluck('id');
        $sessions = ClassSession::whereIn('id', $ids)->get(['id', 'snapshot', 'classroom_id', 'media_uid'])->keyBy('id');
        $results = ClassResult::whereIn('session_id', $ids)->get();
        $byObj = [];
        $byAct = [];
        foreach ($results as $r) {
            $s = $sessions[$r->session_id];
            $low = $r->total >= 5 && $r->correct / max(1, $r->total) < 0.6;
            $flag = $r->needs_repeat || $low;
            $ak = ($s->media_uid ?? '').'|'.$r->activity_key;
            $byAct[$ak] ??= ['title' => $r->activity_title, 'page_title' => $r->page_title, 'media_title' => $s->snapshot['media_title'] ?? null, 'sessions' => [], 'flagged' => [], 'correct' => 0, 'total' => 0];
            $byAct[$ak]['sessions'][$r->session_id] = true;
            if ($flag) {
                $byAct[$ak]['flagged'][$r->session_id] = true;
            }
            if ($r->total) {
                $byAct[$ak]['correct'] += $r->correct;
                $byAct[$ak]['total'] += $r->total;
            }
            foreach (($r->objective_refs ?: []) as $ref) {
                $obj = collect($s->snapshot['objectives'] ?? [])->first(fn ($o) => (string) $o['ref'] === (string) $ref);
                $ok = ($s->media_uid ?? '').'|'.$ref;
                $byObj[$ok] ??= ['code' => $obj['code'] ?? null, 'text' => $obj['text'] ?? ('Tujuan '.$ref), 'media_title' => $s->snapshot['media_title'] ?? null, 'sessions' => [], 'flagged' => []];
                $byObj[$ok]['sessions'][$r->session_id] = true;
                if ($flag) {
                    $byObj[$ok]['flagged'][$r->session_id] = true;
                }
            }
        }
        $fu = FollowUp::whereIn('session_id', $ids)->whereIn('action', ['ulang_materi', 'latihan_tambahan'])->get();
        foreach ($fu as $f) {
            $s = $sessions[$f->session_id];
            if ($f->objective_ref) {
                $ok = ($s->media_uid ?? '').'|'.$f->objective_ref;
                if (isset($byObj[$ok])) {
                    $byObj[$ok]['flagged'][$f->session_id] = true;
                }
            }
        }
        $fmt = fn ($x) => array_merge(array_diff_key($x, ['sessions' => 1, 'flagged' => 1]), ['sessions_measured' => count($x['sessions']), 'sessions_repeat' => count($x['flagged'])]);
        $objs = array_values(array_filter(array_map($fmt, $byObj), fn ($x) => $x['sessions_repeat'] > 0));
        usort($objs, fn ($a, $b) => $b['sessions_repeat'] <=> $a['sessions_repeat'] ?: strcmp((string) $a['code'], (string) $b['code']));
        $acts = array_values(array_filter(array_map(function ($x) use ($fmt) {
            $y = $fmt($x);
            $y['accuracy'] = $x['total'] ? round($x['correct'] / $x['total'] * 100) : null;
            return $y;
        }, $byAct), fn ($x) => $x['sessions_repeat'] > 0));
        usort($acts, fn ($a, $b) => $b['sessions_repeat'] <=> $a['sessions_repeat']);
        return [
            'definitions' => [
                'sessions_repeat' => 'Jumlah sesi tempat guru menandai "perlu diulang", membuat tindak lanjut ulang/latihan, atau ketepatan jawaban kelas < 60% dengan minimal 5 respons terukur.',
                'sessions_measured' => 'Jumlah sesi tersinkron yang memuat aktivitas/tujuan tersebut.',
                'accuracy' => 'Respons tepat dibagi jumlah respons terukur (tingkat kelas, bukan nilai siswa).',
            ],
            'objectives' => array_slice($objs, 0, 50), 'activities' => array_slice($acts, 0, 50),
            'note' => 'Hasil tingkat kelas dari IFP bersama. Tidak menggambarkan nilai siswa per orang dan bukan diagnosis belajar otomatis.',
        ];
    }

    /** Ringkasan kehadiran per kelas (KL-DB-05). Hanya agregat; identitas di detail sesi untuk yang berhak. */
    public function attendance(): array
    {
        $ids = $this->sessions()->pluck('id');
        $sessions = ClassSession::whereIn('id', $ids)->get(['id', 'classroom_id']);
        $map = $sessions->pluck('classroom_id', 'id');
        $rows = [];
        foreach (Attendance::whereIn('session_id', $ids)->selectRaw('session_id, status, count(*) n')->groupBy('session_id', 'status')->get() as $a) {
            $cid = $map[$a->session_id];
            $rows[$cid] ??= ['classroom_id' => $cid, 'sessions' => [], 'hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'belum' => 0];
            $rows[$cid][$a->status] += $a->n;
            $rows[$cid]['sessions'][$a->session_id] = true;
        }
        $rosterCounts = \App\Models\SessionRoster::whereIn('session_id', $ids)->selectRaw('session_id, count(*) n')->groupBy('session_id')->pluck('n', 'session_id');
        foreach ($rosterCounts as $sid => $n) {
            $cid = $map[$sid];
            $rows[$cid] ??= ['classroom_id' => $cid, 'sessions' => [], 'hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'belum' => 0];
            $rows[$cid]['sessions'][$sid] = true;
            $filled = Attendance::where('session_id', $sid)->count();
            $rows[$cid]['belum'] += max(0, $n - $filled);
        }
        $names = Classroom::whereIn('id', array_keys($rows))->pluck('name', 'id');
        $out = [];
        foreach ($rows as $r) {
            $recorded = $r['hadir'] + $r['izin'] + $r['sakit'] + $r['alpa'];
            $out[] = ['classroom_id' => $r['classroom_id'], 'classroom' => $names[$r['classroom_id']] ?? '—', 'sessions' => count($r['sessions']),
                'hadir' => $r['hadir'], 'izin' => $r['izin'], 'sakit' => $r['sakit'], 'alpa' => $r['alpa'], 'belum' => $r['belum'], 'recorded' => $recorded,
                'hadir_pct' => $recorded ? round($r['hadir'] / $recorded * 100, 1) : null];
        }
        usort($out, fn ($a, $b) => strcmp($a['classroom'], $b['classroom']));
        $withoutRoster = $sessions->count() - count($rosterCounts);
        return [
            'definitions' => ['hadir_pct' => 'Hadir dibagi jumlah kehadiran yang sudah diisi (hadir+izin+sakit+alpa). "Belum diisi" tidak masuk penyebut.',
                'sessions' => 'Sesi tersinkron yang memiliki snapshot roster.'],
            'rows' => $out, 'sessions_without_roster' => $withoutRoster,
        ];
    }

    /** Daftar tindak lanjut (KL-DB-06). */
    public function followUps(): array
    {
        $ids = $this->sessions()->pluck('id');
        $q = FollowUp::whereIn('session_id', $ids)->orderByRaw("case status when 'terbuka' then 0 when 'selesai' then 1 else 2 end")->orderBy('due_on');
        $list = $q->limit(300)->get();
        return [
            'counts' => ['terbuka' => $list->where('status', 'terbuka')->count(), 'selesai' => $list->where('status', 'selesai')->count(), 'batal' => $list->where('status', 'batal')->count(),
                'with_next_plan' => $list->whereNotNull('next_lesson_plan_id')->count()],
            'rows' => $list->map(fn ($f) => Present::followUp($f))->values(),
        ];
    }

    /** Agregat sekolah tanpa peringkat guru/siswa (KL-DB-09). */
    public function school(): array
    {
        $sessions = $this->sessions()->get(['id', 'classroom_id', 'snapshot', 'started_at', 'ended_at', 'paused_seconds', 'media_uid']);
        $byLevel = [];
        $bySubject = [];
        $byWeek = [];
        foreach ($sessions as $s) {
            $lv = ($s->snapshot['level'] ?? '?').' '.($s->snapshot['grade'] ?? '');
            $byLevel[$lv] = ($byLevel[$lv] ?? 0) + 1;
            $sub = $s->snapshot['subject'] ?? '—';
            $bySubject[$sub] = ($bySubject[$sub] ?? 0) + 1;
            $w = $s->started_at->copy()->startOfWeek()->toDateString();
            $byWeek[$w] = ($byWeek[$w] ?? 0) + 1;
        }
        ksort($byLevel, SORT_NATURAL);
        ksort($bySubject);
        ksort($byWeek);
        $resultIds = $sessions->pluck('id');
        $measured = ClassResult::whereIn('session_id', $resultIds)->whereNotNull('total')->where('total', '>', 0);
        $correct = (clone $measured)->sum('correct');
        $total = (clone $measured)->sum('total');
        return [
            'sessions' => $sessions->count(), 'classrooms' => $sessions->pluck('classroom_id')->unique()->count(), 'media' => $sessions->pluck('media_uid')->filter()->unique()->count(),
            'minutes' => $sessions->sum(fn ($s) => (int) $s->durationMinutes()),
            'by_level' => $byLevel, 'by_subject' => $bySubject, 'by_week' => $byWeek,
            'class_accuracy' => ['correct' => (int) $correct, 'measured' => (int) $total, 'pct' => $total ? round($correct / $total * 100, 1) : null],
            'note' => 'Ringkasan pemakaian tanpa peringkat guru atau siswa. Ketepatan jawaban adalah agregat tingkat kelas dari respons terukur.',
        ];
    }
}
