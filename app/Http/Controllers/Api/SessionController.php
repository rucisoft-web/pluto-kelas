<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\ClassSession;
use App\Models\FollowUp;
use App\Models\SyncConflict;
use App\Models\TeacherNote;
use App\Services\Access;
use App\Services\PlanService;
use App\Services\Present;
use App\Services\SessionEditor;
use Illuminate\Http\Request;

/** Daftar & detail sesi, koreksi, tindak lanjut, konflik (KL-DB-01, KL-DB-02, KL-DB-06). */
class SessionController extends Controller
{
    public static function filtered($u, Request $r)
    {
        $q = ClassSession::with('teacher', 'device')->withCount(['conflicts as open_conflicts' => fn ($w) => $w->where('status', 'terbuka')]);
        Access::scopeSessions($q, $u);
        if ($u->isAdmin() && $r->filled('school_id')) {
            $q->where('school_id', $r->school_id);
        }
        if ($r->filled('from')) {
            $q->where('started_at', '>=', $r->date('from')->startOfDay());
        }
        if ($r->filled('to')) {
            $q->where('started_at', '<=', $r->date('to')->endOfDay());
        }
        foreach (['classroom_id', 'teacher_id', 'device_id', 'status', 'sync_state'] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $r->input($f));
            }
        }
        if ($r->filled('subject_id')) {
            $q->whereIn('subject_offering_id', \App\Models\SubjectOffering::where('subject_id', $r->subject_id)->pluck('id'));
        }
        if ($r->input('flag') === 'konflik') {
            $q->whereHas('conflicts', fn ($w) => $w->where('status', 'terbuka'));
        }
        if ($r->input('flag') === 'duplikat') {
            $q->where('duplicate_review', 'perlu_tinjau');
        }
        if ($r->input('flag') === 'jam') {
            $q->where('clock_warning', true);
        }
        return $q;
    }

    public function index(Request $r)
    {
        $u = $this->user();
        $q = self::filtered($u, $r);
        $per = min(100, max(10, (int) $r->input('per_page', 25)));
        $page = $q->orderByDesc('started_at')->paginate($per);
        return ['data' => collect($page->items())->map(fn ($s) => Present::sessionRow($s)), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $per]];
    }

    /** Data kalender bulanan: sesi tersinkron + rencana. */
    public function calendar(Request $r)
    {
        $u = $this->user();
        $month = $r->filled('month') ? \Illuminate\Support\Carbon::parse($r->month.'-01') : now()->startOfMonth();
        $r->merge(['from' => $month->copy()->startOfMonth()->toDateString(), 'to' => $month->copy()->endOfMonth()->toDateString()]);
        $sessions = self::filtered($u, $r)->orderBy('started_at')->get()->map(fn ($s) => Present::sessionRow($s));
        $plans = PlanController::query($u, $r)->whereIn('status', ['siap', 'draf'])->orderBy('scheduled_at')->get()->map(fn ($p) => Present::plan($p));
        return ['month' => $month->format('Y-m'), 'sessions' => $sessions, 'plans' => $plans];
    }

    private function find(string $id): ClassSession
    {
        $s = ClassSession::findOrFail($id);
        if (! Access::canViewSession($this->user(), $s)) {
            Access::deny('melihat sesi ini', ['session' => $id]);
        }
        if ($this->user()->isAdmin()) {
            AuditEvent::log('admin_membuka_sesi', $s, [], null, $s->school_id); // akses dukungan diaudit
        }
        return $s;
    }

    private function editable(string $id): ClassSession
    {
        $s = $this->find($id);
        if (! Access::canEditSession($this->user(), $s)) {
            Access::deny('mengubah hasil sesi ini (hanya guru pelaksana/pengampu)', ['session' => $id]);
        }
        return $s;
    }

    public function show(string $id)
    {
        return Present::sessionDetail($this->find($id), $this->user());
    }

    public function attendance(Request $r, string $id)
    {
        $s = $this->editable($id);
        abort_if(! $s->classroom?->roster_enabled, 422, 'Kehadiran per siswa tidak diaktifkan untuk kelas ini.');
        (new SessionEditor($this->user(), $s))->attendance((string) $r->input('student_id'), (string) $r->input('status'), $r->input('note'), $r->input('reason'));
        return $this->show($id);
    }

    public function result(Request $r, string $id, int $resultId)
    {
        $s = $this->editable($id);
        (new SessionEditor($this->user(), $s))->result($resultId, $r->all(), $r->input('reason'));
        return $this->show($id);
    }

    public function addNote(Request $r, string $id)
    {
        $s = $this->editable($id);
        (new SessionEditor($this->user(), $s))->newNote($r->all());
        return $this->show($id);
    }

    public function note(Request $r, string $id, string $noteId)
    {
        $s = $this->find($id);
        $n = TeacherNote::where('session_id', $s->id)->findOrFail($noteId);
        (new SessionEditor($this->user(), $s))->note($n, $r->all(), $r->input('reason'));
        return $this->show($id);
    }

    public function observation(Request $r, string $id)
    {
        $s = $this->editable($id);
        $level = $r->filled('rubric_level_id') ? \App\Models\RubricLevel::where('school_id', $s->school_id)->findOrFail($r->rubric_level_id)->id : null;
        (new SessionEditor($this->user(), $s))->observation((string) $r->input('objective_ref'), $level, $r->input('note'), $r->input('reason'));
        return $this->show($id);
    }

    public function cancel(Request $r, string $id)
    {
        $s = $this->editable($id);
        abort_if($s->status === 'dibatalkan', 422, 'Sesi sudah dibatalkan.');
        (new SessionEditor($this->user(), $s))->cancel($r->input('reason'));
        return $this->show($id);
    }

    public function reviewDuplicate(Request $r, string $id)
    {
        $s = $this->editable($id);
        (new SessionEditor($this->user(), $s))->reviewDuplicate((string) $r->input('decision'), $r->input('reason'));
        return $this->show($id);
    }

    public function resolveConflict(Request $r, string $id)
    {
        $s = $this->editable($id);
        $c = SyncConflict::where('session_id', $s->id)->findOrFail((int) $r->input('conflict_id'));
        (new SessionEditor($this->user(), $s))->resolve($c, (string) $r->input('choice'), $r->input('value'), $r->input('reason'));
        return $this->show($id);
    }

    // ── Tindak lanjut ───────────────────────────────────────────────
    public function followUps(Request $r)
    {
        $u = $this->user();
        $q = FollowUp::with('session', 'classroom', 'author', 'nextPlan');
        Access::scopeSchool($q, $u);
        if ($u->isTeacher()) {
            $q->where(fn ($w) => $w->where('author_id', $u->id)->orWhereIn('classroom_id', Access::classroomIds($u)));
        }
        if ($r->filled('status')) {
            $q->where('status', $r->status);
        }
        if ($r->filled('classroom_id')) {
            $q->where('classroom_id', $r->classroom_id);
        }
        return $q->orderByRaw("case status when 'terbuka' then 0 when 'selesai' then 1 else 2 end")->orderBy('due_on')->limit(300)->get()->map(fn ($f) => Present::followUp($f));
    }

    public function saveFollowUp(Request $r, string $id, ?string $fid = null)
    {
        $s = $this->editable($id);
        $d = $r->validate(['action' => 'required|in:ulang_materi,latihan_tambahan,diskusi,sesi_baru', 'objective_ref' => 'nullable|string|max:30', 'description' => 'nullable|string|max:1000',
            'due_on' => 'nullable|date', 'status' => 'nullable|in:terbuka,selesai,batal']);
        $obj = $d['objective_ref'] ?? null ? collect($s->snapshot['objectives'] ?? [])->firstWhere('ref', $d['objective_ref']) : null;
        $data = $d + ['objective_text' => $obj['text'] ?? null, 'status' => $d['status'] ?? 'terbuka'];
        if ($fid) {
            $f = FollowUp::where('session_id', $s->id)->findOrFail($fid);
            $old = $f->only(array_keys($data));
            $f->update($data + ['revision' => $f->revision + 1, 'completed_at' => ($data['status'] === 'selesai' ? ($f->completed_at ?? now()) : null)]);
            \App\Models\Revision::create(['school_id' => $s->school_id, 'session_id' => $s->id, 'entity' => 'follow_up', 'entity_id' => $f->id, 'revision' => $f->revision,
                'old_values' => $old, 'new_values' => $data, 'actor_id' => $this->user()->id, 'source' => 'web', 'reason' => $r->input('reason'), 'created_at' => now()]);
        } else {
            $f = FollowUp::create(['school_id' => $s->school_id, 'session_id' => $s->id, 'classroom_id' => $s->classroom_id, 'author_id' => $this->user()->id] + $data);
        }
        AuditEvent::log('tindak_lanjut_disimpan', $s, ['follow_up' => $f->id, 'status' => $data['status']]);
        return Present::followUp($f->fresh());
    }

    /** Buat rencana sesi lanjutan dari sesi ini (tindak lanjut "Rencana sesi baru"). */
    public function nextPlan(Request $r, string $id)
    {
        $s = $this->editable($id);
        $d = $r->validate(['scheduled_at' => 'required|date', 'title' => 'nullable|string|max:250', 'objective_refs' => 'nullable|array', 'follow_up_id' => 'nullable|string', 'media_version_id' => 'nullable|integer']);
        $objs = collect($s->snapshot['objectives'] ?? []);
        if (! empty($d['objective_refs'])) {
            $objs = $objs->filter(fn ($o) => in_array((string) $o['ref'], array_map('strval', $d['objective_refs']), true));
        }
        $plan = PlanService::save($this->user(), [
            'classroom_id' => $s->classroom_id, 'subject_offering_id' => $s->subject_offering_id, 'media_version_id' => $d['media_version_id'] ?? $s->media_version_id,
            'title' => $d['title'] ?? ('Lanjutan: '.($s->snapshot['plan_title'] ?? $s->snapshot['media_title'] ?? 'sesi')), 'scheduled_at' => $d['scheduled_at'],
            'duration_minutes' => $s->plan?->duration_minutes ?? 70, 'objectives' => $objs->map(fn ($o) => $o + ['source' => 'media'])->values()->all(),
            'target' => 'Tindak lanjut sesi '.$s->started_at?->format('d/m/Y'), 'follow_up_of_session_id' => $s->id, 'follow_up_id' => $d['follow_up_id'] ?? null, 'cross_grade_confirmed' => true,
        ]);
        return Present::plan($plan);
    }

    public function conflicts(Request $r)
    {
        $u = $this->user();
        $ids = Access::scopeSessions(ClassSession::query(), $u)->select('class_sessions.id');
        return SyncConflict::with('session', 'resolver')->whereIn('session_id', $ids)->when($r->input('status', 'terbuka') !== 'semua', fn ($q) => $q->where('status', $r->input('status', 'terbuka')))
            ->orderByDesc('id')->limit(200)->get()->map(function ($c) use ($u) {
                $x = \App\Services\SyncService::presentConflict($c);
                $x['session'] = ['id' => $c->session_id, 'started_at' => $c->session?->started_at?->toIso8601String(), 'classroom' => $c->session?->snapshot['classroom_name'] ?? null];
                if ($c->entity === 'attendance' && $c->session && ! Access::canSeeIdentities($u, $c->session->classroom)) {
                    $x['label'] = 'Kehadiran siswa (identitas disembunyikan)';
                }
                return $x;
            });
    }
}
