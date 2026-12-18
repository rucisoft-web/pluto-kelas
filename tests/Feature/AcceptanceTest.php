<?php

namespace Tests\Feature;

use App\Models\ActivityEvent;
use App\Models\Attendance;
use App\Models\AuditEvent;
use App\Models\ClassResult;
use App\Models\ClassSession;
use App\Models\LessonPlan;
use App\Models\Media;
use App\Models\MediaRight;
use App\Models\MediaVersion;
use App\Models\Revision;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\TeacherAssignment;
use App\Models\TeacherNote;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Uji penerimaan sisi server (Spesifikasi Pluto Kelas v1.1, bagian 11 & skenario tambahan).
 * AT-02, AT-07 (tampilan kelas) dan AT-15 sisi perangkat diuji di peramban (lihat PANDUAN bagian uji).
 */
class AcceptanceTest extends TestCase
{
    private const RINA = 'rina.kartika@sdnharapan.sch.id';

    /** AT-01: kelas, guru dan rencana sesi masuk paket offline IFP. */
    public function test_at01_rencana_sesi_masuk_paket_offline(): void
    {
        $ifp = $this->ifp(self::RINA);
        $pkg = $this->getJson('/api/v1/offline-package', $ifp['headers'])->assertOk()->json('data');
        $this->assertNotEmpty($pkg['classrooms']);
        $this->assertNotEmpty($pkg['lesson_plans']);
        $this->assertNotEmpty($pkg['assignments']);
        $this->assertNotEmpty($pkg['permit_until']);
        $ids = collect($pkg['classrooms'])->pluck('id');
        foreach ($pkg['lesson_plans'] as $p) {
            $this->assertTrue($ids->contains($p['classroom']['id']), 'Rencana harus untuk kelas yang ditugaskan');
        }
        $plan = collect($pkg['lesson_plans'])->first(fn ($p) => ! empty($p['media']));
        $this->assertNotNull($plan, 'Ada rencana dengan Pluto Media untuk diunduh');
        $mediaIds = collect($pkg['media'])->pluck('media_id');
        $this->assertTrue($mediaIds->contains($plan['media']['media_id']), 'Media rencana ikut dalam paket unduhan');
    }

    /** AT-03: batch yang sama dikirim dua kali → satu sesi, satu salinan tiap event. */
    public function test_at03_batch_ganda_tidak_menduplikasi(): void
    {
        $ifp = $this->ifp(self::RINA);
        $c = $this->classroom(1, 'Kelas 4A');
        $st = $c->activeStudents()->first();
        $s = $this->sessionPayload($ifp['user'], $c, [
            ['attendance_set', ['student_id' => $st->id, 'status' => 'hadir', 'base_revision' => 0]],
            ['activity_completed', ['activity_id' => 'kuis-1', 'title' => 'Kuis pecahan', 'correct' => 3, 'total' => 4]],
            ['note_saved', ['note_id' => (string) Str::uuid(), 'kind' => 'refleksi', 'body' => 'Kelas antusias.', 'visibility' => 'sekolah', 'base_revision' => 0]],
        ]);
        $body = $this->batch($ifp, [$s]);
        $r1 = $this->postJson('/api/v1/class-sessions/sync', $body, $ifp['headers'])->assertOk()->json();
        $r2 = $this->postJson('/api/v1/class-sessions/sync', $body, $ifp['headers'])->assertOk()->json();

        $this->assertFalse($r1['meta']['replayed']);
        $this->assertTrue($r2['meta']['replayed']);
        $this->assertSame($r1['data']['acks'], $r2['data']['acks']);
        $this->assertSame(1, ClassSession::where('id', $s['local_session_id'])->count());
        $this->assertSame(count($s['events']), ActivityEvent::where('session_id', $s['local_session_id'])->count());
        $this->assertSame(3, (int) ClassResult::where('session_id', $s['local_session_id'])->value('correct'));
    }

    /** AT-04 / AT-15: server sudah menyimpan tetapi ack hilang; IFP mengirim ulang (kunci baru) → event dikenali duplikat. */
    public function test_at04_at15_retry_setelah_ack_hilang_tanpa_duplikasi(): void
    {
        $ifp = $this->ifp(self::RINA);
        $c = $this->classroom(1, 'Kelas 4A');
        $s = $this->sessionPayload($ifp['user'], $c, [
            ['activity_completed', ['activity_id' => 'kuis-2', 'title' => 'Kuis', 'correct' => 2, 'total' => 5]],
        ]);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s]), $ifp['headers'])->assertOk();
        // respons tidak pernah sampai; IFP pulih setelah mati dan mengirim batch baru berisi event yang sama
        $r = $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s]), $ifp['headers'])->assertOk()->json('data');
        $this->assertSame(['duplikat'], collect($r['acks'])->pluck('status')->unique()->values()->all());
        $this->assertSame(count($s['events']), ActivityEvent::where('session_id', $s['local_session_id'])->count());
        $res = ClassResult::where('session_id', $s['local_session_id'])->first();
        $this->assertSame(2, (int) $res->correct, 'Hasil tidak boleh terakumulasi ganda');
        $this->assertSame(1, (int) $res->attempts);
    }

    /** AT-05: kehadiran diubah di dashboard dan di IFP → konflik, kedua nilai tersedia, lalu diselesaikan. */
    public function test_at05_konflik_kehadiran(): void
    {
        $ifp = $this->ifp(self::RINA);
        $c = $this->classroom(1, 'Kelas 4A');
        $st = $c->activeStudents()->first();
        $s = $this->sessionPayload($ifp['user'], $c, [['attendance_set', ['student_id' => $st->id, 'status' => 'hadir', 'base_revision' => 0]]]);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s]), $ifp['headers'])->assertOk();

        // perubahan di dashboard web
        $this->actingAs($ifp['user'])->putJson('/api/sessions/'.$s['local_session_id'].'/attendance',
            ['student_id' => $st->id, 'status' => 'sakit', 'reason' => 'Surat dokter diterima'])->assertOk();
        auth()->logout();

        // IFP (masih revisi 1) mengubah siswa yang sama secara offline
        $ev = ['event_id' => (string) Str::uuid(), 'sequence_no' => 50, 'type' => 'attendance_set', 'occurred_at' => now()->toIso8601String(),
            'payload' => ['student_id' => $st->id, 'status' => 'izin', 'base_revision' => 1]];
        $s2 = $s;
        $s2['events'] = [$ev];
        $r = $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s2]), $ifp['headers'])->assertOk()->json('data');

        $this->assertSame('konflik', $r['acks'][0]['status']);
        $this->assertCount(1, $r['conflicts']);
        $cf = $r['conflicts'][0];
        $this->assertSame('sakit', $cf['server_value']['status'] ?? $cf['server']['status'] ?? null);
        $this->assertSame('izin', $cf['device_value']['status'] ?? $cf['device']['status'] ?? null);
        $this->assertSame('sakit', Attendance::where('session_id', $s['local_session_id'])->where('student_id', $st->id)->value('status'), 'Nilai server tidak ditimpa');
        $this->assertSame('konflik', ClassSession::find($s['local_session_id'])->sync_state);

        // penyelesaian: pilih nilai IFP
        $this->postJson('/api/v1/class-sessions/'.$s['local_session_id'].'/resolve-conflict',
            ['conflict_id' => $cf['id'], 'choice' => 'perangkat', 'reason' => 'Siswa izin, surat menyusul'], $ifp['headers'])->assertOk();
        $this->assertSame('izin', Attendance::where('session_id', $s['local_session_id'])->where('student_id', $st->id)->value('status'));
        $this->assertSame('tersinkron', ClassSession::find($s['local_session_id'])->sync_state);
    }

    /** AT-06 / AT-14: sesi lama tetap merujuk versi media, tujuan dan nama katalog saat pelaksanaan. */
    public function test_at06_at14_snapshot_versi_media_dan_katalog(): void
    {
        $ifp = $this->ifp(self::RINA);
        $c = $this->classroom(1, 'Kelas 4A');
        $media = Media::whereHas('versions', fn ($q) => $q->where('version', '1.0.0'))->whereHas('versions', fn ($q) => $q->where('version', '1.1.0'))->firstOrFail();
        $s = $this->sessionPayload($ifp['user'], $c, [], ['media_id' => $media->media_uid, 'media_version' => '1.0.0']);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s]), $ifp['headers'])->assertOk();
        $sess = ClassSession::findOrFail($s['local_session_id']);
        $subjectName = $sess->snapshot['subject'];
        $this->assertNotEmpty($subjectName);

        // katalog berubah: nama mapel diganti; media versi baru dipakai sesi berikutnya
        $off = SubjectOffering::findOrFail($s['subject_offering_id']);
        Subject::where('id', $off->subject_id)->update(['name' => 'Matematika (nama baru)']);
        $s2 = $this->sessionPayload($ifp['user'], $c, [], ['media_id' => $media->media_uid, 'media_version' => '1.1.0']);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s2]), $ifp['headers'])->assertOk();

        $sess->refresh();
        $this->assertSame('1.0.0', $sess->media_version);
        $this->assertSame(MediaVersion::where('media_id', $media->id)->where('version', '1.0.0')->value('id'), $sess->media_version_id);
        $this->assertSame($subjectName, $sess->snapshot['subject']);
        $this->assertSame('1.1.0', ClassSession::find($s2['local_session_id'])->media_version);

        $detail = $this->actingAs($ifp['user'])->getJson('/api/sessions/'.$sess->id)->assertOk()->json();
        $this->assertSame($subjectName, $detail['snapshot']['subject']);
        $this->assertSame('1.0.0', $detail['snapshot']['media_version']);
    }

    /** AT-07: catatan pribadi guru tidak terlihat oleh kepala sekolah / pengguna lain. */
    public function test_at07_catatan_pribadi_tersembunyi(): void
    {
        $ifp = $this->ifp(self::RINA);
        $c = $this->classroom(1, 'Kelas 4A');
        $priv = (string) Str::uuid();
        $pub = (string) Str::uuid();
        $s = $this->sessionPayload($ifp['user'], $c, [
            ['note_saved', ['note_id' => $priv, 'kind' => 'refleksi', 'body' => 'Catatan pribadi rahasia', 'visibility' => 'pribadi', 'base_revision' => 0]],
            ['note_saved', ['note_id' => $pub, 'kind' => 'kendala', 'body' => 'Proyektor redup', 'visibility' => 'sekolah', 'base_revision' => 0]],
        ]);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s]), $ifp['headers'])->assertOk();

        $own = $this->actingAs($ifp['user'])->getJson('/api/sessions/'.$s['local_session_id'])->assertOk()->getContent();
        $this->assertStringContainsString('Catatan pribadi rahasia', $own);
        $head = $this->actingAs($this->user('hendra.gunawan@sdnharapan.sch.id'))->getJson('/api/sessions/'.$s['local_session_id'])->assertOk()->getContent();
        $this->assertStringNotContainsString('Catatan pribadi rahasia', $head);
        $this->assertStringContainsString('Proyektor redup', $head);
    }

    /** AT-08: guru sekolah lain meminta data kelas, sesi dan laporan → ditolak dan diaudit. */
    public function test_at08_akses_lintas_sekolah_ditolak_dan_diaudit(): void
    {
        $sdSession = ClassSession::where('school_id', 1)->firstOrFail();
        $sdClass = $this->classroom(1, 'Kelas 4A');
        $smpTeacher = User::where('school_id', 2)->where('role', 'guru')->firstOrFail();
        $before = AuditEvent::where('action', 'akses_ditolak')->count();

        $this->actingAs($smpTeacher)->getJson('/api/sessions/'.$sdSession->id)->assertForbidden();
        $this->actingAs($smpTeacher)->getJson('/api/classrooms/'.$sdClass->id)->assertForbidden();
        $this->actingAs($smpTeacher)->getJson('/api/reports/summary?classroom_id='.$sdClass->id)->assertForbidden();
        $this->assertGreaterThanOrEqual($before + 3, AuditEvent::where('action', 'akses_ditolak')->count());

        // lewat API IFP: guru SMP tidak dapat masuk di IFP SD
        $ifp = $this->ifp(self::RINA);
        $this->postJson('/api/v1/auth/login', ['device_id' => $ifp['device']->id, 'device_secret' => $ifp['device']->test_secret,
            'email' => $smpTeacher->email, 'password' => 'PlutoDemo2026'])->assertForbidden();
    }

    /** AT-09 / AT-17: laporan menandai ketidaklengkapan, jumlah dan waktu sinkron terakhir. */
    public function test_at09_at17_indikator_kelengkapan_laporan(): void
    {
        $head = $this->user('hendra.gunawan@sdnharapan.sch.id');
        $r = $this->actingAs($head)->getJson('/api/reports/summary?from='.now()->subDays(30)->toDateString().'&to='.now()->toDateString())->assertOk()->json('completeness');
        $this->assertArrayHasKey('synced_sessions', $r);
        $this->assertNotNull($r['last_device_sync_at']);
        $this->assertGreaterThan(0, $r['devices_stale'], 'Data contoh memiliki IFP yang belum sinkron');
        $this->assertFalse($r['complete']);
        $this->assertNotEmpty($r['warnings']);
        $stale = collect($r['devices'])->firstWhere('stale', true);
        $this->assertArrayHasKey('last_sync_at', $stale);
    }

    /** AT-10: aktivitas kolaboratif hanya tercatat untuk kelas, tanpa skor per siswa. */
    public function test_at10_hasil_hanya_tingkat_kelas(): void
    {
        $this->assertFalse(Schema::hasColumn('class_results', 'student_id'), 'Tabel hasil tidak boleh punya kolom siswa');
        $ifp = $this->ifp(self::RINA);
        $c = $this->classroom(1, 'Kelas 4A');
        $st = $c->activeStudents()->first();
        $s = $this->sessionPayload($ifp['user'], $c, [
            ['activity_completed', ['activity_id' => 'kuis-k', 'title' => 'Kuis kelas', 'correct' => 4, 'total' => 5, 'student_id' => $st->id, 'student_name' => $st->display_name]],
        ]);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s]), $ifp['headers'])->assertOk();
        $ev = ActivityEvent::where('session_id', $s['local_session_id'])->where('type', 'activity_completed')->firstOrFail();
        $this->assertArrayNotHasKey('student_name', $ev->payload, 'Nama siswa dibuang dari payload (minimisasi data)');
        $this->assertSame(1, ClassResult::where('session_id', $s['local_session_id'])->count());
    }

    /** AT-11: koreksi catatan setelah sinkron → revisi dan alasan tercatat, nilai lama terlacak. */
    public function test_at11_koreksi_catatan_dengan_revisi(): void
    {
        $ifp = $this->ifp(self::RINA);
        $c = $this->classroom(1, 'Kelas 4A');
        $nid = (string) Str::uuid();
        $s = $this->sessionPayload($ifp['user'], $c, [['note_saved', ['note_id' => $nid, 'kind' => 'kendala', 'body' => 'Isi lama', 'visibility' => 'sekolah', 'base_revision' => 0]]]);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, [$s]), $ifp['headers'])->assertOk();

        $this->actingAs($ifp['user'])->putJson('/api/sessions/'.$s['local_session_id'].'/notes/'.$nid, ['body' => 'Isi baru'])->assertStatus(422); // alasan wajib
        $this->actingAs($ifp['user'])->putJson('/api/sessions/'.$s['local_session_id'].'/notes/'.$nid, ['body' => 'Isi baru', 'reason' => 'Salah ketik'])->assertOk();

        $this->assertSame('Isi baru', TeacherNote::find($nid)->body);
        $rev = Revision::where('entity', 'note')->where('entity_id', $nid)->latest('id')->firstOrFail();
        $this->assertSame('Salah ketik', $rev->reason);
        $this->assertSame('Isi lama', $rev->old_values['body']);
        // penulis lain tidak boleh mengubah
        $this->actingAs($this->user('hendra.gunawan@sdnharapan.sch.id'))->putJson('/api/sessions/'.$s['local_session_id'].'/notes/'.$nid, ['body' => 'x', 'reason' => 'coba ubah'])->assertForbidden();
    }

    /** AT-12: guru SD kelas 2 memilih materi SMP kelas 8 → ditolak tanpa cakupan lintas jenjang yang sah. */
    public function test_at12_materi_lintas_jenjang_ditolak(): void
    {
        $c2 = $this->classroom(1, 'Kelas 2A');
        $a = TeacherAssignment::where('classroom_id', $c2->id)->whereNotNull('subject_offering_id')->firstOrFail();
        $teacher = User::findOrFail($a->user_id);
        $cov = fn (string $j, int $g) => fn ($v) => collect($v->coverage)->contains(fn ($x) => $x['jenjang'] === $j && (int) $x['grade'] === $g);
        $smp = MediaVersion::all()->first($cov('SMP', 8));
        MediaRight::firstOrCreate(['school_id' => 1, 'media_id' => $smp->media_id], ['source' => 'unggah', 'granted_at' => now()]);

        $body = ['classroom_id' => $c2->id, 'subject_offering_id' => $a->subject_offering_id, 'media_version_id' => $smp->id, 'title' => 'Uji', 'scheduled_at' => now()->addDay()->toDateTimeString(),
            'objectives' => [['text' => 'Tujuan uji']], 'cross_grade_confirmed' => true];
        $res = $this->actingAs($teacher)->postJson('/api/plans', $body)->assertStatus(422);
        $this->assertStringContainsString('lintas jenjang', $res->json('message'));

        // jenjang sama, kelas berbeda → wajib pilihan eksplisit
        $sd3 = MediaVersion::whereIn('media_id', MediaRight::where('school_id', 1)->pluck('media_id'))->get()->first($cov('SD', 3));
        $body['media_version_id'] = $sd3->id;
        $body['cross_grade_confirmed'] = false;
        $this->actingAs($teacher)->postJson('/api/plans', $body)->assertStatus(422);
        $body['cross_grade_confirmed'] = true;
        $this->actingAs($teacher)->postJson('/api/plans', $body)->assertSuccessful();
    }

    /** AT-13: guru SMK memilih mapel kejuruan program lain → ditolak; riwayat sesi lama utuh. */
    public function test_at13_mapel_kejuruan_program_lain_ditolak(): void
    {
        $agus = $this->user('agus.prasetyo@smkkarya.sch.id');
        $tjkt = $this->classroom(4, 'X TJKT 1');
        $before = ClassSession::where('classroom_id', $tjkt->id)->get()->map(fn ($s) => [$s->id, $s->snapshot])->all();
        $other = SubjectOffering::whereNotNull('vocational_program_id')->where('vocational_program_id', '!=', $tjkt->vocational_program_id)->firstOrFail();
        $res = $this->actingAs($agus)->postJson('/api/plans', ['classroom_id' => $tjkt->id, 'subject_offering_id' => $other->id, 'title' => 'Uji', 'scheduled_at' => now()->addDay()->toDateTimeString(),
            'objectives' => [['text' => 'Tujuan']]])->assertStatus(422);
        $this->assertStringContainsString('program keahlian lain', $res->json('message'));
        $this->assertSame($before, ClassSession::where('classroom_id', $tjkt->id)->get()->map(fn ($s) => [$s->id, $s->snapshot])->all());
    }

    /** AT-16: guru B di IFP bersama hanya melihat kelas yang ditugaskan; sesi guru A tidak dapat dibaca. */
    public function test_at16_ifp_bersama_guru_berbeda(): void
    {
        $a = $this->ifp(self::RINA);
        $c = $this->classroom(1, 'Kelas 4A');
        $s = $this->sessionPayload($a['user'], $c, [['note_saved', ['note_id' => (string) Str::uuid(), 'kind' => 'refleksi', 'body' => 'Milik Rina', 'visibility' => 'pribadi', 'base_revision' => 0]]]);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($a, [$s]), $a['headers'])->assertOk();
        $this->postJson('/api/v1/auth/logout', [], $a['headers'])->assertOk();
        $this->getJson('/api/v1/me', $a['headers'])->assertUnauthorized();

        $b = $this->ifp('bambang.sutrisno@sdnharapan.sch.id', $a['device']);
        $pkg = $this->getJson('/api/v1/offline-package', $b['headers'])->assertOk()->json('data');
        $assigned = TeacherAssignment::where('user_id', $b['user']->id)->pluck('classroom_id')->unique();
        foreach ($pkg['classrooms'] as $cl) {
            $this->assertTrue($assigned->contains($cl['id']));
        }
        $this->assertNotContains($c->id, collect($pkg['classrooms'])->pluck('id')->all());
        $this->assertStringNotContainsString('Milik Rina', json_encode($pkg));
        $this->getJson('/api/v1/class-sessions/'.$s['local_session_id'], $b['headers'])->assertForbidden();
        // guru B tidak dapat mengirim sesi untuk kelas guru A
        $bad = $this->sessionPayload($a['user'], $c, []);
        $r = $this->postJson('/api/v1/class-sessions/sync', $this->batch($b, [$bad]), $b['headers'])->assertOk()->json('data');
        $this->assertSame('PENUGASAN_TIDAK_BERLAKU', $r['sessions'][0]['code']);
    }

    /** Batas keamanan sinkron: device_id harus sesuai token, schema dikenal. */
    public function test_sinkron_validasi_perangkat_dan_skema(): void
    {
        $ifp = $this->ifp(self::RINA);
        $body = $this->batch($ifp, []);
        $body['device_id'] = (string) Str::uuid();
        $this->postJson('/api/v1/class-sessions/sync', $body, $ifp['headers'])->assertStatus(422);
        $body = $this->batch($ifp, []);
        $body['schema_version'] = '9.9';
        $this->postJson('/api/v1/class-sessions/sync', $body, $ifp['headers'])->assertStatus(422);
        $this->postJson('/api/v1/class-sessions/sync', $this->batch($ifp, []))->assertUnauthorized();
    }

    /** Rencana yang sudah dipakai sesi tidak dapat diubah (riwayat konsisten). */
    public function test_rencana_dipakai_terkunci(): void
    {
        $p = LessonPlan::where('status', 'dipakai')->whereHas('teacher', fn ($q) => $q->where('email', self::RINA))->firstOrFail();
        $this->actingAs($this->user(self::RINA))->putJson('/api/plans/'.$p->id, ['title' => 'ubah', 'scheduled_at' => now()->toDateTimeString(), 'objectives' => [['text' => 'x']]])->assertStatus(422);
    }
}
