<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema Pluto Kelas (versi rancangan 1.1).
 * Seluruh entitas operasional memakai school_id (IMP-01). Entitas lintas perangkat memakai UUID.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Sekolah & katalog (Lampiran A) ──────────────────────────────
        Schema::create('schools', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16)->unique();
            $t->string('name');
            $t->string('npsn', 20)->nullable();
            $t->string('jenjang', 8); // SD | SMP | SMA | SMK
            $t->string('address')->nullable();
            $t->string('city', 80)->nullable();
            $t->string('timezone', 40)->default('Asia/Jakarta');
            $t->unsignedSmallInteger('retention_years')->default(5);
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        Schema::create('education_levels', function (Blueprint $t) {
            $t->id();
            $t->string('code', 8)->unique();
            $t->string('name', 80);
            $t->unsignedTinyInteger('grade_min');
            $t->unsignedTinyInteger('grade_max');
            $t->unsignedTinyInteger('sort')->default(0);
        });

        Schema::create('grades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('education_level_id')->constrained();
            $t->unsignedTinyInteger('number');
            $t->string('name', 40);
            $t->boolean('four_year_only')->default(false); // kelas 13 SMK
            $t->unique(['education_level_id', 'number']);
        });

        Schema::create('curricula', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 120);
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        Schema::create('curriculum_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('curriculum_id')->constrained('curricula');
            $t->string('code', 30)->unique();
            $t->string('name', 120);
            $t->date('effective_from')->nullable();
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        Schema::create('vocational_programs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id')->nullable()->index();
            $t->string('code', 30);
            $t->string('name', 150);
            $t->string('field', 150)->nullable(); // bidang keahlian
            $t->unsignedTinyInteger('duration_years')->default(3);
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        Schema::create('school_programs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('vocational_program_id')->constrained();
            $t->boolean('four_year')->default(false);
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
            $t->unique(['school_id', 'vocational_program_id']);
        });

        Schema::create('subjects', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id')->nullable()->index(); // null = katalog pusat; isi = mapel lokal sekolah
            $t->string('code', 30);
            $t->string('name', 150);
            $t->string('group', 20)->default('umum'); // umum | pilihan | kejuruan | muatan_lokal
            $t->string('status', 20)->default('aktif');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('subject_offerings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subject_id')->constrained();
            $t->foreignId('education_level_id')->constrained();
            $t->unsignedTinyInteger('grade');
            $t->foreignId('curriculum_version_id')->constrained();
            $t->unsignedBigInteger('vocational_program_id')->nullable()->index();
            $t->boolean('is_elective')->default(false);
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
            $t->index(['education_level_id', 'grade', 'curriculum_version_id'], 'so_level_grade_cv');
        });

        Schema::create('school_subject_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('subject_offering_id')->constrained();
            $t->boolean('active')->default(true);
            $t->unsignedBigInteger('changed_by')->nullable();
            $t->timestamps();
            $t->unique(['school_id', 'subject_offering_id']);
        });

        Schema::create('academic_years', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->string('name', 40); // 2026/2027
            $t->date('starts_on');
            $t->date('ends_on');
            $t->foreignId('curriculum_version_id')->constrained();
            $t->boolean('is_active')->default(false);
            $t->timestamps();
            $t->unique(['school_id', 'name']);
        });

        Schema::create('rubric_levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->string('code', 10);
            $t->string('name', 80);
            $t->string('description')->nullable();
            $t->unsignedTinyInteger('sort')->default(0);
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        // ── Kelas, siswa, penugasan (KL-MD) ─────────────────────────────
        Schema::create('classrooms', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('academic_year_id')->constrained();
            $t->foreignId('education_level_id')->constrained();
            $t->unsignedTinyInteger('grade');
            $t->unsignedBigInteger('vocational_program_id')->nullable();
            $t->string('code', 30);
            $t->string('name', 80);
            $t->unsignedBigInteger('homeroom_teacher_id')->nullable();
            $t->string('schedule')->nullable();
            $t->boolean('roster_enabled')->default(true);
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
            $t->unique(['school_id', 'academic_year_id', 'code']);
        });

        Schema::create('class_subjects', function (Blueprint $t) {
            $t->id();
            $t->uuid('classroom_id')->index();
            $t->foreignId('subject_offering_id')->constrained();
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
            $t->unique(['classroom_id', 'subject_offering_id']);
        });

        Schema::create('students', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('school_id')->constrained();
            $t->string('internal_code', 30); // ID internal/NIS sekolah
            $t->string('display_name', 120);
            $t->string('status', 20)->default('aktif'); // aktif | pindah | lulus | nonaktif
            $t->timestamps();
            $t->unique(['school_id', 'internal_code']);
        });

        Schema::create('enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->uuid('student_id')->index();
            $t->uuid('classroom_id')->index();
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->string('status', 20)->default('aktif'); // aktif | keluar
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('teacher_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->uuid('classroom_id')->index();
            $t->unsignedBigInteger('subject_offering_id')->nullable();
            $t->string('role', 20)->default('pengampu'); // pengampu | wali | pengganti
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->unsignedBigInteger('delegated_by')->nullable();
            $t->unsignedBigInteger('delegated_from_user_id')->nullable();
            $t->string('reason')->nullable();
            $t->string('status', 20)->default('aktif'); // aktif | berakhir | dicabut
            $t->timestamps();
        });

        // ── Pustaka Media ───────────────────────────────────────────────
        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->string('media_uid', 80)->unique(); // plm-uuid dari manifest Studio
            $t->string('title');
            $t->string('jenjang', 8)->nullable();
            $t->unsignedTinyInteger('grade')->nullable();
            $t->string('subject_name', 150)->nullable();
            $t->string('topic')->nullable();
            $t->string('author', 150)->nullable();
            $t->string('origin_school', 150)->nullable();
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        Schema::create('media_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('media_id')->constrained('media');
            $t->string('version', 20);
            $t->string('title');
            $t->longText('manifest');
            $t->json('objectives')->nullable();
            $t->json('coverage')->nullable(); // [{jenjang, grade, subject}]
            $t->json('pages_index')->nullable(); // [{uid,title,kind,objective_ids,activities:[...]}]
            $t->unsignedSmallInteger('page_count')->default(0);
            $t->unsignedSmallInteger('activity_count')->default(0);
            $t->unsignedSmallInteger('duration_minutes')->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->string('sha256', 64);
            $t->string('path');
            $t->string('minimum_player_version', 10)->nullable();
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->timestamps();
            $t->unique(['media_id', 'version']);
        });

        Schema::create('media_rights', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('media_id')->constrained('media');
            $t->string('source', 20)->default('unggah'); // unggah | marketplace | studio | contoh
            $t->string('license_note')->nullable();
            $t->date('expires_on')->nullable();
            $t->string('status', 20)->default('aktif');
            $t->unsignedBigInteger('granted_by')->nullable();
            $t->timestamps();
            $t->unique(['school_id', 'media_id']);
        });

        // ── Rencana sesi (KL-PL) ────────────────────────────────────────
        Schema::create('lesson_plans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('school_id')->constrained();
            $t->uuid('classroom_id')->index();
            $t->foreignId('teacher_id')->constrained('users');
            $t->unsignedBigInteger('subject_offering_id')->nullable();
            $t->unsignedBigInteger('curriculum_version_id')->nullable();
            $t->unsignedBigInteger('media_version_id')->nullable();
            $t->string('media_uid', 80)->nullable();
            $t->string('media_version', 20)->nullable();
            $t->string('title');
            $t->text('target')->nullable();
            $t->dateTime('scheduled_at');
            $t->unsignedSmallInteger('duration_minutes')->default(70);
            $t->json('activities')->nullable();
            $t->boolean('cross_grade_confirmed')->default(false);
            $t->string('status', 20)->default('siap'); // draf | siap | dipakai | batal
            $t->uuid('copied_from_id')->nullable();
            $t->uuid('follow_up_of_session_id')->nullable();
            $t->json('snapshot')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'scheduled_at']);
        });

        Schema::create('lesson_objectives', function (Blueprint $t) {
            $t->id();
            $t->uuid('lesson_plan_id')->index();
            $t->string('source', 10)->default('media'); // media | guru
            $t->string('ref', 30)->nullable(); // id tujuan pada manifest media
            $t->string('code', 30)->nullable();
            $t->text('text');
            $t->unsignedTinyInteger('sort')->default(0);
        });

        // ── Perangkat IFP & token API ───────────────────────────────────
        Schema::create('devices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('school_id')->constrained();
            $t->string('name', 80);
            $t->string('location', 120)->nullable();
            $t->string('pairing_code', 12)->nullable()->unique();
            $t->timestamp('pairing_expires_at')->nullable();
            $t->string('secret_hash', 64)->nullable();
            $t->string('status', 20)->default('menunggu_pasang'); // menunggu_pasang | aktif | dicabut
            $t->string('app_version', 20)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('last_sync_at')->nullable();
            $t->json('last_storage')->nullable();
            $t->unsignedInteger('pending_reported')->default(0); // jumlah item antrean yang dilaporkan IFP
            $t->unsignedBigInteger('registered_by')->nullable();
            $t->timestamps();
        });

        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->uuid('device_id')->index();
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });

        // ── Sesi kelas (KL-SE) ──────────────────────────────────────────
        Schema::create('class_sessions', function (Blueprint $t) {
            $t->uuid('id')->primary(); // local_session_id dari IFP
            $t->foreignId('school_id')->constrained();
            $t->uuid('lesson_plan_id')->nullable()->index();
            $t->uuid('classroom_id')->index();
            $t->foreignId('teacher_id')->constrained('users');
            $t->unsignedBigInteger('subject_offering_id')->nullable();
            $t->uuid('device_id')->nullable()->index();
            $t->unsignedBigInteger('media_version_id')->nullable();
            $t->string('media_uid', 80)->nullable();
            $t->string('media_version', 20)->nullable();
            // direncanakan | berlangsung | dijeda | selesai_lokal | menunggu_sinkron | tersinkron | dibatalkan
            $t->string('status', 20)->default('berlangsung');
            // tersimpan_lokal | mengirim | tersinkron | gagal | konflik
            $t->string('sync_state', 20)->default('tersinkron');
            $t->dateTime('started_at')->nullable();
            $t->dateTime('ended_at')->nullable();
            $t->unsignedInteger('paused_seconds')->default(0);
            $t->string('device_tz', 40)->nullable();
            $t->boolean('clock_warning')->default(false);
            $t->integer('clock_offset_seconds')->nullable();
            $t->json('snapshot')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->unsignedBigInteger('cancelled_by')->nullable();
            $t->timestamp('attendance_finalized_at')->nullable();
            $t->timestamp('results_finalized_at')->nullable();
            $t->unsignedInteger('last_sequence_no')->default(0);
            $t->unsignedInteger('event_count')->default(0);
            $t->timestamp('received_at')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->uuid('duplicate_of_id')->nullable();
            $t->string('duplicate_review', 20)->nullable(); // perlu_tinjau | bukan_duplikat | duplikat
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->index(['school_id', 'started_at']);
        });

        Schema::create('session_rosters', function (Blueprint $t) {
            $t->id();
            $t->uuid('session_id')->index();
            $t->uuid('student_id');
            $t->string('internal_code', 30)->nullable();
            $t->string('display_name', 120);
            $t->unique(['session_id', 'student_id']);
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->uuid('session_id')->index();
            $t->uuid('student_id');
            $t->string('status', 12)->default('belum'); // hadir | izin | sakit | alpa | belum
            $t->string('note')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->string('updated_source', 10)->default('ifp'); // ifp | web
            $t->dateTime('device_updated_at')->nullable();
            $t->timestamps();
            $t->unique(['session_id', 'student_id']);
        });

        Schema::create('attendance_revisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('attendance_id')->index();
            $t->uuid('session_id')->index();
            $t->uuid('student_id');
            $t->string('old_status', 12)->nullable();
            $t->string('old_note')->nullable();
            $t->string('new_status', 12);
            $t->string('new_note')->nullable();
            $t->unsignedInteger('revision');
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('source', 10);
            $t->string('reason')->nullable();
            $t->dateTime('changed_at');
        });

        Schema::create('activity_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('event_id');
            $t->uuid('device_id');
            $t->uuid('session_id')->index();
            $t->unsignedInteger('sequence_no')->default(0);
            $t->string('type', 40);
            $t->string('activity_id', 80)->nullable();
            $t->string('objective_ref', 30)->nullable();
            $t->string('page_uid', 80)->nullable();
            $t->json('payload')->nullable();
            $t->dateTime('occurred_at');
            $t->string('device_tz', 40)->nullable();
            $t->timestamp('received_at');
            $t->string('schema_version', 10);
            $t->unsignedBigInteger('sync_batch_id')->nullable();
            $t->string('ack_status', 12)->default('diterima'); // diterima | konflik
            $t->unique(['device_id', 'event_id']);
        });

        Schema::create('class_results', function (Blueprint $t) {
            $t->id();
            $t->uuid('session_id')->index();
            $t->string('activity_key', 80);
            $t->string('activity_title')->nullable();
            $t->string('page_title')->nullable();
            $t->string('template', 30)->nullable();
            $t->json('objective_refs')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->boolean('completed')->default(false);
            $t->unsignedInteger('correct')->nullable();
            $t->unsignedInteger('total')->nullable(); // jumlah respons terukur (penyebut)
            $t->string('difficulty_note')->nullable();
            $t->boolean('needs_repeat')->default(false);
            $t->string('source', 10)->default('otomatis'); // otomatis | guru
            $t->boolean('verified')->default(false);
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['session_id', 'activity_key']);
        });

        Schema::create('observations', function (Blueprint $t) {
            $t->id();
            $t->uuid('session_id')->index();
            $t->string('objective_ref', 30);
            $t->string('objective_code', 30)->nullable();
            $t->text('objective_text')->nullable();
            $t->unsignedBigInteger('rubric_level_id')->nullable();
            $t->string('note')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('author_id')->nullable();
            $t->timestamps();
            $t->unique(['session_id', 'objective_ref']);
        });

        Schema::create('teacher_notes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('session_id')->index();
            $t->foreignId('author_id')->constrained('users');
            $t->string('kind', 20)->default('refleksi'); // kendala | respons | perbaikan_materi | refleksi
            $t->text('body');
            $t->string('visibility', 10)->default('pribadi'); // pribadi | sekolah
            $t->unsignedInteger('revision')->default(1);
            $t->string('updated_source', 10)->default('ifp');
            $t->timestamps();
        });

        Schema::create('follow_ups', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('school_id')->constrained();
            $t->uuid('session_id')->index();
            $t->uuid('classroom_id')->index();
            $t->foreignId('author_id')->constrained('users');
            $t->string('action', 20); // ulang_materi | latihan_tambahan | diskusi | sesi_baru
            $t->string('objective_ref', 30)->nullable();
            $t->text('objective_text')->nullable();
            $t->text('description')->nullable();
            $t->date('due_on')->nullable();
            $t->string('status', 12)->default('terbuka'); // terbuka | selesai | batal
            $t->uuid('next_lesson_plan_id')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });

        Schema::create('revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->uuid('session_id')->nullable()->index();
            $t->string('entity', 20); // session | result | note | observation | follow_up
            $t->string('entity_id', 80);
            $t->unsignedInteger('revision');
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('source', 10)->default('web');
            $t->string('reason')->nullable();
            $t->timestamp('created_at');
            $t->index(['entity', 'entity_id']);
        });

        // ── Sinkronisasi & audit (KL-SY) ────────────────────────────────
        Schema::create('sync_batches', function (Blueprint $t) {
            $t->id();
            $t->string('idempotency_key', 80)->unique();
            $t->unsignedBigInteger('school_id')->nullable()->index();
            $t->uuid('device_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('schema_version', 10)->nullable();
            $t->unsignedInteger('sessions_count')->default(0);
            $t->unsignedInteger('events_count')->default(0);
            $t->unsignedInteger('accepted_count')->default(0);
            $t->unsignedInteger('rejected_count')->default(0);
            $t->unsignedInteger('conflict_count')->default(0);
            $t->string('status', 12)->default('selesai'); // selesai | ditolak
            $t->longText('response')->nullable();
            $t->dateTime('device_time')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('received_at');
        });

        Schema::create('sync_conflicts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->uuid('session_id')->index();
            $t->string('entity', 20); // attendance | note | result | observation
            $t->string('entity_key', 80);
            $t->string('label')->nullable();
            $t->json('server_value')->nullable();
            $t->string('server_source')->nullable();
            $t->json('device_value')->nullable();
            $t->string('device_source')->nullable();
            $t->uuid('device_event_id')->nullable();
            $t->string('status', 14)->default('terbuka'); // terbuka | diselesaikan
            $t->string('resolution', 12)->nullable(); // server | perangkat | manual
            $t->json('resolved_value')->nullable();
            $t->unsignedBigInteger('resolved_by')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->string('reason')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id')->nullable()->index();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('action', 50)->index();
            $t->string('subject_type', 40)->nullable();
            $t->string('subject_id', 80)->nullable();
            $t->json('data')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'sync_conflicts', 'sync_batches', 'revisions', 'follow_ups', 'teacher_notes', 'observations', 'class_results',
            'activity_events', 'attendance_revisions', 'attendances', 'session_rosters', 'class_sessions', 'api_tokens', 'devices',
            'lesson_objectives', 'lesson_plans', 'media_rights', 'media_versions', 'media', 'teacher_assignments', 'enrollments', 'students',
            'class_subjects', 'classrooms', 'rubric_levels', 'academic_years', 'school_subject_settings', 'subject_offerings', 'subjects',
            'school_programs', 'vocational_programs', 'curriculum_versions', 'curricula', 'grades', 'education_levels', 'schools'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
