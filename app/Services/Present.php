<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRevision;
use App\Models\ClassSession;
use App\Models\Classroom;
use App\Models\LessonPlan;
use App\Models\Revision;
use App\Models\RubricLevel;
use App\Models\SyncConflict;
use App\Models\User;

/** Bentuk JSON untuk dashboard dan API v1. */
class Present
{
    public const STATUS = [
        'direncanakan' => 'Direncanakan', 'berlangsung' => 'Berlangsung', 'dijeda' => 'Dijeda', 'selesai_lokal' => 'Selesai lokal',
        'menunggu_sinkron' => 'Menunggu sinkron', 'tersinkron' => 'Tersinkron', 'dibatalkan' => 'Dibatalkan',
    ];
    public const SYNC = ['tersimpan_lokal' => 'Tersimpan lokal', 'mengirim' => 'Mengirim', 'tersinkron' => 'Tersinkron', 'gagal' => 'Gagal', 'konflik' => 'Konflik'];
    public const ATT = ['hadir' => 'Hadir', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa', 'belum' => 'Belum diisi'];
    public const EVENT = [
        'session_started' => 'Sesi dimulai', 'session_paused' => 'Sesi dijeda', 'session_resumed' => 'Sesi dilanjutkan', 'session_ended' => 'Sesi diakhiri',
        'session_cancelled' => 'Sesi dibatalkan', 'page_viewed' => 'Membuka layar', 'activity_completed' => 'Aktivitas selesai', 'result_recorded' => 'Hasil dicatat guru',
        'results_finalized' => 'Hasil difinalkan', 'attendance_set' => 'Kehadiran diisi', 'attendance_finalized' => 'Kehadiran difinalkan', 'note_saved' => 'Catatan disimpan',
        'observation_set' => 'Observasi rubrik', 'follow_up_saved' => 'Tindak lanjut', 'annotation_saved' => 'Anotasi papan tulis disimpan (lokal)',
    ];
    public const NOTE_KIND = ['kendala' => 'Kendala', 'respons' => 'Respons kelas', 'perbaikan_materi' => 'Materi perlu diperbaiki', 'refleksi' => 'Refleksi'];
    public const FOLLOW = ['ulang_materi' => 'Ulang materi', 'latihan_tambahan' => 'Latihan tambahan', 'diskusi' => 'Diskusi', 'sesi_baru' => 'Rencana sesi baru'];

    public static function labels(): array
    {
        return ['status' => self::STATUS, 'sync' => self::SYNC, 'attendance' => self::ATT, 'event' => self::EVENT, 'note_kind' => self::NOTE_KIND,
            'follow' => self::FOLLOW, 'roles' => User::ROLES, 'templates' => PackageInspector::TEMPLATE_LABELS];
    }

    public static function classroom(Classroom $c, bool $withCounts = false): array
    {
        $c->loadMissing('level', 'program', 'academicYear', 'homeroom');
        $out = [
            'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'level' => $c->level?->code, 'grade' => $c->grade,
            'program' => $c->program ? ['id' => $c->program->id, 'code' => $c->program->code, 'name' => $c->program->name] : null,
            'academic_year' => ['id' => $c->academic_year_id, 'name' => $c->academicYear?->name],
            'homeroom' => $c->homeroom?->name, 'homeroom_teacher_id' => $c->homeroom_teacher_id, 'schedule' => $c->schedule,
            'roster_enabled' => $c->roster_enabled, 'status' => $c->status, 'school_id' => $c->school_id,
        ];
        if ($withCounts) {
            $out['student_count'] = $c->enrollments()->where('status', 'aktif')->whereNull('effective_to')->count();
            $out['teachers'] = $c->assignments()->with('user', 'offering.subject')->current()->get()
                ->map(fn ($a) => ['name' => $a->user?->name, 'role' => $a->role, 'subject' => $a->offering?->subject?->name])->values();
        }
        return $out;
    }

    public static function plan(LessonPlan $p): array
    {
        $p->loadMissing('classroom', 'teacher', 'offering.subject', 'mediaVersion.media', 'objectives');
        return [
            'id' => $p->id, 'title' => $p->title, 'target' => $p->target, 'scheduled_at' => $p->scheduled_at?->toIso8601String(), 'duration_minutes' => $p->duration_minutes,
            'status' => $p->status, 'classroom' => $p->classroom ? ['id' => $p->classroom->id, 'name' => $p->classroom->name, 'level' => $p->classroom->level?->code, 'grade' => $p->classroom->grade] : null,
            'teacher' => ['id' => $p->teacher_id, 'name' => $p->teacher?->name],
            'subject_offering_id' => $p->subject_offering_id, 'subject' => $p->offering?->subject?->name ?? ($p->snapshot['subject'] ?? null),
            'media' => $p->media_uid ? ['media_id' => $p->media_uid, 'version' => $p->media_version, 'title' => $p->mediaVersion?->title ?? ($p->snapshot['media_title'] ?? null),
                'version_id' => $p->media_version_id, 'latest_version' => $p->mediaVersion?->media?->latest?->version, 'size' => $p->mediaVersion?->size] : null,
            'activities' => $p->activities ?? [], 'cross_grade_confirmed' => $p->cross_grade_confirmed,
            'objectives' => $p->objectives->map(fn ($o) => ['id' => $o->id, 'ref' => $o->ref ?? ('g'.$o->id), 'code' => $o->code, 'text' => $o->text, 'source' => $o->source])->values(),
            'copied_from_id' => $p->copied_from_id, 'follow_up_of_session_id' => $p->follow_up_of_session_id,
            'session_count' => $p->sessions()->where('status', '!=', 'dibatalkan')->count(),
        ];
    }

    public static function sessionRow(ClassSession $s): array
    {
        $snap = $s->snapshot ?? [];
        return [
            'id' => $s->id, 'status' => $s->status, 'sync_state' => $s->sync_state,
            'started_at' => $s->started_at?->toIso8601String(), 'ended_at' => $s->ended_at?->toIso8601String(), 'duration_minutes' => $s->durationMinutes(),
            'classroom' => ['id' => $s->classroom_id, 'name' => $snap['classroom_name'] ?? null, 'level' => $snap['level'] ?? null, 'grade' => $snap['grade'] ?? null],
            'teacher' => ['id' => $s->teacher_id, 'name' => $s->teacher?->name ?? ($snap['teacher_name'] ?? null)],
            'subject' => $snap['subject'] ?? null, 'media_title' => $snap['media_title'] ?? null, 'media_version' => $s->media_version,
            'plan_title' => $snap['plan_title'] ?? null, 'device' => $s->device?->name ?? ($snap['device_name'] ?? null),
            'event_count' => $s->event_count, 'clock_warning' => $s->clock_warning, 'duplicate_review' => $s->duplicate_review,
            'open_conflicts' => $s->open_conflicts ?? null, 'synced_at' => $s->synced_at?->toIso8601String(),
        ];
    }

    public static function sessionDetail(ClassSession $s, User $u): array
    {
        $s->loadMissing('classroom', 'teacher', 'device', 'roster', 'attendances', 'results', 'observations', 'notes.author', 'followUps.nextPlan', 'conflicts.resolver', 'events');
        $row = self::sessionRow($s);
        $classroom = $s->classroom;
        $ident = $classroom && Access::canSeeIdentities($u, $classroom);
        $att = $s->attendances->keyBy('student_id');
        $summary = array_fill_keys(array_keys(self::ATT), 0);
        foreach ($s->roster as $r) {
            $summary[$att[$r->student_id]->status ?? 'belum']++;
        }
        $levels = RubricLevel::where('school_id', $s->school_id)->orderBy('sort')->get(['id', 'code', 'name', 'description']);
        $notes = $s->notes->filter(fn ($n) => Access::canSeeNote($u, $n, $s))->values();
        $hiddenNotes = $s->notes->count() - $notes->count();

        $history = [];
        foreach (AttendanceRevision::with('actor')->where('session_id', $s->id)->orderBy('id')->get() as $r) {
            $name = $ident ? ($s->roster->firstWhere('student_id', $r->student_id)?->display_name ?? 'Siswa') : 'Siswa (identitas disembunyikan)';
            $history[] = ['at' => $r->changed_at?->toIso8601String(), 'what' => 'Kehadiran '.$name, 'old' => self::ATT[$r->old_status] ?? $r->old_status, 'new' => self::ATT[$r->new_status] ?? $r->new_status,
                'actor' => $r->actor?->name, 'source' => $r->source, 'reason' => $r->reason];
        }
        foreach (Revision::with('actor')->where('session_id', $s->id)->orderBy('id')->get() as $r) {
            if ($r->entity === 'note') {
                $n = $s->notes->firstWhere('id', $r->entity_id);
                if (! $n || ! Access::canSeeNote($u, $n, $s)) {
                    continue;
                }
            }
            $history[] = ['at' => $r->created_at?->toIso8601String(), 'what' => self::entityLabel($r->entity, $r->entity_id, $s), 'old' => $r->old_values, 'new' => $r->new_values,
                'actor' => $r->actor?->name, 'source' => $r->source, 'reason' => $r->reason, 'revision' => $r->revision];
        }
        usort($history, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));

        return $row + [
            'school_id' => $s->school_id,
            'can_edit' => Access::canEditSession($u, $s),
            'can_see_identities' => $ident,
            'paused_seconds' => $s->paused_seconds, 'device_tz' => $s->device_tz, 'clock_offset_seconds' => $s->clock_offset_seconds,
            'cancel_reason' => $s->cancel_reason, 'lesson_plan_id' => $s->lesson_plan_id, 'revision' => $s->revision,
            'attendance_finalized_at' => $s->attendance_finalized_at?->toIso8601String(), 'results_finalized_at' => $s->results_finalized_at?->toIso8601String(),
            'snapshot' => $s->snapshot,
            'roster_enabled' => (bool) $classroom?->roster_enabled,
            'attendance_summary' => $summary,
            'attendance' => $ident ? $s->roster->map(fn ($r) => [
                'student_id' => $r->student_id, 'name' => $r->display_name, 'code' => $r->internal_code,
                'status' => $att[$r->student_id]->status ?? 'belum', 'note' => $att[$r->student_id]->note ?? null, 'revision' => $att[$r->student_id]->revision ?? 0,
            ])->values() : null,
            'results' => $s->results->map(fn ($r) => [
                'id' => $r->id, 'activity_key' => $r->activity_key, 'title' => $r->activity_title, 'page_title' => $r->page_title, 'template' => $r->template,
                'objective_refs' => $r->objective_refs ?? [], 'attempts' => $r->attempts, 'completed' => $r->completed, 'correct' => $r->correct, 'total' => $r->total,
                'accuracy' => $r->total ? round($r->correct / $r->total * 100) : null, 'difficulty_note' => $r->difficulty_note, 'needs_repeat' => $r->needs_repeat,
                'source' => $r->source, 'verified' => $r->verified, 'revision' => $r->revision,
            ])->values(),
            'observations' => $s->observations->map(fn ($o) => ['id' => $o->id, 'objective_ref' => $o->objective_ref, 'objective_code' => $o->objective_code, 'objective_text' => $o->objective_text,
                'rubric_level_id' => $o->rubric_level_id, 'level' => $levels->firstWhere('id', $o->rubric_level_id)?->name, 'note' => $o->note, 'revision' => $o->revision])->values(),
            'rubric_levels' => $levels,
            'notes' => $notes->map(fn ($n) => ['id' => $n->id, 'kind' => $n->kind, 'body' => $n->body, 'visibility' => $n->visibility, 'author' => $n->author?->name,
                'mine' => $n->author_id === $u->id, 'revision' => $n->revision, 'updated_at' => $n->updated_at?->toIso8601String()])->values(),
            'hidden_notes' => $hiddenNotes,
            'follow_ups' => $s->followUps->map(fn ($f) => self::followUp($f))->values(),
            'events' => $s->events->map(fn ($e) => ['at' => $e->occurred_at?->toIso8601String(), 'type' => $e->type, 'label' => self::EVENT[$e->type] ?? $e->type,
                'seq' => $e->sequence_no, 'detail' => self::eventDetail($e->type, $e->payload ?? [], $ident, $s), 'received_at' => $e->received_at?->toIso8601String(), 'ack' => $e->ack_status])->values(),
            'conflicts' => $s->conflicts->map(fn ($c) => self::conflictFor($c, $ident))->values(),
            'duplicate_of' => $s->duplicate_of_id ? self::sessionRow(ClassSession::with('teacher', 'device')->find($s->duplicate_of_id)) : null,
            'history' => $history,
        ];
    }

    private static function conflictFor(SyncConflict $c, bool $ident): array
    {
        $x = SyncService::presentConflict($c);
        if ($c->entity === 'attendance' && ! $ident) {
            $x['label'] = 'Kehadiran siswa (identitas disembunyikan)';
        }
        return $x;
    }

    private static function entityLabel(string $entity, string $id, ClassSession $s): string
    {
        return match ($entity) {
            'result' => 'Hasil: '.($s->results->firstWhere('activity_key', $id)?->activity_title ?? $id),
            'note' => 'Catatan guru',
            'observation' => 'Observasi '.($s->observations->firstWhere('objective_ref', $id)?->objective_code ?? $id),
            'follow_up' => 'Tindak lanjut',
            'session' => 'Sesi',
            default => $entity,
        };
    }

    private static function eventDetail(string $type, array $p, bool $ident, ClassSession $s): ?string
    {
        return match ($type) {
            'page_viewed' => ($p['page_title'] ?? '').(isset($p['page_no']) ? ' (layar '.$p['page_no'].')' : ''),
            'activity_completed' => trim(($p['title'] ?? $p['template'] ?? 'Aktivitas').(isset($p['total']) && $p['total'] ? ' · '.($p['correct'] ?? 0).'/'.$p['total'].' respons tepat' : '')),
            'result_recorded' => ($p['activity_title'] ?? $p['activity_key'] ?? '').(isset($p['total']) && $p['total'] !== null ? ' · '.($p['correct'] ?? 0).'/'.$p['total'] : ''),
            'attendance_set' => ($ident ? ($s->roster->firstWhere('student_id', $p['student_id'] ?? '')?->display_name ?? 'Siswa') : 'Siswa').': '.(self::ATT[$p['status'] ?? ''] ?? ''),
            'note_saved' => self::NOTE_KIND[$p['kind'] ?? ''] ?? 'Catatan',
            'session_cancelled' => 'Alasan: '.($p['reason'] ?? '-'),
            'follow_up_saved' => self::FOLLOW[$p['action'] ?? ''] ?? null,
            'observation_set' => ($p['objective_code'] ?? $p['objective_ref'] ?? '').' · '.($p['rubric_level_code'] ?? ''),
            default => null,
        };
    }

    public static function followUp($f): array
    {
        $f->loadMissing('nextPlan', 'classroom', 'author', 'session');
        return [
            'id' => $f->id, 'action' => $f->action, 'action_label' => self::FOLLOW[$f->action] ?? $f->action, 'objective_ref' => $f->objective_ref, 'objective_text' => $f->objective_text,
            'description' => $f->description, 'due_on' => $f->due_on?->toDateString(), 'status' => $f->status, 'session_id' => $f->session_id,
            'session_date' => $f->session?->started_at?->toIso8601String(), 'classroom' => $f->classroom?->name, 'author' => $f->author?->name, 'author_id' => $f->author_id,
            'subject' => $f->session?->snapshot['subject'] ?? null, 'media_title' => $f->session?->snapshot['media_title'] ?? null,
            'next_plan' => $f->nextPlan ? ['id' => $f->nextPlan->id, 'title' => $f->nextPlan->title, 'scheduled_at' => $f->nextPlan->scheduled_at?->toIso8601String()] : null,
            'revision' => $f->revision,
        ];
    }

    public static function attendanceStatusCounts(string $sessionId): array
    {
        return Attendance::where('session_id', $sessionId)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->all();
    }
}
