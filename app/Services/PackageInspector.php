<?php

namespace App\Services;

use ZipArchive;

/**
 * Validasi otomatis paket Pluto Media (.pluto) — spesifikasi bagian 6 dan 11.
 * Memeriksa ZIP, skema manifest, checksum, ukuran, jenis berkas, jalur aman (path traversal),
 * rasio kompresi (zip bomb), konten aktif, lisensi/hak aset, dan kompatibilitas Player.
 */
class PackageInspector
{
    public const TEMPLATE_LABELS = [
        'quiz' => 'Kuis', 'dragdrop' => 'Seret-lepas', 'match' => 'Pasangkan', 'sequence' => 'Urutkan', 'label' => 'Label gambar',
        'fraction' => 'Pecahan interaktif', 'simulation' => 'Simulasi', 'collab' => 'Tantangan kelompok',
    ];
    public const COMP_LABELS = ['video' => 'Video', 'audio' => 'Audio', 'tts' => 'Suara Bahasa Indonesia', 'whiteboard' => 'Papan tulis', 'hotspot' => 'Titik sentuh', 'card' => 'Kartu balik'];

    private const ALLOWED_EXT = ['json', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'mp3', 'wav', 'ogg', 'm4a', 'aac', 'mp4', 'webm', 'ogv'];
    private const ACTIVE_EXT = ['html', 'htm', 'js', 'mjs', 'svg', 'php', 'exe', 'apk', 'sh', 'bat', 'swf', 'jar', 'wasm'];
    private const RIGHTS_OK = ['milik_sendiri', 'izin_tertulis', 'lisensi_terbuka', 'domain_publik', 'kutipan_wajar'];

    private array $findings = [];

    private function add(string $level, string $code, string $message, ?string $path = null): void
    {
        $this->findings[] = ['level' => $level, 'code' => $code, 'message' => $message, 'path' => $path];
    }

    /**
     * @return array{passed: bool, findings: array, manifest: ?array, stats: array, checked_at: string}
     */
    public function inspect(string $file, ?string $originalName = null): array
    {
        $this->findings = [];
        $stats = ['page_count' => 0, 'activity_count' => 0, 'video_count' => 0, 'video_seconds' => 0, 'audio_count' => 0, 'interaction_types' => [], 'page_index' => [], 'file_count' => 0, 'size' => @filesize($file) ?: 0];
        $manifest = null;

        $done = function () use (&$manifest, &$stats) {
            $passed = ! collect($this->findings)->contains('level', 'error');
            if ($passed) {
                $this->add('info', 'LULUS', 'Semua pemeriksaan otomatis lulus. Paket siap dipakai di Pluto Kelas.');
            }
            return ['passed' => $passed, 'findings' => $this->findings, 'manifest' => $manifest, 'stats' => $stats, 'checked_at' => now()->toIso8601String()];
        };

        if ($originalName !== null && ! preg_match('/\.pluto$/i', $originalName)) {
            $this->add('error', 'EKSTENSI', 'Berkas harus berekstensi .pluto (paket Pluto Media hasil ekspor Pluto Studio).');
            return $done();
        }
        $maxBytes = config('kelas.package_max_mb') * 1024 * 1024;
        if ($stats['size'] <= 0) {
            $this->add('error', 'KOSONG', 'Berkas kosong atau tidak terbaca.');
            return $done();
        }
        if ($stats['size'] > $maxBytes) {
            $this->add('error', 'UKURAN', 'Ukuran paket melebihi batas '.config('kelas.package_max_mb').' MB.');
            return $done();
        }

        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            $this->add('error', 'ZIP_RUSAK', 'Paket rusak atau bukan berkas ZIP .pluto yang sah. Ekspor ulang dari Pluto Studio.');
            return $done();
        }

        // ---- daftar berkas: jumlah, jalur, jenis, rasio kompresi
        $names = [];
        $totalUncompressed = 0;
        $stats['file_count'] = $zip->numFiles;
        if ($zip->numFiles > 2000) {
            $this->add('error', 'JUMLAH_BERKAS', 'Paket berisi terlalu banyak berkas ('.$zip->numFiles.').');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $name = $st['name'];
            if (str_ends_with($name, '/')) {
                continue;
            }
            if (! self::safePath($name)) {
                $this->add('error', 'JALUR_TIDAK_AMAN', 'Jalur berkas tidak aman (path traversal/karakter terlarang).', $name);
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, self::ACTIVE_EXT, true)) {
                $this->add('error', 'KONTEN_AKTIF', 'Paket berisi konten aktif/berbahaya yang tidak diizinkan (.'.$ext.').', $name);
                continue;
            }
            if (! in_array($ext, self::ALLOWED_EXT, true)) {
                $this->add('error', 'JENIS_BERKAS', 'Jenis berkas tidak diizinkan (.'.$ext.').', $name);
                continue;
            }
            $totalUncompressed += $st['size'];
            if ($st['comp_size'] > 0 && $st['size'] / $st['comp_size'] > 200 && $st['size'] > 5 * 1024 * 1024) {
                $this->add('error', 'RASIO_KOMPRESI', 'Rasio kompresi tidak wajar (indikasi zip bomb).', $name);
            }
            $names[$name] = $st;
        }
        if ($totalUncompressed > $maxBytes * 2) {
            $this->add('error', 'UKURAN_EKSTRAK', 'Ukuran isi paket setelah diekstrak terlalu besar.');
        }

        // ---- manifest
        $raw = $zip->getFromName('manifest.json');
        if ($raw === false) {
            $this->add('error', 'MANIFEST_HILANG', 'manifest.json tidak ditemukan. Paket bukan hasil ekspor Pluto Studio.');
            $zip->close();
            return $done();
        }
        $manifest = json_decode($raw, true);
        if (! is_array($manifest)) {
            $this->add('error', 'MANIFEST_RUSAK', 'manifest.json tidak dapat dibaca (JSON tidak sah).');
            $manifest = null;
            $zip->close();
            return $done();
        }
        if (($manifest['format'] ?? '') !== 'pluto-media') {
            $this->add('error', 'FORMAT', 'Format manifest bukan "pluto-media".');
        }
        foreach (['schema_version', 'media_id', 'package_version', 'title', 'pages', 'assets', 'content_hashes'] as $req) {
            if (! array_key_exists($req, $manifest)) {
                $this->add('error', 'SKEMA', 'Kolom wajib manifest tidak ada: '.$req.'.');
            }
        }
        $major = (int) explode('.', (string) ($manifest['schema_version'] ?? '0'))[0];
        if ($major !== 1) {
            $this->add('error', 'SKEMA_VERSI', 'Versi skema '.($manifest['schema_version'] ?? '?').' belum didukung (didukung: 1.x).');
        }
        $minPlayer = (string) ($manifest['minimum_player_version'] ?? '1.0');
        if (version_compare($minPlayer, '1.0', '>')) {
            $this->add('error', 'PLAYER', 'Paket membutuhkan Pluto Player '.$minPlayer.', lebih baru dari versi Player yang tersedia ('.'1.0'.').');
        }
        if (empty($manifest['pages']) || ! is_array($manifest['pages'])) {
            $this->add('error', 'HALAMAN', 'Paket tidak memiliki halaman.');
        }
        if (! isset($names['license.json'])) {
            $this->add('peringatan', 'LISENSI', 'license.json tidak ada di paket. Lisensi akan ditentukan dari pilihan harga di Marketplace.');
        }
        if (empty($manifest['description'])) {
            $this->add('peringatan', 'DESKRIPSI', 'Manifest tidak berisi deskripsi. Lengkapi deskripsi di formulir katalog.');
        }

        // ---- checksum konten & aset
        $expected = [];
        foreach ((array) ($manifest['content_hashes'] ?? []) as $c) {
            if (isset($c['path'], $c['sha256'])) {
                $expected[$c['path']] = $c['sha256'];
            }
        }
        foreach ((array) ($manifest['assets'] ?? []) as $a) {
            if (isset($a['path'], $a['sha256'])) {
                $expected[$a['path']] = $a['sha256'];
            }
        }
        foreach (array_merge((array) ($manifest['pages'] ?? []), (array) ($manifest['activities'] ?? [])) as $p) {
            if (! isset($expected[$p])) {
                $this->add('error', 'HASH_TIDAK_ADA', 'Checksum tidak tersedia untuk berkas konten.', $p);
            }
        }
        $badHash = 0;
        foreach ($expected as $path => $hash) {
            if (! self::safePath($path)) {
                $this->add('error', 'JALUR_TIDAK_AMAN', 'Manifest merujuk jalur tidak aman.', $path);
                continue;
            }
            if (! isset($names[$path])) {
                $this->add('error', 'BERKAS_HILANG', 'Berkas yang tercantum di manifest tidak ada di paket.', $path);
                continue;
            }
            $stream = $zip->getStream($path);
            if (! $stream) {
                $this->add('error', 'BERKAS_RUSAK', 'Berkas tidak dapat dibaca.', $path);
                continue;
            }
            $ctx = hash_init('sha256');
            hash_update_stream($ctx, $stream);
            fclose($stream);
            if (hash_final($ctx) !== $hash) {
                $badHash++;
                if ($badHash <= 5) {
                    $this->add('error', 'CHECKSUM', 'Checksum tidak cocok: berkas rusak atau telah diubah setelah ekspor.', $path);
                }
            }
        }
        if ($badHash > 5) {
            $this->add('error', 'CHECKSUM', ($badHash - 5).' berkas lain juga memiliki checksum yang tidak cocok.');
        }
        foreach (array_keys($names) as $n) {
            if ($n !== 'manifest.json' && ! isset($expected[$n]) && $n !== 'license.json') {
                $this->add('peringatan', 'BERKAS_LIAR', 'Berkas di paket tidak tercantum di manifest dan akan diabaikan Player.', $n);
            }
        }

        // ---- hak & atribusi aset
        $noSource = [];
        foreach ((array) ($manifest['assets'] ?? []) as $a) {
            $r = $a['rights'] ?? null;
            if (! in_array($r, self::RIGHTS_OK, true)) {
                $noSource[] = $a['path'] ?? '?';
            } elseif (in_array($r, ['lisensi_terbuka', 'izin_tertulis', 'kutipan_wajar'], true) && empty($a['attribution'])) {
                $this->add('peringatan', 'ATRIBUSI', 'Aset berlisensi terbuka/izin/kutipan tanpa atribusi. Tambahkan atribusi di Pluto Studio.', $a['path'] ?? null);
            }
            if (($a['kind'] ?? '') === 'image' && empty($a['alt_text'])) {
                $this->add('peringatan', 'ALT_TEXT', 'Gambar tanpa teks alternatif (aksesibilitas).', $a['path'] ?? null);
            }
            if (($a['kind'] ?? '') === 'video') {
                $stats['video_count']++;
                $stats['video_seconds'] += (int) ($a['duration_seconds'] ?? 0);
            }
            if (($a['kind'] ?? '') === 'audio') {
                $stats['audio_count']++;
            }
        }
        foreach (array_slice($noSource, 0, 5) as $p) {
            $this->add('error', 'ASET_TANPA_SUMBER', 'Aset tanpa status hak/sumber yang jelas ("belum jelas"). Lengkapi hak & atribusi aset di Pluto Studio, lalu ekspor ulang.', $p);
        }
        if (count($noSource) > 5) {
            $this->add('error', 'ASET_TANPA_SUMBER', (count($noSource) - 5).' aset lain juga belum memiliki status hak yang jelas.');
        }

        // ---- isi halaman & aktivitas (untuk info media dan pratinjau)
        $types = [];
        foreach ((array) ($manifest['pages'] ?? []) as $p) {
            if (! isset($names[$p])) {
                continue;
            }
            $pg = json_decode((string) $zip->getFromName($p), true);
            if (! is_array($pg)) {
                $this->add('error', 'HALAMAN_RUSAK', 'Berkas halaman tidak dapat dibaca.', $p);
                continue;
            }
            $acts = [];
            foreach ((array) ($pg['components'] ?? []) as $c) {
                $t = $c['type'] ?? '';
                if ($t === 'activity') {
                    $tpl = $c['props']['template'] ?? null;
                    $acts[] = $tpl;
                    $stats['activity_count']++;
                    if ($tpl && isset(self::TEMPLATE_LABELS[$tpl])) {
                        $types[self::TEMPLATE_LABELS[$tpl]] = true;
                    }
                    $ref = $c['props']['ref'] ?? null;
                    if ($ref && ! isset($names[$ref])) {
                        $this->add('error', 'AKTIVITAS_HILANG', 'Aktivitas dirujuk halaman tetapi berkasnya tidak ada.', $ref);
                    }
                } elseif (isset(self::COMP_LABELS[$t])) {
                    $types[self::COMP_LABELS[$t]] = true;
                }
            }
            $stats['page_index'][] = [
                'id' => $pg['id'] ?? pathinfo($p, PATHINFO_FILENAME),
                'path' => $p,
                'title' => $pg['title'] ?? 'Halaman',
                'kind' => $pg['kind'] ?? 'materi',
                'minutes' => (int) ($pg['duration_minutes'] ?? 0),
                'activities' => array_values(array_filter(array_map(fn ($a) => self::TEMPLATE_LABELS[$a] ?? null, $acts))),
            ];
        }
        $stats['page_count'] = count($stats['page_index']);
        $stats['interaction_types'] = array_keys($types);
        if ($stats['page_count'] && ! $stats['activity_count']) {
            $this->add('peringatan', 'TANPA_AKTIVITAS', 'Paket tidak memiliki aktivitas interaktif. Pembeli tidak dapat mencoba interaksi di pratinjau.');
        }
        $zip->close();

        return $done();
    }

    public static function safePath(string $p): bool
    {
        if ($p === '' || strlen($p) > 300 || str_starts_with($p, '/') || str_contains($p, '\\') || preg_match('/^[a-z]:/i', $p)) {
            return false;
        }
        foreach (explode('/', $p) as $seg) {
            if ($seg === '..' || $seg === '.' || $seg === '') {
                return false;
            }
        }
        return (bool) preg_match('#^[A-Za-z0-9._\-/]+$#', $p);
    }
}
