<?php

namespace Tests;

use App\Models\Classroom;
use App\Models\Device;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Basis uji Pluto Kelas.
 * Database contoh (4 sekolah) di-seed SEKALI ke berkas templat SQLite, lalu disalin untuk tiap uji
 * agar setiap uji mulai dari data yang sama tanpa menunggu seeding ulang.
 */
abstract class TestCase extends BaseTestCase
{
    private static ?string $template = null;
    private string $work = '';

    protected function setUp(): void
    {
        parent::setUp();
        // Opsional: TEST_MYSQL=1 → uji pada database MySQL/MariaDB dari .env (di-seed sekali, tiap uji di-rollback)
        if (getenv('TEST_MYSQL')) {
            config(['database.default' => 'mysql']);
            if (! self::$template) {
                Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
                self::$template = 'mysql';
            }
            DB::beginTransaction();
            return;
        }
        $dir = sys_get_temp_dir();
        if (! self::$template) {
            self::$template = $dir.'/pluto-kelas-template-'.getmypid().'.sqlite';
            touch(self::$template);
            $this->useDb(self::$template);
            Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
            DB::disconnect('sqlite');
        }
        $this->work = $dir.'/pluto-kelas-work-'.getmypid().'.sqlite';
        copy(self::$template, $this->work);
        $this->useDb($this->work);
    }

    private function useDb(string $path): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $path]);
        DB::purge('sqlite');
    }

    protected function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    protected function classroom(int $schoolId, string $name): Classroom
    {
        return Classroom::where('school_id', $schoolId)->where('name', $name)->firstOrFail();
    }

    /** Pasang IFP baru (kode pasang) dan login guru → header API v1. */
    protected function ifp(string $email, ?Device $device = null): array
    {
        $u = $this->user($email);
        if (! $device) {
            $code = 'TST-'.strtoupper(Str::random(5));
            $device = Device::create(['school_id' => $u->school_id, 'name' => 'IFP Uji '.$code, 'location' => 'Ruang uji', 'status' => 'menunggu_pasang',
                'pairing_code' => $code, 'pairing_expires_at' => now()->addDay()]);
            $pair = $this->postJson('/api/v1/devices/pair', ['pairing_code' => $code, 'app_version' => '1.0.0'])->assertOk()->json('data');
            $device->refresh();
            $device->test_secret = $pair['device_secret'];
        }
        $login = $this->postJson('/api/v1/auth/login', ['device_id' => $device->id, 'device_secret' => $device->test_secret, 'email' => $email, 'password' => 'PlutoDemo2026'])
            ->assertOk()->json('data');
        return ['headers' => ['Authorization' => 'Bearer '.$login['token'], 'X-Device-Id' => $device->id, 'Accept' => 'application/json'], 'device' => $device, 'user' => $u];
    }

    /** Susun satu sesi IFP (format sinkron v1.0) untuk kelas yang ditugaskan kepada guru. */
    protected function sessionPayload(User $u, Classroom $c, array $events, array $extra = []): array
    {
        $a = TeacherAssignment::where('user_id', $u->id)->where('classroom_id', $c->id)->whereNotNull('subject_offering_id')->orderBy('id')->firstOrFail();
        $roster = $c->activeStudents()->map(fn ($s) => ['student_id' => $s->id, 'internal_code' => $s->internal_code, 'display_name' => $s->display_name])->values()->all();
        $start = now()->subMinutes(70);
        $seq = 0;
        $ev = [['event_id' => (string) Str::uuid(), 'sequence_no' => ++$seq, 'type' => 'session_started', 'occurred_at' => $start->toIso8601String(), 'payload' => []]];
        foreach ($events as [$type, $payload]) {
            $ev[] = ['event_id' => (string) Str::uuid(), 'sequence_no' => ++$seq, 'type' => $type, 'occurred_at' => $start->copy()->addMinutes($seq)->toIso8601String(), 'payload' => $payload];
        }
        return $extra + [
            'local_session_id' => (string) Str::uuid(), 'lesson_plan_id' => null, 'classroom_id' => $c->id, 'subject_offering_id' => $a->subject_offering_id,
            'media_id' => null, 'media_version' => null, 'status' => 'selesai_lokal', 'started_at' => $start->toIso8601String(),
            'ended_at' => now()->subMinutes(5)->toIso8601String(), 'paused_seconds' => 0, 'device_tz' => 'Asia/Jakarta',
            'snapshot' => ['plan_title' => 'Sesi uji'], 'roster_snapshot' => $roster, 'events' => $ev,
        ];
    }

    protected function batch(array $ifp, array $sessions, ?string $key = null): array
    {
        return ['schema_version' => '1.0', 'device_id' => $ifp['device']->id, 'idempotency_key' => $key ?? (string) Str::uuid(), 'app_version' => '1.0.0',
            'sent_at' => now()->toIso8601String(), 'pending_after' => 0, 'sessions' => $sessions];
    }

    protected function tearDown(): void
    {
        if (getenv('TEST_MYSQL')) {
            DB::rollBack();
            parent::tearDown();
            return;
        }
        DB::disconnect('sqlite');
        parent::tearDown();
        @unlink($this->work);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
    }
}
