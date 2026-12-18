<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\ClassSession;
use App\Models\LessonPlan;
use App\Models\Media;
use App\Models\MediaRight;
use App\Models\MediaVersion;
use App\Models\School;
use App\Services\MediaLibrary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Pustaka Media sekolah (hak pakai media, versi, cakupan, tujuan). */
class MediaController extends Controller
{
    public function index(Request $r)
    {
        $u = $this->user();
        $sid = $u->isAdmin() ? ($r->integer('school_id') ?: null) : $u->school_id;
        $q = Media::with(['versions' => fn ($q) => $q->select('id', 'media_id', 'version', 'title', 'coverage', 'objectives', 'page_count', 'activity_count', 'duration_minutes', 'size', 'created_at')]);
        if ($sid) {
            $q->whereIn('id', MediaLibrary::rightsQuery($sid)->pluck('media_id'));
        }
        if ($r->filled('q')) {
            $q->where(fn ($w) => $w->where('title', 'like', '%'.$r->q.'%')->orWhere('subject_name', 'like', '%'.$r->q.'%')->orWhere('topic', 'like', '%'.$r->q.'%'));
        }
        if ($r->filled('jenjang')) {
            $q->where('jenjang', $r->jenjang);
        }
        if ($r->filled('grade')) {
            $q->where('grade', (int) $r->grade);
        }
        $rights = $sid ? MediaRight::where('school_id', $sid)->get()->keyBy('media_id') : collect();
        return $q->orderBy('jenjang')->orderBy('grade')->orderBy('title')->get()->map(fn ($m) => [
            'id' => $m->id, 'media_id' => $m->media_uid, 'title' => $m->title, 'jenjang' => $m->jenjang, 'grade' => $m->grade, 'subject' => $m->subject_name, 'topic' => $m->topic,
            'author' => $m->author, 'origin_school' => $m->origin_school,
            'versions' => $m->versions->map(fn ($v) => ['id' => $v->id, 'version' => $v->version, 'coverage' => $v->coverage, 'objectives' => $v->objectives, 'page_count' => $v->page_count,
                'activity_count' => $v->activity_count, 'duration_minutes' => $v->duration_minutes, 'size' => $v->size, 'created_at' => $v->created_at?->toIso8601String()])->values(),
            'right' => isset($rights[$m->id]) ? ['source' => $rights[$m->id]->source, 'status' => $rights[$m->id]->status, 'expires_on' => $rights[$m->id]->expires_on?->toDateString(), 'license_note' => $rights[$m->id]->license_note] : null,
            'sessions' => $sid ? ClassSession::where('school_id', $sid)->where('media_uid', $m->media_uid)->count() : ClassSession::where('media_uid', $m->media_uid)->count(),
        ]);
    }

    public function version(int $id)
    {
        $v = MediaVersion::with('media')->findOrFail($id);
        $u = $this->user();
        $this->ensure($u->isAdmin() || MediaLibrary::schoolHasRight($u->school_id, $v->media_id), 'membuka media yang belum menjadi hak sekolah');
        return ['id' => $v->id, 'media_pk' => $v->media_id, 'media_id' => $v->media->media_uid, 'title' => $v->title, 'version' => $v->version, 'coverage' => $v->coverage, 'objectives' => $v->objectives,
            'pages' => $v->pages_index, 'page_count' => $v->page_count, 'activity_count' => $v->activity_count, 'duration_minutes' => $v->duration_minutes, 'size' => $v->size,
            'sha256' => $v->sha256, 'all_versions' => $v->media->versions()->get(['id', 'version', 'created_at']),
            'plans' => LessonPlan::where('media_version_id', $v->id)->when(! $u->isAdmin(), fn ($q) => $q->where('school_id', $u->school_id))->count()];
    }

    public function upload(Request $r)
    {
        $u = $this->user();
        $this->ensure($u->isOperator() || $u->isAdmin(), 'mengunggah ke Pustaka Media');
        $r->validate(['file' => 'required|file|max:'.(config('kelas.package_max_mb') * 1024), 'source' => 'nullable|in:unggah,studio,marketplace', 'license_note' => 'nullable|string|max:250']);
        $sid = $u->isAdmin() ? $r->integer('school_id') : $u->school_id;
        abort_if(! $sid || ! School::find($sid), 422, 'Pilih sekolah penerima hak pakai.');
        try {
            $res = MediaLibrary::import($r->file('file')->getRealPath(), $r->file('file')->getClientOriginalName(), $sid, $u, $r->input('source', 'unggah'), $r->input('license_note'));
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
        $warn = array_values(array_filter($res['findings'], fn ($f) => $f['level'] === 'peringatan'));
        return ['media_id' => $res['media']->media_uid, 'title' => $res['version']->title, 'version' => $res['version']->version, 'created' => $res['created'], 'warnings' => $warn];
    }

    public function grant(Request $r, int $mediaId)
    {
        $this->ensure($this->user()->isAdmin(), 'membagikan media ke sekolah');
        $d = $r->validate(['school_id' => 'required|exists:schools,id', 'status' => 'required|in:aktif,dicabut', 'expires_on' => 'nullable|date', 'license_note' => 'nullable|string|max:250']);
        $right = MediaRight::updateOrCreate(['school_id' => $d['school_id'], 'media_id' => $mediaId], $d + ['source' => 'contoh', 'granted_by' => $this->user()->id]);
        AuditEvent::log('hak_media_diubah', $right, $d, null, (int) $d['school_id']);
        return ['ok' => true];
    }

    /** Unduh berkas .pluto (dashboard). Hak sekolah diperiksa, unduhan diaudit. */
    public function download(int $id)
    {
        $v = MediaVersion::with('media')->findOrFail($id);
        $u = $this->user();
        $this->ensure($u->isAdmin() || MediaLibrary::schoolHasRight((int) $u->school_id, $v->media_id), 'mengunduh media ini');
        AuditEvent::log('media_diunduh', $v, ['version' => $v->version]);
        return Storage::disk('local')->download($v->path, \Illuminate\Support\Str::slug($v->title).'-'.$v->version.'.pluto', ['Content-Type' => 'application/zip']);
    }
}
