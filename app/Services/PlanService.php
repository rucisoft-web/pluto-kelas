<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\ClassSubject;
use App\Models\Classroom;
use App\Models\FollowUp;
use App\Models\LessonObjective;
use App\Models\LessonPlan;
use App\Models\MediaVersion;
use App\Models\SubjectOffering;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Rencana sesi (KL-PL-01..04, IMP-02, AT-12, AT-13). Dipakai dashboard dan API v1. */
class PlanService
{
    public static function save(User $u, array $in, ?LessonPlan $plan = null): LessonPlan
    {
        $fail = fn (string $m) => throw new HttpException(422, $m);
        if ($plan && $plan->status === 'dipakai') {
            $fail('Rencana yang sudah dipakai dalam sesi tidak dapat diubah. Duplikasi rencana untuk membuat versi baru.');
        }
        $c = Classroom::with('academicYear', 'level')->find($in['classroom_id'] ?? '');
        if (! $c || ($c->school_id !== $u->school_id)) {
            $fail('Kelas tidak ditemukan.');
        }
        // Guru hanya membuat rencana untuk kelas yang ditugaskan (impor materi lintas kelas tidak otomatis membuat sesi kelas lain)
        $teacherId = (int) ($in['teacher_id'] ?? $u->id);
        if ($u->isTeacher()) {
            $teacherId = $u->id;
            if (! Access::isAssigned($u, $c->id, $in['scheduled_at'] ?? null)) {
                Access::deny('membuat rencana untuk kelas yang tidak ditugaskan', ['classroom' => $c->id]);
            }
        } elseif (! $u->isOperator()) {
            Access::deny('membuat rencana sesi');
        } else {
            $teacher = User::where('id', $teacherId)->where('school_id', $c->school_id)->where('role', 'guru')->first();
            if (! $teacher || ! Access::isAssigned($teacher, $c->id, $in['scheduled_at'] ?? null)) {
                $fail('Guru yang dipilih tidak ditugaskan di kelas ini pada tanggal tersebut.');
            }
        }
        $offering = null;
        if (! empty($in['subject_offering_id'])) {
            $offering = SubjectOffering::with('subject', 'program')->find($in['subject_offering_id']);
            if (! $offering) {
                $fail('Mapel tidak ditemukan.');
            }
            if ($err = Catalog::validateOffering($c, $offering)) {
                $fail($err);
            }
        }
        $mv = null;
        if (! empty($in['media_version_id'])) {
            $mv = MediaVersion::with('media')->find($in['media_version_id']);
            if (! $mv || ! MediaLibrary::schoolHasRight($c->school_id, $mv->media_id)) {
                $fail('Pluto Media belum menjadi hak pakai sekolah. Unggah ke Pustaka Media terlebih dahulu.');
            }
            $fit = Catalog::mediaFit($c, $mv);
            if ($fit === 'tidak') {
                $fail('Cakupan media ('.collect($mv->coverage)->map(fn ($x) => $x['jenjang'].' kelas '.$x['grade'])->implode(', ').') tidak mencakup jenjang '.$c->level->code.'. Materi lintas jenjang memerlukan cakupan yang sah dari Pluto Studio.');
            }
            if ($fit === 'lintas_kelas' && empty($in['cross_grade_confirmed'])) {
                $fail('Media ini disusun untuk kelas lain pada jenjang yang sama. Centang "Saya sengaja memakai materi lintas kelas" untuk melanjutkan.');
            }
        }
        $scheduled = $in['scheduled_at'] ?? null;
        if (! $scheduled) {
            $fail('Jadwal wajib diisi.');
        }
        $objectives = array_values(array_filter((array) ($in['objectives'] ?? []), fn ($o) => trim((string) ($o['text'] ?? '')) !== ''));
        if (! $objectives && $mv) {
            $objectives = array_map(fn ($o) => $o + ['source' => 'media'], $mv->objectives ?? []);
        }
        if (! $objectives) {
            $fail('Tetapkan minimal satu tujuan pembelajaran.');
        }
        $activities = array_values(array_map(fn ($a) => array_intersect_key((array) $a, array_flip(['page_uid', 'page_no', 'page_title', 'key', 'label', 'instruction', 'objective_ids'])), (array) ($in['activities'] ?? [])));

        return DB::transaction(function () use ($u, $in, $plan, $c, $offering, $mv, $objectives, $activities, $teacherId, $scheduled) {
            $p = $plan ?? new LessonPlan(['school_id' => $c->school_id, 'created_by' => $u->id]);
            $p->fill([
                'classroom_id' => $c->id, 'teacher_id' => $teacherId, 'subject_offering_id' => $offering?->id, 'curriculum_version_id' => $c->academicYear->curriculum_version_id,
                'media_version_id' => $mv?->id, 'media_uid' => $mv?->media->media_uid, 'media_version' => $mv?->version,
                'title' => mb_substr(trim((string) ($in['title'] ?? '')) ?: ($mv?->title ?? 'Sesi '.$c->name), 0, 250),
                'target' => $in['target'] ?? null, 'scheduled_at' => $scheduled, 'duration_minutes' => max(5, min(600, (int) ($in['duration_minutes'] ?? 70))),
                'activities' => $activities, 'cross_grade_confirmed' => (bool) ($in['cross_grade_confirmed'] ?? false),
                'status' => in_array($in['status'] ?? '', ['draf', 'siap'], true) ? $in['status'] : ($p->status ?? 'siap'),
                'snapshot' => ['subject' => $offering?->subject?->name, 'program' => $offering?->program?->name, 'curriculum' => $c->academicYear->curriculumVersion?->name ?? null,
                    'media_title' => $mv?->title, 'classroom_name' => $c->name, 'level' => $c->level->code, 'grade' => $c->grade],
                'follow_up_of_session_id' => $in['follow_up_of_session_id'] ?? $p->follow_up_of_session_id,
            ])->save();
            LessonObjective::where('lesson_plan_id', $p->id)->delete();
            foreach ($objectives as $i => $o) {
                LessonObjective::create(['lesson_plan_id' => $p->id, 'source' => ($o['source'] ?? (isset($o['ref']) && $mv ? 'media' : 'guru')) === 'media' ? 'media' : 'guru',
                    'ref' => isset($o['ref']) ? substr((string) $o['ref'], 0, 30) : null, 'code' => $o['code'] ?? null, 'text' => mb_substr((string) $o['text'], 0, 1000), 'sort' => $i]);
            }
            if ($offering && ! ClassSubject::where('classroom_id', $c->id)->where('subject_offering_id', $offering->id)->exists()) {
                ClassSubject::create(['classroom_id' => $c->id, 'subject_offering_id' => $offering->id]);
            }
            if (! empty($in['follow_up_id'])) {
                FollowUp::where('id', $in['follow_up_id'])->where('school_id', $c->school_id)->update(['next_lesson_plan_id' => $p->id]);
            }
            AuditEvent::log($plan ? 'rencana_diubah' : 'rencana_dibuat', $p, ['classroom' => $c->id, 'media' => $mv?->media->media_uid, 'version' => $mv?->version], $u);
            return $p->fresh(['objectives']);
        });
    }

    /** KL-PL-03: salin rencana untuk kelas lain tanpa menyalin hasil/kehadiran. */
    public static function duplicate(User $u, LessonPlan $src, string $classroomId, ?string $scheduledAt): LessonPlan
    {
        $src->loadMissing('objectives');
        $p = self::save($u, [
            'classroom_id' => $classroomId, 'teacher_id' => $u->isTeacher() ? $u->id : $src->teacher_id, 'subject_offering_id' => self::matchOffering($src, $classroomId),
            'media_version_id' => $src->media_version_id, 'title' => $src->title, 'target' => $src->target, 'scheduled_at' => $scheduledAt ?? $src->scheduled_at,
            'duration_minutes' => $src->duration_minutes, 'activities' => $src->activities, 'cross_grade_confirmed' => $src->cross_grade_confirmed, 'status' => 'siap',
            'objectives' => $src->objectives->map(fn ($o) => ['ref' => $o->ref, 'code' => $o->code, 'text' => $o->text, 'source' => $o->source])->all(),
        ]);
        $p->update(['copied_from_id' => $src->id]);
        return $p;
    }

    /** Cari penawaran mapel yang setara (mapel sama) untuk kelas tujuan. */
    private static function matchOffering(LessonPlan $src, string $classroomId): ?int
    {
        $src->loadMissing('offering');
        if (! $src->offering) {
            return null;
        }
        $c = Classroom::find($classroomId);
        if (! $c) {
            return null;
        }
        return Catalog::offeringsFor($c)->firstWhere('subject_id', $src->offering->subject_id)?->id;
    }
}
