<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\LessonPlan;
use App\Services\Access;
use App\Services\Catalog;
use App\Services\MediaLibrary;
use App\Services\PlanService;
use App\Services\Present;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public static function query($u, Request $r)
    {
        $q = LessonPlan::with('classroom.level', 'teacher', 'offering.subject', 'mediaVersion.media.latest', 'objectives');
        Access::scopeSchool($q, $u);
        if ($u->isTeacher()) {
            $ids = Access::classroomIds($u);
            $q->where(fn ($w) => $w->where('teacher_id', $u->id)->orWhereIn('classroom_id', $ids));
        }
        foreach (['classroom_id', 'teacher_id', 'status'] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $r->input($f));
            }
        }
        if ($r->filled('from')) {
            $q->where('scheduled_at', '>=', $r->date('from')->startOfDay());
        }
        if ($r->filled('to')) {
            $q->where('scheduled_at', '<=', $r->date('to')->endOfDay());
        }
        return $q;
    }

    public function index(Request $r)
    {
        return self::query($this->user(), $r)->orderBy('scheduled_at', $r->input('order') === 'desc' ? 'desc' : 'asc')->limit(300)->get()->map(fn ($p) => Present::plan($p));
    }

    private function find(string $id): LessonPlan
    {
        $p = LessonPlan::findOrFail($id);
        $u = $this->user();
        $ok = $u->isAdmin() || ($p->school_id === $u->school_id && (! $u->isTeacher() || $p->teacher_id === $u->id || Access::isAssigned($u, $p->classroom_id)));
        $this->ensure($ok, 'membuka rencana ini');
        return $p;
    }

    public function show(string $id)
    {
        $p = $this->find($id);
        $out = Present::plan($p);
        $out['readiness'] = $this->readiness($p);
        $out['sessions'] = $p->sessions()->with('teacher', 'device')->orderBy('started_at')->get()->map(fn ($s) => Present::sessionRow($s));
        $out['can_edit'] = $p->status !== 'dipakai' && ($this->user()->isOperator() || $p->teacher_id === $this->user()->id);
        $out['pages'] = $p->mediaVersion?->pages_index ?? [];
        return $out;
    }

    /** KL-PL-02: kesiapan offline dari sisi server (media terdaftar, roster, IFP sekolah). Pemeriksaan di perangkat dilakukan oleh IFP. */
    private function readiness(LessonPlan $p): array
    {
        $checks = [];
        $mv = $p->mediaVersion;
        $checks[] = ['key' => 'media', 'ok' => (bool) $mv && MediaLibrary::schoolHasRight($p->school_id, $mv->media_id),
            'label' => $mv ? 'Pluto Media "'.$mv->title.'" v'.$mv->version.' ada di Pustaka Media sekolah' : 'Belum memilih Pluto Media (sesi tetap bisa tanpa media)'];
        if ($mv && ($latest = $mv->media->latest) && $latest->id !== $mv->id) {
            $checks[] = ['key' => 'media_version', 'ok' => false, 'warn' => true, 'label' => 'Tersedia versi baru v'.$latest->version.'. Rencana ini tetap memakai v'.$mv->version.' kecuali Anda memilih versi baru.'];
        }
        $c = $p->classroom;
        $n = Enrollment::where('classroom_id', $c->id)->where('status', 'aktif')->whereNull('effective_to')->count();
        $checks[] = ['key' => 'roster', 'ok' => ! $c->roster_enabled || $n > 0, 'label' => $c->roster_enabled ? ($n.' siswa dalam roster kelas') : 'Kehadiran per siswa tidak diaktifkan (sesi tingkat kelas)'];
        $fit = $mv ? Catalog::mediaFit($c, $mv) : 'cocok';
        $checks[] = ['key' => 'coverage', 'ok' => $fit === 'cocok' || $p->cross_grade_confirmed, 'warn' => $fit === 'lintas_kelas', 'label' => match ($fit) {
            'cocok' => 'Cakupan media sesuai jenjang dan kelas', 'lintas_kelas' => 'Materi lintas kelas (dipilih eksplisit oleh guru)', default => 'Cakupan media tidak sesuai jenjang'}];
        $dev = Device::where('school_id', $p->school_id)->where('status', 'aktif')->count();
        $checks[] = ['key' => 'device', 'ok' => $dev > 0, 'label' => $dev ? $dev.' IFP aktif terdaftar di sekolah' : 'Belum ada IFP yang dipasangkan'];
        $checks[] = ['key' => 'assignment', 'ok' => Access::isAssigned($p->teacher, $c->id, $p->scheduled_at), 'label' => 'Penugasan guru berlaku pada tanggal sesi'];
        return $checks;
    }

    public function store(Request $r)
    {
        return Present::plan(PlanService::save($this->user(), $r->all()));
    }

    public function update(Request $r, string $id)
    {
        $p = $this->find($id);
        $this->ensure($this->user()->isOperator() || $p->teacher_id === $this->user()->id, 'mengubah rencana guru lain');
        return Present::plan(PlanService::save($this->user(), $r->all() + ['classroom_id' => $p->classroom_id], $p));
    }

    public function duplicate(Request $r, string $id)
    {
        $p = $this->find($id);
        $d = $r->validate(['classroom_ids' => 'required|array|min:1', 'classroom_ids.*' => 'string', 'scheduled_at' => 'nullable|date']);
        $out = [];
        foreach ($d['classroom_ids'] as $cid) {
            $out[] = Present::plan(PlanService::duplicate($this->user(), $p, $cid, $d['scheduled_at'] ?? null));
        }
        return $out;
    }

    public function cancel(Request $r, string $id)
    {
        $p = $this->find($id);
        $this->ensure($this->user()->isOperator() || $p->teacher_id === $this->user()->id, 'membatalkan rencana guru lain');
        abort_if($p->status === 'dipakai', 422, 'Rencana sudah dipakai dalam sesi. Batalkan sesinya dari halaman detail sesi.');
        $reason = trim((string) $r->input('reason'));
        abort_if(mb_strlen($reason) < 5, 422, 'Alasan pembatalan wajib diisi.');
        $p->update(['status' => 'batal']);
        AuditEvent::log('rencana_dibatalkan', $p, ['reason' => $reason]);
        return ['ok' => true];
    }
}
