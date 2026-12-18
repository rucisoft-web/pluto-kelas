<?php

namespace App\Services;

use App\Models\ActivityEvent;
use App\Models\Attendance;
use App\Models\AttendanceRevision;
use App\Models\AuditEvent;
use App\Models\ClassResult;
use App\Models\ClassSession;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\FollowUp;
use App\Models\LessonPlan;
use App\Models\Media;
use App\Models\MediaVersion;
use App\Models\Observation;
use App\Models\Revision;
use App\Models\RubricLevel;
use App\Models\SessionRoster;
use App\Models\SyncBatch;
use App\Models\SyncConflict;
use App\Models\TeacherNote;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sinkronisasi batch idempoten dari IFP (bagian 8, IMP-03, IMP-05).
 *
 * - idempotency_key unik: batch yang sama dikirim ulang → balasan tersimpan dikembalikan (AT-03, AT-04).
 * - unique(device_id, event_id): event yang sama tidak pernah dicatat dua kali walau dikirim dalam batch berbeda (AT-15).
 * - Ack per event: diterima | duplikat | konflik | ditolak. IFP baru menandai tersinkron setelah ack (KL-SY-07).
 * - Perubahan pada field yang juga diubah di server sejak revisi dasar perangkat tidak ditimpa: dicatat sebagai konflik (KL-SY-06, AT-05).
 * - Hak akses diperiksa ulang: sekolah, peran, penugasan kelas, dan hak media (KL-SY-05, AT-08).
 */
class SyncService
{
    public const EVENT_TYPES = [
        'session_started', 'session_paused', 'session_resumed', 'session_ended', 'session_cancelled',
        'page_viewed', 'activity_completed', 'result_recorded', 'results_finalized',
        'attendance_set', 'attendance_finalized', 'note_saved', 'observation_set', 'follow_up_saved', 'annotation_saved',
    ];
    public const ATT_STATUS = ['hadir', 'izin', 'sakit', 'alpa', 'belum'];
    public const DEVICE_STATUS = ['berlangsung', 'dijeda', 'selesai_lokal', 'menunggu_sinkron', 'dibatalkan'];

    private User $user;
    private Device $device;
    private ?int $batchId = null;
    private array $acks = [];
    private array $conflicts = [];
    private string $schema = '1.0';

    public function __construct(User $user, Device $device)
    {
        $this->user = $user;
        $this->device = $device;
    }

    /** @return array{0:int,1:array} [http status, envelope] */
    public function handle(array $in, ?string $ip = null): array
    {
        $key = trim((string) ($in['idempotency_key'] ?? ''));
        $this->schema = (string) ($in['schema_version'] ?? '');
        $errs = [];
        if (! in_array($this->schema, config('kelas.sync_schema_versions'), true)) {
            $errs[] = ['code' => 'SCHEMA_TIDAK_DIDUKUNG', 'message' => 'schema_version '.$this->schema.' belum didukung server. Perbarui Pluto Kelas IFP.', 'field' => 'schema_version'];
        }
        if (! preg_match('/^[A-Za-z0-9\-]{8,80}$/', $key)) {
            $errs[] = ['code' => 'VALIDASI', 'message' => 'idempotency_key wajib diisi (UUID).', 'field' => 'idempotency_key'];
        }
        if (($in['device_id'] ?? null) !== $this->device->id) {
            $errs[] = ['code' => 'PERANGKAT_TIDAK_SESUAI', 'message' => 'device_id tidak sesuai dengan token perangkat.', 'field' => 'device_id'];
        }
        $sessions = $in['sessions'] ?? null;
        if (! is_array($sessions)) {
            $errs[] = ['code' => 'VALIDASI', 'message' => 'sessions wajib berupa daftar.', 'field' => 'sessions'];
        }
        $eventCount = 0;
        foreach ((array) $sessions as $s) {
            $eventCount += is_array($s['events'] ?? null) ? count($s['events']) : 0;
        }
        if ($eventCount > config('kelas.sync_max_events')) {
            $errs[] = ['code' => 'BATCH_TERLALU_BESAR', 'message' => 'Batch berisi '.$eventCount.' event; batas '.config('kelas.sync_max_events').'. Kirim bertahap.', 'field' => 'sessions'];
        }
        if ($errs) {
            AuditEvent::log('sinkron_ditolak', $this->device, ['errors' => $errs], $this->user, $this->device->school_id);
            return [422, ['data' => null, 'meta' => ['server_time' => now()->toIso8601String()], 'errors' => $errs]];
        }

        // ── Idempotensi tingkat batch ─────────────────────────────────
        $existing = SyncBatch::where('idempotency_key', $key)->first();
        if ($existing) {
            return $this->replay($existing);
        }
        try {
            $batch = SyncBatch::create([
                'idempotency_key' => $key, 'school_id' => $this->device->school_id, 'device_id' => $this->device->id, 'user_id' => $this->user->id,
                'schema_version' => $this->schema, 'sessions_count' => count($sessions), 'events_count' => $eventCount, 'status' => 'diproses',
                'device_time' => $this->parseTime($in['sent_at'] ?? null), 'ip' => $ip, 'received_at' => now(),
            ]);
        } catch (QueryException) {
            // permintaan paralel dengan kunci yang sama
            $existing = SyncBatch::where('idempotency_key', $key)->first();
            return $existing ? $this->replay($existing) : [409, $this->env(null, [], [['code' => 'SEDANG_DIPROSES', 'message' => 'Batch sedang diproses. Coba lagi sebentar.']])];
        }
        $this->batchId = $batch->id;

        // ── Jam perangkat ─────────────────────────────────────────────
        $offset = null;
        $clockWarn = false;
        if ($sent = $this->parseTime($in['sent_at'] ?? null)) {
            $offset = now()->getTimestamp() - $sent->getTimestamp();
            $clockWarn = abs($offset) > config('kelas.clock_tolerance_minutes') * 60;
        }

        $sessOut = [];
        foreach ($sessions as $s) {
            $sessOut[] = $this->processSession((array) $s, $offset, $clockWarn);
        }

        $accepted = count(array_filter($this->acks, fn ($a) => in_array($a['status'], ['diterima', 'duplikat', 'konflik'], true)));
        $rejected = count(array_filter($this->acks, fn ($a) => $a['status'] === 'ditolak'));
        $env = $this->env([
            'batch_id' => $batch->id,
            'idempotency_key' => $key,
            'sessions' => $sessOut,
            'acks' => $this->acks,
            'conflicts' => $this->conflicts,
        ], ['server_time' => now()->toIso8601String(), 'clock_offset_seconds' => $offset, 'clock_warning' => $clockWarn, 'replayed' => false,
            'accepted' => $accepted, 'rejected' => $rejected, 'conflicts' => count($this->conflicts)]);

        $batch->update(['accepted_count' => $accepted, 'rejected_count' => $rejected, 'conflict_count' => count($this->conflicts), 'status' => 'selesai',
            'response' => json_encode($env, JSON_UNESCAPED_UNICODE)]);
        $this->device->forceFill([
            'last_seen_at' => now(), 'last_sync_at' => now(), 'app_version' => substr((string) ($in['app_version'] ?? $this->device->app_version), 0, 20),
            'last_storage' => is_array($in['storage'] ?? null) ? array_intersect_key($in['storage'], array_flip(['usage', 'quota', 'pending_bytes'])) : $this->device->last_storage,
            'pending_reported' => max(0, (int) ($in['pending_after'] ?? 0)),
        ])->save();
        AuditEvent::log('sinkron', $this->device, ['batch' => $batch->id, 'diterima' => $accepted, 'ditolak' => $rejected, 'konflik' => count($this->conflicts)], $this->user, $this->device->school_id);
        return [200, $env];
    }

    private function replay(SyncBatch $b): array
    {
        if ($b->device_id !== $this->device->id) {
            return [409, $this->env(null, [], [['code' => 'KUNCI_DIPAKAI', 'message' => 'idempotency_key sudah dipakai perangkat lain.', 'field' => 'idempotency_key']])];
        }
        if (! $b->response) {
            return [409, $this->env(null, ['retry_after' => 5], [['code' => 'SEDANG_DIPROSES', 'message' => 'Batch sedang diproses. Coba lagi sebentar.']])];
        }
        $env = json_decode($b->response, true);
        $env['meta']['replayed'] = true;
        $env['meta']['server_time'] = now()->toIso8601String();
        $this->device->forceFill(['last_seen_at' => now(), 'last_sync_at' => now()])->save();
        return [200, $env];
    }

    private function env($data, array $meta = [], array $errors = []): array
    {
        return ['data' => $data, 'meta' => $meta, 'errors' => $errors];
    }

    private function parseTime($v): ?Carbon
    {
        if (! is_string($v) || $v === '') {
            return null;
        }
        try {
            return Carbon::parse($v)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    private function rejectAll(array $s, string $code, string $message): array
    {
        foreach ((array) ($s['events'] ?? []) as $e) {
            $this->acks[] = ['event_id' => $e['event_id'] ?? null, 'local_session_id' => $s['local_session_id'] ?? null, 'status' => 'ditolak', 'code' => $code, 'reason' => $message];
        }
        AuditEvent::log('sinkron_sesi_ditolak', $this->device, ['session' => $s['local_session_id'] ?? null, 'code' => $code, 'classroom' => $s['classroom_id'] ?? null], $this->user, $this->device->school_id);
        return ['local_session_id' => $s['local_session_id'] ?? null, 'rejected' => true, 'code' => $code, 'reason' => $message, 'sync_state' => 'gagal'];
    }

    private function processSession(array $s, ?int $offset, bool $clockWarn): array
    {
        $sid = (string) ($s['local_session_id'] ?? '');
        if (! Str::isUuid($sid)) {
            return $this->rejectAll($s, 'VALIDASI', 'local_session_id harus UUID.');
        }
        $classroom = Classroom::find($s['classroom_id'] ?? '');
        if (! $classroom) {
            return $this->rejectAll($s, 'KELAS_TIDAK_DITEMUKAN', 'Kelas tidak ditemukan di server. Perbarui cache kelas di IFP.');
        }
        // Pemisahan sekolah
        if ($classroom->school_id !== $this->device->school_id || $this->user->school_id !== $this->device->school_id) {
            return $this->rejectAll($s, 'SEKOLAH_TIDAK_SESUAI', 'Kelas, guru, dan perangkat harus berasal dari sekolah yang sama.');
        }
        if (! $this->user->isTeacher()) {
            return $this->rejectAll($s, 'PERAN_TIDAK_BERHAK', 'Hanya akun guru yang dapat mengirim sesi kelas.');
        }
        $started = $this->parseTime($s['started_at'] ?? null) ?? now();
        // Penugasan kelas berlaku pada tanggal sesi (termasuk guru pengganti dalam periode delegasi)
        if (! Access::isAssigned($this->user, $classroom->id, $started)) {
            return $this->rejectAll($s, 'PENUGASAN_TIDAK_BERLAKU', 'Guru tidak memiliki penugasan aktif di '.$classroom->name.' pada tanggal sesi. Minta operator memeriksa penugasan atau delegasi.');
        }
        // Hak media
        $mediaVersion = null;
        if (! empty($s['media_id'])) {
            $media = Media::where('media_uid', $s['media_id'])->first();
            if (! $media || ! MediaLibrary::schoolHasRight($classroom->school_id, $media->id)) {
                return $this->rejectAll($s, 'MEDIA_TIDAK_BERHAK', 'Pluto Media "'.($s['snapshot']['media_title'] ?? $s['media_id']).'" belum terdaftar di Pustaka Media sekolah. Minta operator mengunggahnya, lalu kirim ulang.');
            }
            $mediaVersion = MediaVersion::where('media_id', $media->id)->where('version', (string) ($s['media_version'] ?? ''))->first();
            if (! $mediaVersion) {
                return $this->rejectAll($s, 'MEDIA_VERSI_TIDAK_DIKENAL', 'Versi '.($s['media_version'] ?? '?').' dari "'.$media->title.'" belum ada di Pustaka Media sekolah.');
            }
        }
        $plan = ! empty($s['lesson_plan_id']) ? LessonPlan::find($s['lesson_plan_id']) : null;
        if ($plan && $plan->school_id !== $classroom->school_id) {
            $plan = null;
        }

        $session = ClassSession::find($sid);
        if ($session && $session->device_id && $session->device_id !== $this->device->id) {
            return $this->rejectAll($s, 'SESI_DI_PERANGKAT_LAIN', 'Sesi ini tercatat dari IFP lain. Satu sesi tidak boleh aktif di dua IFP.');
        }
        if ($session && $session->school_id !== $classroom->school_id) {
            return $this->rejectAll($s, 'SEKOLAH_TIDAK_SESUAI', 'Sesi milik sekolah lain.');
        }

        $isNew = ! $session;
        if ($isNew) {
            $snap = is_array($s['snapshot'] ?? null) ? $s['snapshot'] : [];
            $classroom->loadMissing('academicYear.curriculumVersion', 'level', 'program');
            $offering = $plan?->offering ?? (! empty($s['subject_offering_id']) ? \App\Models\SubjectOffering::with('subject')->find($s['subject_offering_id']) : null);
            // Snapshot pelaksanaan: tidak berubah bila katalog/media berubah kemudian (AT-14)
            $snapshot = [
                'classroom_name' => $classroom->name, 'classroom_code' => $classroom->code, 'level' => $classroom->level?->code, 'grade' => $classroom->grade,
                'program' => $classroom->program?->name, 'academic_year' => $classroom->academicYear?->name,
                'curriculum' => $classroom->academicYear?->curriculumVersion?->name,
                'subject' => $offering?->subject?->name ?? ($snap['subject'] ?? null),
                'media_title' => $mediaVersion?->title ?? ($snap['media_title'] ?? null), 'media_version' => $mediaVersion?->version,
                'plan_title' => $plan?->title ?? ($snap['plan_title'] ?? null),
                'objectives' => $plan ? $plan->objectives->map(fn ($o) => ['ref' => $o->ref ?? ('g'.$o->id), 'code' => $o->code, 'text' => $o->text])->values()->all()
                    : ($mediaVersion?->objectives ?? []),
                'teacher_name' => $this->user->name, 'device_name' => $this->device->name,
                'device_reported' => array_intersect_key($snap, array_flip(['media_title', 'subject', 'plan_title', 'mode'])),
            ];
            $session = new ClassSession(['id' => $sid]);
            $session->fill([
                'school_id' => $classroom->school_id, 'lesson_plan_id' => $plan?->id, 'classroom_id' => $classroom->id, 'teacher_id' => $this->user->id,
                'subject_offering_id' => $offering?->id, 'device_id' => $this->device->id, 'media_version_id' => $mediaVersion?->id,
                'media_uid' => $s['media_id'] ?? null, 'media_version' => $s['media_version'] ?? null, 'snapshot' => $snapshot,
                'started_at' => $started, 'device_tz' => substr((string) ($s['device_tz'] ?? ''), 0, 40) ?: null, 'received_at' => now(),
            ]);
        }
        $devStatus = in_array($s['status'] ?? '', self::DEVICE_STATUS, true) ? $s['status'] : 'berlangsung';
        $session->paused_seconds = max(0, (int) ($s['paused_seconds'] ?? $session->paused_seconds));
        if ($e = $this->parseTime($s['ended_at'] ?? null)) {
            $session->ended_at = $e;
        }
        if ($clockWarn || ! empty($s['clock_suspect'])) {
            $session->clock_warning = true;
            $session->clock_offset_seconds = $offset;
        }
        if ($session->status !== 'dibatalkan') {
            $session->status = in_array($devStatus, ['selesai_lokal', 'menunggu_sinkron'], true) ? 'tersinkron' : $devStatus;
        }
        $session->synced_at = now();
        $session->save();

        if ($isNew) {
            $this->detectDuplicate($session);
            if ($plan && $plan->status !== 'batal') {
                $plan->update(['status' => 'dipakai']);
            }
        }

        // Snapshot roster (KL-AT-02): keanggotaan saat sesi; perubahan kelas kemudian tidak mengubah riwayat.
        if ($classroom->roster_enabled && is_array($s['roster_snapshot'] ?? null)) {
            $valid = \App\Models\Student::where('school_id', $classroom->school_id)->whereIn('id', array_filter(array_column($s['roster_snapshot'], 'student_id'), 'is_string'))->get()->keyBy('id');
            foreach ($s['roster_snapshot'] as $r) {
                $st = $valid[$r['student_id'] ?? ''] ?? null;
                if ($st && ! SessionRoster::where('session_id', $sid)->where('student_id', $st->id)->exists()) {
                    SessionRoster::create(['session_id' => $sid, 'student_id' => $st->id, 'internal_code' => $st->internal_code, 'display_name' => $st->display_name]);
                }
            }
        }

        // Event berurutan per sesi (sequence_no)
        $events = array_values(array_filter((array) ($s['events'] ?? []), 'is_array'));
        usort($events, fn ($a, $b) => ((int) ($a['sequence_no'] ?? 0)) <=> ((int) ($b['sequence_no'] ?? 0)));
        foreach ($events as $e) {
            $this->processEvent($session, $classroom, $e);
        }

        $session->refresh();
        $open = SyncConflict::where('session_id', $sid)->where('status', 'terbuka')->count();
        $session->update(['sync_state' => $open ? 'konflik' : 'tersinkron', 'event_count' => ActivityEvent::where('session_id', $sid)->count()]);

        return [
            'local_session_id' => $sid,
            'status' => $session->status,
            'sync_state' => $session->sync_state,
            'server_revision' => $session->revision,
            'open_conflicts' => $open,
            'duplicate_review' => $session->duplicate_review,
            'revisions' => self::revisionMap($sid),
        ];
    }

    /** Revisi terkini per baris agar IFP memakai revisi dasar yang benar untuk perubahan berikutnya. */
    public static function revisionMap(string $sid): array
    {
        return [
            'attendance' => Attendance::where('session_id', $sid)->pluck('revision', 'student_id'),
            'notes' => TeacherNote::where('session_id', $sid)->pluck('revision', 'id'),
            'results' => ClassResult::where('session_id', $sid)->pluck('revision', 'activity_key'),
            'observations' => Observation::where('session_id', $sid)->pluck('revision', 'objective_ref'),
        ];
    }

    /** KL-SY-08: sesi yang sama dibuat di dua perangkat — tandai untuk ditinjau guru, tidak digabung otomatis. */
    private function detectDuplicate(ClassSession $s): void
    {
        $start = $s->started_at;
        $end = $s->ended_at ?? $start->copy()->addMinutes(90);
        $q = ClassSession::where('id', '!=', $s->id)->where('school_id', $s->school_id)->where('device_id', '!=', $s->device_id)->where('status', '!=', 'dibatalkan');
        $q->where(function ($w) use ($s, $start, $end) {
            if ($s->lesson_plan_id) {
                $w->orWhere('lesson_plan_id', $s->lesson_plan_id);
            }
            $w->orWhere(fn ($x) => $x->where('classroom_id', $s->classroom_id)->where('started_at', '<', $end)
                ->where(fn ($y) => $y->where('ended_at', '>', $start)->orWhere(fn ($z) => $z->whereNull('ended_at')->where('started_at', '>', $start->copy()->subMinutes(90)))));
        });
        if ($other = $q->orderBy('started_at')->first()) {
            $s->update(['duplicate_of_id' => $other->id, 'duplicate_review' => 'perlu_tinjau']);
            AuditEvent::log('sesi_ganda_terdeteksi', $s, ['dengan' => $other->id], $this->user, $s->school_id);
        }
    }

    private function ack(array $e, ClassSession $s, string $status, ?string $code = null, ?string $reason = null): void
    {
        $this->acks[] = array_filter(['event_id' => $e['event_id'] ?? null, 'local_session_id' => $s->id, 'status' => $status, 'code' => $code, 'reason' => $reason], fn ($v) => $v !== null);
    }

    private function processEvent(ClassSession $s, Classroom $c, array $e): void
    {
        $eid = (string) ($e['event_id'] ?? '');
        if (! Str::isUuid($eid)) {
            $this->ack($e, $s, 'ditolak', 'VALIDASI', 'event_id harus UUID.');
            return;
        }
        if (ActivityEvent::where('device_id', $this->device->id)->where('event_id', $eid)->exists()) {
            $this->ack($e, $s, 'duplikat');
            return;
        }
        $type = (string) ($e['type'] ?? '');
        if (! in_array($type, self::EVENT_TYPES, true)) {
            $this->ack($e, $s, 'ditolak', 'TIPE_TIDAK_DIKENAL', 'Jenis event "'.$type.'" tidak dikenal.');
            return;
        }
        $at = $this->parseTime($e['occurred_at'] ?? null);
        if (! $at) {
            $this->ack($e, $s, 'ditolak', 'VALIDASI', 'occurred_at wajib berformat ISO-8601.');
            return;
        }
        $p = is_array($e['payload'] ?? null) ? $e['payload'] : [];
        $p = $this->minimize($p);

        try {
            $status = DB::transaction(function () use ($s, $c, $e, $eid, $type, $at, $p) {
                $result = $this->apply($s, $c, $type, $at, $p, $eid);
                if ($result[0] === 'ditolak') {
                    return $result;
                }
                ActivityEvent::create([
                    'event_id' => $eid, 'device_id' => $this->device->id, 'session_id' => $s->id, 'sequence_no' => (int) ($e['sequence_no'] ?? 0),
                    'type' => $type, 'activity_id' => isset($p['activity_id']) ? substr((string) $p['activity_id'], 0, 80) : null,
                    'objective_ref' => isset($p['objective_ref']) ? substr((string) $p['objective_ref'], 0, 30) : null,
                    'page_uid' => isset($p['page_uid']) ? substr((string) $p['page_uid'], 0, 80) : null,
                    'payload' => $p, 'occurred_at' => $at, 'device_tz' => $s->device_tz, 'received_at' => now(), 'schema_version' => $this->schema,
                    'sync_batch_id' => $this->batchId, 'ack_status' => $result[0],
                ]);
                if ((int) ($e['sequence_no'] ?? 0) > $s->last_sequence_no) {
                    $s->last_sequence_no = (int) $e['sequence_no'];
                    $s->saveQuietly();
                }
                return $result;
            });
        } catch (QueryException $ex) {
            // event yang sama masuk bersamaan dari permintaan lain
            if (ActivityEvent::where('device_id', $this->device->id)->where('event_id', $eid)->exists()) {
                $this->ack($e, $s, 'duplikat');
                return;
            }
            report($ex);
            $this->ack($e, $s, 'ditolak', 'GALAT_SERVER', 'Server gagal menyimpan event. Akan dicoba lagi.');
            return;
        }
        $this->ack($e, $s, $status[0], $status[1] ?? null, $status[2] ?? null);
    }

    /** Data minimal: buang field identitas yang tidak diperlukan (bagian 10). */
    private function minimize(array $p): array
    {
        unset($p['student_name'], $p['display_name'], $p['email'], $p['phone']);
        array_walk_recursive($p, function (&$v) {
            if (is_string($v) && mb_strlen($v) > 4000) {
                $v = mb_substr($v, 0, 4000);
            }
        });
        return $p;
    }

    /** @return array{0:string,1?:string,2?:string} */
    private function apply(ClassSession $s, Classroom $c, string $type, Carbon $at, array $p, string $eid): array
    {
        switch ($type) {
            case 'session_started':
                if (! $s->started_at || $at->lt($s->started_at)) {
                    $s->started_at = $at;
                    $s->saveQuietly();
                }
                return ['diterima'];
            case 'session_ended':
                $s->ended_at = $at;
                $s->saveQuietly();
                return ['diterima'];
            case 'session_cancelled':
                $reason = trim((string) ($p['reason'] ?? ''));
                if ($reason === '') {
                    return ['ditolak', 'ALASAN_WAJIB', 'Pembatalan sesi wajib disertai alasan.'];
                }
                $s->forceFill(['status' => 'dibatalkan', 'cancel_reason' => mb_substr($reason, 0, 250), 'cancelled_by' => $this->user->id])->saveQuietly();
                if ($s->lesson_plan_id) {
                    LessonPlan::where('id', $s->lesson_plan_id)->where('status', 'dipakai')->update(['status' => 'siap']);
                }
                AuditEvent::log('sesi_dibatalkan', $s, ['reason' => $reason, 'source' => 'ifp'], $this->user, $s->school_id);
                return ['diterima'];
            case 'session_paused':
            case 'session_resumed':
            case 'page_viewed':
            case 'annotation_saved':
                return ['diterima'];
            case 'activity_completed':
                return $this->applyActivity($s, $p);
            case 'result_recorded':
                return $this->applyResult($s, $p, $at);
            case 'results_finalized':
                $s->forceFill(['results_finalized_at' => $s->results_finalized_at ?? $at])->saveQuietly();
                return ['diterima'];
            case 'attendance_set':
                return $this->applyAttendance($s, $c, $p, $at, $eid);
            case 'attendance_finalized':
                $s->forceFill(['attendance_finalized_at' => $s->attendance_finalized_at ?? $at])->saveQuietly();
                return ['diterima'];
            case 'note_saved':
                return $this->applyNote($s, $p, $at, $eid);
            case 'observation_set':
                return $this->applyObservation($s, $p, $at, $eid);
            case 'follow_up_saved':
                return $this->applyFollowUp($s, $p);
        }
        return ['ditolak', 'TIPE_TIDAK_DIKENAL', 'Jenis event tidak dikenal.'];
    }

    /** KL-SE-06/AT-10: hasil aktivitas bersama selalu tingkat kelas; tidak ada atribusi ke siswa. */
    private function applyActivity(ClassSession $s, array $p): array
    {
        $key = substr((string) ($p['activity_id'] ?? ''), 0, 80);
        if ($key === '') {
            return ['ditolak', 'VALIDASI', 'activity_id wajib diisi.'];
        }
        $r = ClassResult::firstOrNew(['session_id' => $s->id, 'activity_key' => $key]);
        if (! $r->exists) {
            $r->fill(['activity_title' => mb_substr((string) ($p['title'] ?? $p['template'] ?? 'Aktivitas'), 0, 250), 'page_title' => mb_substr((string) ($p['page_title'] ?? ''), 0, 250) ?: null,
                'template' => substr((string) ($p['template'] ?? ''), 0, 30) ?: null, 'objective_refs' => array_values(array_map('strval', (array) ($p['objective_ids'] ?? []))), 'source' => 'otomatis']);
        }
        if ($r->source === 'guru') {
            return ['diterima']; // nilai sudah diverifikasi/ditetapkan guru; event tetap tersimpan sebagai jejak
        }
        $r->attempts = (int) $r->attempts + 1;
        $r->completed = $r->completed || ! array_key_exists('completed', $p) || (bool) $p['completed'];
        if (isset($p['correct'], $p['total']) && is_numeric($p['correct']) && is_numeric($p['total']) && (int) $p['total'] > 0) {
            $r->correct = (int) $r->correct + max(0, (int) $p['correct']);
            $r->total = (int) $r->total + (int) $p['total'];
        }
        $r->save();
        return ['diterima'];
    }

    private function applyResult(ClassSession $s, array $p, Carbon $at): array
    {
        $key = substr((string) ($p['activity_key'] ?? $p['activity_id'] ?? ''), 0, 80);
        if ($key === '') {
            return ['ditolak', 'VALIDASI', 'activity_key wajib diisi.'];
        }
        $r = ClassResult::firstOrNew(['session_id' => $s->id, 'activity_key' => $key]);
        $new = [
            'attempts' => max(0, (int) ($p['attempts'] ?? $r->attempts ?? 0)),
            'completed' => (bool) ($p['completed'] ?? $r->completed ?? false),
            'correct' => isset($p['correct']) && $p['correct'] !== '' && $p['correct'] !== null ? max(0, (int) $p['correct']) : null,
            'total' => isset($p['total']) && $p['total'] !== '' && $p['total'] !== null ? max(0, (int) $p['total']) : null,
            'difficulty_note' => isset($p['difficulty_note']) ? mb_substr((string) $p['difficulty_note'], 0, 250) : $r->difficulty_note,
            'needs_repeat' => (bool) ($p['needs_repeat'] ?? $r->needs_repeat ?? false),
            'verified' => (bool) ($p['verified'] ?? true),
        ];
        if ($new['correct'] !== null && $new['total'] !== null && $new['correct'] > $new['total']) {
            return ['ditolak', 'VALIDASI', 'Jumlah benar tidak boleh melebihi jumlah respons terukur.'];
        }
        $base = (int) ($p['base_revision'] ?? 0);
        if ($r->exists && $r->revision > $base && $r->source === 'guru' && $this->lastSource('result', $s->id, $key) === 'web' && $this->differs($r, $new, ['attempts', 'completed', 'correct', 'total', 'needs_repeat'])) {
            return $this->conflict($s, 'result', $key, 'Hasil aktivitas: '.($r->activity_title ?? $key), $r->only(array_keys($new)) + ['revision' => $r->revision], $new, $at);
        }
        $old = $r->exists ? $r->only(array_keys($new)) : null;
        if (! $r->exists) {
            $r->fill(['activity_title' => mb_substr((string) ($p['activity_title'] ?? 'Aktivitas'), 0, 250), 'page_title' => $p['page_title'] ?? null,
                'template' => $p['template'] ?? null, 'objective_refs' => array_values(array_map('strval', (array) ($p['objective_refs'] ?? [])))]);
        }
        $r->fill($new + ['source' => 'guru', 'updated_by' => $this->user->id]);
        if ($old !== null) {
            $r->revision = $r->revision + 1;
        }
        $r->save();
        if ($old !== null) {
            $this->revision($s, 'result', $key, $r->revision, $old, $new, $p['reason'] ?? null, 'ifp');
        }
        return ['diterima'];
    }

    private function applyAttendance(ClassSession $s, Classroom $c, array $p, Carbon $at, string $eid): array
    {
        if (! $c->roster_enabled) {
            return ['ditolak', 'ROSTER_NONAKTIF', 'Kehadiran per siswa tidak diaktifkan untuk kelas ini.'];
        }
        $sid = (string) ($p['student_id'] ?? '');
        $status = (string) ($p['status'] ?? '');
        if (! in_array($status, self::ATT_STATUS, true)) {
            return ['ditolak', 'VALIDASI', 'Status kehadiran tidak dikenal.'];
        }
        if (! SessionRoster::where('session_id', $s->id)->where('student_id', $sid)->exists()) {
            return ['ditolak', 'SISWA_TIDAK_ADA_DI_ROSTER', 'Siswa tidak ada pada snapshot roster sesi ini.'];
        }
        $note = isset($p['note']) ? mb_substr(trim((string) $p['note']), 0, 250) : null;
        $note = $note === '' ? null : $note;
        $a = Attendance::where('session_id', $s->id)->where('student_id', $sid)->first();
        $base = (int) ($p['base_revision'] ?? 0);
        if (! $a) {
            $a = Attendance::create(['session_id' => $s->id, 'student_id' => $sid, 'status' => $status, 'note' => $note, 'revision' => 1,
                'updated_by' => $this->user->id, 'updated_source' => 'ifp', 'device_updated_at' => $at]);
            return ['diterima'];
        }
        if ($a->status === $status && $a->note === $note) {
            return ['diterima'];
        }
        // Server telah mengubah baris ini sejak revisi yang dilihat perangkat → konflik, jangan timpa
        if ($a->revision > $base && $a->updated_source === 'web') {
            $by = User::find($a->updated_by)?->name ?? 'pengguna dashboard';
            $name = SessionRoster::where('session_id', $s->id)->where('student_id', $sid)->value('display_name');
            return $this->conflict($s, 'attendance', $sid, 'Kehadiran '.$name,
                ['status' => $a->status, 'note' => $a->note, 'revision' => $a->revision, 'by' => $by, 'at' => $a->updated_at?->toIso8601String()],
                ['status' => $status, 'note' => $note, 'base_revision' => $base], $at, 'Dashboard web oleh '.$by.' ('.$a->updated_at?->format('d/m/Y H:i').')');
        }
        $this->changeAttendance($a, $status, $note, $this->user->id, 'ifp', $p['reason'] ?? ($s->attendance_finalized_at ? 'Perubahan dari IFP setelah final' : null), $at);
        return ['diterima'];
    }

    public static function changeAttendance(Attendance $a, string $status, ?string $note, ?int $actor, string $source, ?string $reason, ?Carbon $at = null): void
    {
        AttendanceRevision::create([
            'attendance_id' => $a->id, 'session_id' => $a->session_id, 'student_id' => $a->student_id, 'old_status' => $a->status, 'old_note' => $a->note,
            'new_status' => $status, 'new_note' => $note, 'revision' => $a->revision + 1, 'actor_id' => $actor, 'source' => $source,
            'reason' => $reason ? mb_substr($reason, 0, 250) : null, 'changed_at' => $at ?? now(),
        ]);
        $a->update(['status' => $status, 'note' => $note, 'revision' => $a->revision + 1, 'updated_by' => $actor, 'updated_source' => $source,
            'device_updated_at' => $source === 'ifp' ? ($at ?? now()) : $a->device_updated_at]);
    }

    private function applyNote(ClassSession $s, array $p, Carbon $at, string $eid): array
    {
        $id = (string) ($p['note_id'] ?? '');
        if (! Str::isUuid($id)) {
            return ['ditolak', 'VALIDASI', 'note_id harus UUID.'];
        }
        $body = trim((string) ($p['body'] ?? ''));
        if ($body === '') {
            return ['ditolak', 'VALIDASI', 'Isi catatan kosong.'];
        }
        $kind = in_array($p['kind'] ?? '', ['kendala', 'respons', 'perbaikan_materi', 'refleksi'], true) ? $p['kind'] : 'refleksi';
        $vis = ($p['visibility'] ?? '') === 'sekolah' ? 'sekolah' : 'pribadi';
        $n = TeacherNote::find($id);
        if ($n && $n->session_id !== $s->id) {
            return ['ditolak', 'VALIDASI', 'Catatan milik sesi lain.'];
        }
        if (! $n) {
            TeacherNote::create(['id' => $id, 'session_id' => $s->id, 'author_id' => $this->user->id, 'kind' => $kind, 'body' => mb_substr($body, 0, 4000), 'visibility' => $vis, 'updated_source' => 'ifp']);
            return ['diterima'];
        }
        if ($n->author_id !== $this->user->id) {
            return ['ditolak', 'BUKAN_PENULIS', 'Catatan hanya dapat diubah penulisnya.'];
        }
        $new = ['kind' => $kind, 'body' => mb_substr($body, 0, 4000), 'visibility' => $vis];
        if (! $this->differs($n, $new, ['kind', 'body', 'visibility'])) {
            return ['diterima'];
        }
        $base = (int) ($p['base_revision'] ?? 0);
        if ($n->revision > $base && $n->updated_source === 'web') {
            return $this->conflict($s, 'note', $id, 'Catatan guru', $n->only(['kind', 'body', 'visibility']) + ['revision' => $n->revision], $new + ['base_revision' => $base], $at,
                'Dashboard web ('.$n->updated_at?->format('d/m/Y H:i').')');
        }
        $old = $n->only(['kind', 'body', 'visibility']);
        $n->update($new + ['revision' => $n->revision + 1, 'updated_source' => 'ifp']);
        $this->revision($s, 'note', $id, $n->revision, $old, $new, $p['reason'] ?? null, 'ifp');
        return ['diterima'];
    }

    private function applyObservation(ClassSession $s, array $p, Carbon $at, string $eid): array
    {
        $ref = substr((string) ($p['objective_ref'] ?? ''), 0, 30);
        if ($ref === '') {
            return ['ditolak', 'VALIDASI', 'objective_ref wajib diisi.'];
        }
        $level = null;
        if (! empty($p['rubric_level_code'])) {
            $level = RubricLevel::where('school_id', $s->school_id)->where('code', $p['rubric_level_code'])->first();
            if (! $level) {
                return ['ditolak', 'RUBRIK_TIDAK_DIKENAL', 'Tingkat rubrik tidak dikenal sekolah.'];
            }
        }
        $o = Observation::firstOrNew(['session_id' => $s->id, 'objective_ref' => $ref]);
        $new = ['rubric_level_id' => $level?->id, 'note' => isset($p['note']) ? mb_substr((string) $p['note'], 0, 250) : null];
        if ($o->exists) {
            if (! $this->differs($o, $new, ['rubric_level_id', 'note'])) {
                return ['diterima'];
            }
            $base = (int) ($p['base_revision'] ?? 0);
            if ($o->revision > $base && $this->lastSource('observation', $s->id, $ref) === 'web') {
                return $this->conflict($s, 'observation', $ref, 'Observasi '.($o->objective_code ?? $ref), $o->only(['rubric_level_id', 'note']) + ['revision' => $o->revision], $new, $at);
            }
            $old = $o->only(['rubric_level_id', 'note']);
            $o->fill($new)->revision = $o->revision + 1;
            $o->save();
            $this->revision($s, 'observation', $ref, $o->revision, $old, $new, $p['reason'] ?? null, 'ifp');
            return ['diterima'];
        }
        $o->fill($new + ['objective_code' => $p['objective_code'] ?? null, 'objective_text' => $p['objective_text'] ?? null, 'author_id' => $this->user->id])->save();
        return ['diterima'];
    }

    private function applyFollowUp(ClassSession $s, array $p): array
    {
        $id = (string) ($p['follow_up_id'] ?? '');
        if (! Str::isUuid($id)) {
            return ['ditolak', 'VALIDASI', 'follow_up_id harus UUID.'];
        }
        $action = in_array($p['action'] ?? '', ['ulang_materi', 'latihan_tambahan', 'diskusi', 'sesi_baru'], true) ? $p['action'] : null;
        if (! $action) {
            return ['ditolak', 'VALIDASI', 'Jenis tindak lanjut tidak dikenal.'];
        }
        $f = FollowUp::find($id);
        $data = ['action' => $action, 'objective_ref' => $p['objective_ref'] ?? null, 'objective_text' => $p['objective_text'] ?? null,
            'description' => isset($p['description']) ? mb_substr((string) $p['description'], 0, 1000) : null,
            'due_on' => ! empty($p['due_on']) ? substr((string) $p['due_on'], 0, 10) : null,
            'status' => in_array($p['status'] ?? '', ['terbuka', 'selesai', 'batal'], true) ? $p['status'] : 'terbuka'];
        if ($f) {
            if ($f->session_id !== $s->id) {
                return ['ditolak', 'VALIDASI', 'Tindak lanjut milik sesi lain.'];
            }
            $old = $f->only(array_keys($data));
            $f->update($data + ['revision' => $f->revision + 1]);
            $this->revision($s, 'follow_up', $id, $f->revision, $old, $data, null, 'ifp');
        } else {
            FollowUp::create(['id' => $id, 'school_id' => $s->school_id, 'session_id' => $s->id, 'classroom_id' => $s->classroom_id, 'author_id' => $this->user->id] + $data);
        }
        return ['diterima'];
    }

    private function conflict(ClassSession $s, string $entity, string $key, string $label, array $server, array $device, Carbon $at, ?string $serverSource = null): array
    {
        $c = SyncConflict::create([
            'school_id' => $s->school_id, 'session_id' => $s->id, 'entity' => $entity, 'entity_key' => $key, 'label' => $label,
            'server_value' => $server, 'server_source' => $serverSource ?? 'Dashboard web', 'device_value' => $device,
            'device_source' => (stripos($this->device->name, 'IFP') === false ? 'IFP ' : '').$this->device->name.' oleh '.$this->user->name.' ('.$at->format('d/m/Y H:i').')', 'status' => 'terbuka',
        ]);
        $this->conflicts[] = self::presentConflict($c);
        AuditEvent::log('konflik_sinkron', $s, ['conflict' => $c->id, 'entity' => $entity, 'key' => $key], $this->user, $s->school_id);
        return ['konflik', 'KONFLIK', 'Data ini juga diubah di server. Pilih nilai yang dipakai.'];
    }

    public static function presentConflict(SyncConflict $c): array
    {
        return [
            'id' => $c->id, 'local_session_id' => $c->session_id, 'entity' => $c->entity, 'entity_key' => $c->entity_key, 'label' => $c->label,
            'server_value' => $c->server_value, 'server_source' => $c->server_source, 'device_value' => $c->device_value, 'device_source' => $c->device_source,
            'status' => $c->status, 'resolution' => $c->resolution, 'resolved_value' => $c->resolved_value, 'reason' => $c->reason,
            'resolved_by' => $c->resolver?->name, 'resolved_at' => $c->resolved_at?->toIso8601String(), 'created_at' => $c->created_at?->toIso8601String(),
            'actions' => ['server', 'perangkat', 'manual'],
        ];
    }

    private function differs($model, array $new, array $fields): bool
    {
        foreach ($fields as $f) {
            if (array_key_exists($f, $new) && (string) $model->{$f} !== (string) (is_bool($new[$f]) ? (int) $new[$f] : $new[$f])) {
                return true;
            }
        }
        return false;
    }

    private function lastSource(string $entity, string $sid, string $key): ?string
    {
        return Revision::where('entity', $entity)->where('entity_id', $key)->where('session_id', $sid)->orderByDesc('id')->value('source');
    }

    private function revision(ClassSession $s, string $entity, string $id, int $rev, ?array $old, array $new, ?string $reason, string $source): void
    {
        Revision::create(['school_id' => $s->school_id, 'session_id' => $s->id, 'entity' => $entity, 'entity_id' => $id, 'revision' => $rev,
            'old_values' => $old, 'new_values' => $new, 'actor_id' => $this->user->id, 'source' => $source, 'reason' => $reason ? mb_substr((string) $reason, 0, 250) : null, 'created_at' => now()]);
    }
}
