<?php

use App\Models\ApiToken;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

// Untuk cPanel: cron menjalankan "php artisan schedule:run" tiap menit.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=1')->everyMinute()->withoutOverlapping();
// Bersihkan token IFP yang sudah kedaluwarsa > 30 hari dan kode pasang yang habis masa berlakunya.
Schedule::call(function () {
    ApiToken::where('expires_at', '<', now()->subDays(30))->delete();
    Device::where('status', 'menunggu_pasang')->where('pairing_expires_at', '<', now())->update(['pairing_code' => null]);
})->daily();

// php artisan pluto:admin admin@rucisoft.id "Nama Admin"
Artisan::command('pluto:admin {email} {name?}', function (string $email, ?string $name = null) {
    $password = $this->secret('Kata sandi baru (min. 8 karakter)');
    if (! $password || strlen($password) < 8) {
        $this->error('Kata sandi minimal 8 karakter.');
        return 1;
    }
    if ($password !== $this->secret('Ulangi kata sandi')) {
        $this->error('Kata sandi tidak sama.');
        return 1;
    }
    if (! \App\Models\EducationLevel::exists()) {
        $this->call('db:seed', ['--class' => 'TaxonomySeeder', '--force' => true]);
        $this->info('Katalog jenjang, kelas, kurikulum, dan mapel awal sudah diisi.');
    }
    $user = User::firstOrNew(['email' => strtolower($email)]);
    $user->name = $name ?: ($user->name ?: 'Admin Pluto Kelas');
    $user->password = Hash::make($password);
    $user->status = 'aktif';
    $user->role = 'admin_platform';
    $user->school_id = null;
    $user->save();
    $this->info(($user->wasRecentlyCreated ? 'Admin dibuat: ' : 'Admin diperbarui: ').$user->email);
    return 0;
})->purpose('Buat atau perbarui akun admin platform Pluto Kelas');

// php artisan kelas:katalog-sinkron  — selaraskan mapel dengan paket pluto/katalog (aman diulang)
Artisan::command('kelas:katalog-sinkron {--versi=KM-2025}', function () {
    $k = app(\Pluto\Katalog\Katalog::class);
    $this->info('Katalog pluto/katalog versi data '.$k->versiData().' → kurikulum '.$this->option('versi'));
    $r = app(\App\Services\KatalogSync::class)->run($this->option('versi'));
    $this->line("Mapel pusat: {$r['mapel']}, penawaran aktif: {$r['penawaran']}, dinonaktifkan: {$r['nonaktif']}");
    foreach ($r['ganti_kode'] as $g) {
        $this->line("Kode diganti: $g");
    }
    return 0;
})->purpose('Selaraskan katalog mapel dengan struktur kurikulum resmi (paket pluto/katalog)');
