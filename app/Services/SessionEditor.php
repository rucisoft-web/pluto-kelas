<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AuditEvent;
use App\Models\ClassResult;
use App\Models\ClassSession;
use App\Models\Observation;
use App\Models\Revision;
use App\Models\SyncConflict;
use App\Models\TeacherNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Koreksi setelah sinkron (KL-AT-03, KL-HA-05, AT-11) dan penyelesaian konflik (KL-SY-06, AT-05).
 * Setiap perubahan menyimpan nilai lama, nilai baru, pelaku, waktu, dan alasan. Tidak ada yang dihapus.
 */
class SessionEditor
{
    public function __construct(private User $u, private ClassSession $s, private string $source = 'web') {}

    private function fail(string $msg, int $code = 422): never
    {
        throw new HttpException($code, $msg);
    }

    private function needReason(?string $reason): string
    {
        $r = trim((string) $reason);
        if (mb_strlen($r) < 5) {
            $this->fail('Alasan perubahan wajib diisi (minimal 5 karakter).');
        }
        return mb_substr($r, 0, 250);
    }

    private function rev(string $entity, string $id, int $rev, ?array $old, array $new, ?string $reason): void
    {
        Revision::create(['school_id' => $this->s->school_id, 'session_id' => $this->s->id, 'entity' => $entity, 'entity_id' => $id, 'revision' => $rev,
            'old_values' => $old, 'new_values' => $new, 'actor_id' => $this->u->id, 'source' => $this->source, 'reason' => $reason, 'created_at' => now()]);
    }

    private function bump(): void
    {
        $this->s->increment('revision');
    }

    public function attendance(string $studentId, string $status, ?string $note, ?string $reason): Attendance
    {
        if (! in_array($status, SyncService::ATT_STATUS, true)) {
            $this->fail('Status kehadiran tidak dikenal.');
        }
        if (! $this->s->roster()->where('student_id', $studentId)->exists()) {
            $this->fail('Siswa tidak ada pada snapshot roster sesi ini.');
        }
        $reason = $this->needReason($reason);
        return DB::transaction(function () use ($studentId, $status, $note, $reason) {
            $a = Attendance::where('session_id', $this->s->id)->where('student_id', $studentId)->first();
            if (! $a) {
                $a = Attendance::create(['session_id' => $this->s->id, 'student_id' => $studentId, 'status' => 'belum', 'revision' => 0, 'updated_by' => $this->u->id, 'updated_source' => $this->source]);
            }
            SyncService::changeAttendance($a, $status, $note ?: null, $this->u->id, $this->source, $reason);
            $this->bump();
            AuditEvent::log('kehadiran_dikoreksi', $this->s, ['student' => $studentId, 'status' => $status, 'reason' => $reason], $this->u);
            return $a->fresh();
        });
    }

    public function result(int $resultId, array $in, ?string $reason): ClassResult
    {
        $r = ClassResult::where('session_id', $this->s->id)->findOrFail($resultId);
        $reason = $this->needReason($reason);
        $new = [
            'attempts' => max(0, (int) ($in['attempts'] ?? $r->attempts)),
            'completed' => (bool) ($in['completed'] ?? $r->completed),
            'correct' => isset($in['correct']) && $in['correct'] !== '' ? max(0, (int) $in['correct']) : null,
            'total' => isset($in['total']) && $in['total'] !== '' ? max(0, (int) $in['total']) : null,
            'difficulty_note' => isset($in['difficulty_note']) ? mb_substr((string) $in['difficulty_note'], 0, 250) : $r->difficulty_note,
            'needs_repeat' => (bool) ($in['needs_repeat'] ?? $r->needs_repeat),
            'verified' => true,
        ];
        if ($new['correct'] !== null && $new['total'] !== null && $new['correct'] > $new['total']) {
            $this->fail('Jumlah benar tidak boleh melebihi jumlah respons terukur.');
        }
        if (($new['correct'] === null) !== ($new['total'] === null)) {
            $this->fail('Isi jumlah benar dan jumlah respons terukur bersamaan, atau kosongkan keduanya.');
        }
        return DB::transaction(function () use ($r, $new, $reason) {
            $old = $r->only(array_keys($new));
            $r->fill($new + ['source' => 'guru', 'updated_by' => $this->u->id])->revision = $r->revision + 1;
            $r->save();
            $this->rev('result', $r->activity_key, $r->revision, $old, $new, $reason);
            $this->bump();
            AuditEvent::log('hasil_dikoreksi', $this->s, ['result' => $r->id, 'reason' => $reason], $this->u);
            return $r;
        });
    }

    public function note(TeacherNote $n, array $in, ?string $reason): TeacherNote
    {
        if ($n->author_id !== $this->u->id) {
            $this->fail('Catatan hanya dapat diubah penulisnya.', 403);
        }
        $reason = $this->needReason($reason);
        $new = [
            'kind' => in_array($in['kind'] ?? '', ['kendala', 'respons', 'perbaikan_materi', 'refleksi'], true) ? $in['kind'] : $n->kind,
            'body' => mb_substr(trim((string) ($in['body'] ?? $n->body)), 0, 4000),
            'visibility' => in_array($in['visibility'] ?? '', ['pribadi', 'sekolah'], true) ? $in['visibility'] : $n->visibility,
        ];
        if ($new['body'] === '') {
            $this->fail('Isi catatan kosong.');
        }
        return DB::transaction(function () use ($n, $new, $reason) {
            $old = $n->only(array_keys($new));
            $n->update($new + ['revision' => $n->revision + 1, 'updated_source' => $this->source]);
            $this->rev('note', $n->id, $n->revision, $old, $new, $reason);
            $this->bump();
            AuditEvent::log('catatan_dikoreksi', $this->s, ['note' => $n->id, 'reason' => $reason], $this->u);
            return $n;
        });
    }

    public function newNote(array $in): TeacherNote
    {
        $body = trim((string) ($in['body'] ?? ''));
        if ($body === '') {
            $this->fail('Isi catatan kosong.');
        }
        $n = TeacherNote::create(['session_id' => $this->s->id, 'author_id' => $this->u->id,
            'kind' => in_array($in['kind'] ?? '', ['kendala', 'respons', 'perbaikan_materi', 'refleksi'], true) ? $in['kind'] : 'refleksi',
            'body' => mb_substr($body, 0, 4000), 'visibility' => ($in['visibility'] ?? '') === 'sekolah' ? 'sekolah' : 'pribadi', 'updated_source' => $this->source]);
        AuditEvent::log('catatan_ditambah', $this->s, ['note' => $n->id], $this->u);
        return $n;
    }

    public function observation(string $ref, ?int $levelId, ?string $note, ?string $reason): Observation
    {
        $o = Observation::firstOrNew(['session_id' => $this->s->id, 'objective_ref' => $ref]);
        $new = ['rubric_level_id' => $levelId, 'note' => $note ? mb_substr($note, 0, 250) : null];
        if ($o->exists) {
            $reason = $this->needReason($reason);
            $old = $o->only(['rubric_level_id', 'note']);
            $o->fill($new)->revision = $o->revision + 1;
            $o->save();
            $this->rev('observation', $ref, $o->revision, $old, $new, $reason);
        } else {
            $obj = collect($this->s->snapshot['objectives'] ?? [])->firstWhere('ref', $ref);
            $o->fill($new + ['objective_code' => $obj['code'] ?? null, 'objective_text' => $obj['text'] ?? null, 'author_id' => $this->u->id])->save();
            $this->rev('observation', $ref, 1, null, $new, $reason);
        }
        $this->bump();
        AuditEvent::log('observasi_disimpan', $this->s, ['objective' => $ref], $this->u);
        return $o;
    }

    public function cancel(?string $reason): void
    {
        $reason = $this->needReason($reason);
        $old = ['status' => $this->s->status];
        $this->s->update(['status' => 'dibatalkan', 'cancel_reason' => $reason, 'cancelled_by' => $this->u->id]);
        $this->rev('session', $this->s->id, $this->s->revision + 1, $old, ['status' => 'dibatalkan'], $reason);
        $this->bump();
        AuditEvent::log('sesi_dibatalkan', $this->s, ['reason' => $reason, 'source' => $this->source], $this->u);
    }

    public function reviewDuplicate(string $decision, ?string $reason): void
    {
        if (! in_array($decision, ['bukan_duplikat', 'duplikat'], true)) {
            $this->fail('Keputusan tidak dikenal.');
        }
        $reason = $this->needReason($reason);
        $old = ['duplicate_review' => $this->s->duplicate_review];
        $this->s->update(['duplicate_review' => $decision]);
        $this->rev('session', $this->s->id, $this->s->revision + 1, $old, ['duplicate_review' => $decision], $reason);
        $this->bump();
        AuditEvent::log('sesi_ganda_ditinjau', $this->s, ['keputusan' => $decision, 'reason' => $reason], $this->u);
    }

    /** Penyelesaian konflik: pengguna memilih nilai server, nilai perangkat, atau nilai baru. */
    public function resolve(SyncConflict $c, string $choice, ?array $manual, ?string $reason): SyncConflict
    {
        if ($c->session_id !== $this->s->id) {
            $this->fail('Konflik bukan milik sesi ini.', 404);
        }
        if ($c->status !== 'terbuka') {
            $this->fail('Konflik ini sudah diselesaikan oleh '.($c->resolver?->name ?? 'pengguna lain').'.', 409);
        }
        if (! in_array($choice, ['server', 'perangkat', 'manual'], true)) {
            $this->fail('Pilihan penyelesaian tidak dikenal.');
        }
        $reason = trim((string) $reason) ?: ($choice === 'server' ? 'Memakai nilai server' : ($choice === 'perangkat' ? 'Memakai nilai dari IFP' : ''));
        $reason = $this->needReason($reason);
        $value = match ($choice) { 'server' => $c->server_value, 'perangkat' => $c->device_value, default => $manual ?? [] };

        return DB::transaction(function () use ($c, $choice, $value, $reason) {
            if ($choice !== 'server') {
                switch ($c->entity) {
                    case 'attendance':
                        $a = Attendance::where('session_id', $this->s->id)->where('student_id', $c->entity_key)->firstOrFail();
                        $st = (string) ($value['status'] ?? '');
                        if (! in_array($st, SyncService::ATT_STATUS, true)) {
                            $this->fail('Status kehadiran tidak valid.');
                        }
                        SyncService::changeAttendance($a, $st, $value['note'] ?? null, $this->u->id, $this->source, 'Penyelesaian konflik: '.$reason);
                        break;
                    case 'note':
                        $n = TeacherNote::findOrFail($c->entity_key);
                        $old = $n->only(['kind', 'body', 'visibility']);
                        $new = array_intersect_key($value, $old);
                        $n->update($new + ['revision' => $n->revision + 1, 'updated_source' => $this->source]);
                        $this->rev('note', $n->id, $n->revision, $old, $new, 'Penyelesaian konflik: '.$reason);
                        break;
                    case 'result':
                        $r = ClassResult::where('session_id', $this->s->id)->where('activity_key', $c->entity_key)->firstOrFail();
                        $old = $r->only(['attempts', 'completed', 'correct', 'total', 'needs_repeat', 'difficulty_note']);
                        $new = array_intersect_key($value, $old);
                        $r->fill($new + ['source' => 'guru', 'verified' => true, 'updated_by' => $this->u->id])->revision = $r->revision + 1;
                        $r->save();
                        $this->rev('result', $r->activity_key, $r->revision, $old, $new, 'Penyelesaian konflik: '.$reason);
                        break;
                    case 'observation':
                        $o = Observation::where('session_id', $this->s->id)->where('objective_ref', $c->entity_key)->firstOrFail();
                        $old = $o->only(['rubric_level_id', 'note']);
                        $new = array_intersect_key($value, $old);
                        $o->fill($new)->revision = $o->revision + 1;
                        $o->save();
                        $this->rev('observation', $o->objective_ref, $o->revision, $old, $new, 'Penyelesaian konflik: '.$reason);
                        break;
                }
            }
            $c->update(['status' => 'diselesaikan', 'resolution' => $choice, 'resolved_value' => $value, 'resolved_by' => $this->u->id, 'resolved_at' => now(), 'reason' => $reason]);
            $open = SyncConflict::where('session_id', $this->s->id)->where('status', 'terbuka')->count();
            $this->s->update(['sync_state' => $open ? 'konflik' : 'tersinkron']);
            $this->bump();
            AuditEvent::log('konflik_diselesaikan', $this->s, ['conflict' => $c->id, 'pilihan' => $choice, 'reason' => $reason], $this->u);
            return $c->fresh('resolver');
        });
    }
}
