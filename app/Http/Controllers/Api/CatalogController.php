<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Curriculum;
use App\Models\CurriculumVersion;
use App\Models\EducationLevel;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\VocationalProgram;
use App\Services\Catalog;
use Illuminate\Http\Request;

/** Katalog terpusat jenjang, kelas, kurikulum, mapel, program SMK (Lampiran A). */
class CatalogController extends Controller
{
    public function index(Request $r)
    {
        $u = $this->user();
        $sid = $u->isAdmin() ? null : $u->school_id;
        return [
            'levels' => EducationLevel::with('grades')->orderBy('sort')->get(),
            'curricula' => Curriculum::with('versions')->orderBy('name')->get(),
            'programs' => VocationalProgram::where(fn ($q) => $q->whereNull('school_id')->when($sid, fn ($w) => $w->orWhere('school_id', $sid)))->orderBy('name')->get(),
            'subjects' => Subject::where(fn ($q) => $q->whereNull('school_id')->when($sid, fn ($w) => $w->orWhere('school_id', $sid)))->orderBy('name')->get(),
        ];
    }

    /** Daftar penawaran mapel (subject_offering) yang disaring jenjang/kelas/kurikulum/program. */
    public function offerings(Request $r)
    {
        $u = $this->user();
        $q = SubjectOffering::with('subject', 'level', 'program', 'curriculumVersion');
        if ($r->filled('level')) {
            $q->where('education_level_id', Catalog::levelId($r->level));
        }
        if ($r->filled('grade')) {
            $q->where('grade', (int) $r->grade);
        }
        if ($r->filled('curriculum_version_id')) {
            $q->where('curriculum_version_id', $r->curriculum_version_id);
        }
        if ($r->filled('program_id')) {
            $q->where(fn ($w) => $w->whereNull('vocational_program_id')->orWhere('vocational_program_id', $r->program_id));
        }
        $q->whereHas('subject', fn ($w) => $w->whereNull('school_id')->when(! $u->isAdmin(), fn ($x) => $x->orWhere('school_id', $u->school_id)));
        return $q->orderBy('education_level_id')->orderBy('grade')->limit(1000)->get()->map(fn ($o) => [
            'id' => $o->id, 'subject_id' => $o->subject_id, 'subject' => $o->subject->name, 'code' => $o->subject->code, 'group' => $o->subject->group, 'local' => (bool) $o->subject->school_id,
            'level' => $o->level->code, 'grade' => $o->grade, 'curriculum_version_id' => $o->curriculum_version_id, 'curriculum' => $o->curriculumVersion->name,
            'program_id' => $o->vocational_program_id, 'program' => $o->program?->name, 'is_elective' => $o->is_elective, 'status' => $o->status,
        ]);
    }

    /** Admin platform: mapel pusat. Operator: mapel lokal sekolah (kode internal, jejak perubahan). */
    public function saveSubject(Request $r, ?int $id = null)
    {
        $u = $this->user();
        $this->ensure($u->isAdmin() || $u->isOperator(), 'mengubah katalog mapel');
        $d = $r->validate(['code' => 'required|string|max:30', 'name' => 'required|string|max:150', 'group' => 'required|in:umum,pilihan,kejuruan,muatan_lokal', 'status' => 'nullable|in:aktif,nonaktif']);
        $schoolId = $u->isAdmin() ? null : $u->school_id;
        $s = $id ? Subject::findOrFail($id) : new Subject(['school_id' => $schoolId, 'created_by' => $u->id]);
        $this->ensure($u->isAdmin() || $s->school_id === $u->school_id, 'mengubah mapel pusat');
        if (! $u->isAdmin()) {
            $d['code'] = str_starts_with($d['code'], 'LOK-') ? $d['code'] : 'LOK-'.$d['code'];
        }
        $dupe = Subject::where('code', $d['code'])->where(fn ($q) => $schoolId ? $q->where('school_id', $schoolId) : $q->whereNull('school_id'))->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        abort_if($dupe, 422, 'Kode mapel sudah dipakai.');
        $old = $s->exists ? $s->only(['code', 'name', 'group', 'status']) : null;
        $s->fill($d + ['status' => $d['status'] ?? 'aktif'])->save();
        AuditEvent::log($id ? 'mapel_diubah' : 'mapel_dibuat', $s, ['old' => $old, 'new' => $d], $u, $schoolId);
        return ['id' => $s->id, 'code' => $s->code];
    }

    public function saveOffering(Request $r, ?int $id = null)
    {
        $u = $this->user();
        $this->ensure($u->isAdmin() || $u->isOperator(), 'mengubah katalog mapel');
        $d = $r->validate(['subject_id' => 'required|exists:subjects,id', 'level' => 'required|in:SD,SMP,SMA,SMK', 'grade' => 'required|integer|min:1|max:13',
            'curriculum_version_id' => 'required|exists:curriculum_versions,id', 'vocational_program_id' => 'nullable|exists:vocational_programs,id',
            'is_elective' => 'boolean', 'status' => 'nullable|in:aktif,nonaktif']);
        $subject = Subject::findOrFail($d['subject_id']);
        $this->ensure($u->isAdmin() || $subject->school_id === $u->school_id, 'menambah penawaran untuk mapel pusat');
        [$min, $max] = Catalog::LEVEL_GRADES[$d['level']];
        abort_if($d['grade'] < $min || $d['grade'] > $max, 422, 'Kelas '.$d['grade'].' tidak berlaku untuk jenjang '.$d['level'].'.');
        abort_if($subject->group === 'kejuruan' && empty($d['vocational_program_id']), 422, 'Mapel kejuruan wajib terikat program keahlian.');
        abort_if(! empty($d['vocational_program_id']) && $d['level'] !== 'SMK', 422, 'Program keahlian hanya berlaku untuk SMK.');
        $o = $id ? SubjectOffering::findOrFail($id) : new SubjectOffering();
        $o->fill(['subject_id' => $d['subject_id'], 'education_level_id' => Catalog::levelId($d['level']), 'grade' => $d['grade'], 'curriculum_version_id' => $d['curriculum_version_id'],
            'vocational_program_id' => $d['vocational_program_id'] ?? null, 'is_elective' => $d['is_elective'] ?? false, 'status' => $d['status'] ?? 'aktif'])->save();
        AuditEvent::log($id ? 'penawaran_mapel_diubah' : 'penawaran_mapel_dibuat', $o, $d, $u, $subject->school_id);
        return ['id' => $o->id];
    }

    public function saveCurriculumVersion(Request $r, ?int $id = null)
    {
        $this->ensure($this->user()->isAdmin(), 'mengubah kurikulum');
        $d = $r->validate(['curriculum_id' => 'required|exists:curricula,id', 'code' => 'required|string|max:30', 'name' => 'required|string|max:120', 'effective_from' => 'nullable|date', 'status' => 'nullable|in:aktif,nonaktif']);
        $v = $id ? CurriculumVersion::findOrFail($id) : new CurriculumVersion();
        $v->fill($d + ['status' => $d['status'] ?? 'aktif'])->save();
        AuditEvent::log('kurikulum_diubah', $v, $d);
        return ['id' => $v->id];
    }

    public function saveProgram(Request $r, ?int $id = null)
    {
        $this->ensure($this->user()->isAdmin(), 'mengubah program keahlian pusat');
        $d = $r->validate(['code' => 'required|string|max:30', 'name' => 'required|string|max:150', 'field' => 'nullable|string|max:150', 'duration_years' => 'required|in:3,4', 'status' => 'nullable|in:aktif,nonaktif']);
        $p = $id ? VocationalProgram::findOrFail($id) : new VocationalProgram();
        $p->fill($d + ['status' => $d['status'] ?? 'aktif'])->save();
        AuditEvent::log('program_diubah', $p, $d);
        return ['id' => $p->id];
    }
}
