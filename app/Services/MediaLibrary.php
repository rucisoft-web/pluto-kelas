<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Media;
use App\Models\MediaRight;
use App\Models\MediaVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Pustaka Media sekolah: menerima paket .pluto hasil Pluto Studio / unduhan Pluto Marketplace,
 * memverifikasi keutuhan, menyimpan versi, dan mencatat hak pakai sekolah (KL-SY-05, IMP-02).
 * Versi lama tidak pernah ditimpa sehingga sesi lama tetap menunjuk versi asli (KL-PL-04, AT-06).
 */
class MediaLibrary
{
    /**
     * @return array{media: Media, version: MediaVersion, created: bool, findings: array}
     */
    public static function import(string $file, string $originalName, int $schoolId, ?User $by, string $source = 'unggah', ?string $licenseNote = null): array
    {
        $res = (new PackageInspector())->inspect($file, $originalName);
        $errors = array_values(array_filter($res['findings'], fn ($f) => $f['level'] === 'error'));
        if (! $res['passed']) {
            throw new RuntimeException('Paket tidak lolos pemeriksaan: '.($errors[0]['message'] ?? 'tidak valid').(isset($errors[0]['path']) ? ' ('.$errors[0]['path'].')' : ''));
        }
        $m = $res['manifest'];
        $uid = (string) ($m['media_id'] ?? '');
        $ver = (string) ($m['package_version'] ?? '');
        if (! preg_match('/^[A-Za-z0-9._\-]{6,80}$/', $uid) || ! preg_match('/^[0-9A-Za-z.\-]{1,20}$/', $ver)) {
            throw new RuntimeException('media_id atau package_version pada manifest tidak valid.');
        }
        $sha = hash_file('sha256', $file);
        $index = self::pagesIndex($file, $m);

        return DB::transaction(function () use ($m, $uid, $ver, $sha, $file, $index, $schoolId, $by, $source, $licenseNote, $res) {
            $media = Media::firstOrNew(['media_uid' => $uid]);
            $media->fill([
                'title' => $m['title'] ?? 'Tanpa judul', 'jenjang' => $m['jenjang'] ?? null, 'grade' => isset($m['grade']) ? (int) $m['grade'] : null,
                'subject_name' => $m['subject'] ?? null, 'topic' => $m['topic'] ?? null, 'author' => $m['author'] ?? null, 'origin_school' => $m['school'] ?? null,
            ])->save();

            $existing = MediaVersion::where('media_id', $media->id)->where('version', $ver)->first();
            $created = false;
            if ($existing) {
                if ($existing->sha256 !== $sha) {
                    throw new RuntimeException("Versi $ver untuk media ini sudah ada dengan isi berbeda. Naikkan nomor versi di Pluto Studio lalu ekspor ulang.");
                }
                $version = $existing;
            } else {
                $path = 'media/'.$uid.'/'.$ver.'.pluto';
                Storage::disk('local')->put($path, fopen($file, 'r'));
                $version = MediaVersion::create([
                    'media_id' => $media->id, 'version' => $ver, 'title' => $m['title'] ?? $media->title, 'manifest' => json_encode($m, JSON_UNESCAPED_UNICODE),
                    'objectives' => self::objectives($m), 'coverage' => self::coverage($m), 'pages_index' => $index,
                    'page_count' => count($index), 'activity_count' => array_sum(array_map(fn ($p) => count($p['activities']), $index)),
                    'duration_minutes' => $m['duration_minutes'] ?? null, 'size' => filesize($file), 'sha256' => $sha, 'path' => $path,
                    'minimum_player_version' => $m['minimum_player_version'] ?? null, 'uploaded_by' => $by?->id,
                ]);
                $created = true;
            }
            MediaRight::updateOrCreate(['school_id' => $schoolId, 'media_id' => $media->id], [
                'source' => $source, 'license_note' => $licenseNote, 'status' => 'aktif', 'granted_by' => $by?->id,
            ]);
            AuditEvent::log('media_diimpor', $version, ['media_uid' => $uid, 'version' => $ver, 'source' => $source, 'baru' => $created], $by, $schoolId);
            return ['media' => $media, 'version' => $version, 'created' => $created, 'findings' => $res['findings']];
        });
    }

    public static function objectives(array $m): array
    {
        $out = [];
        foreach ((array) ($m['objectives'] ?? []) as $o) {
            $out[] = ['ref' => (string) ($o['id'] ?? count($out) + 1), 'code' => $o['code'] ?? null, 'text' => $o['text'] ?? '', 'indicator' => $o['indicator'] ?? null];
        }
        if (! $out) {
            foreach ((array) ($m['learning_objectives'] ?? []) as $i => $t) {
                $out[] = ['ref' => (string) ($i + 1), 'code' => null, 'text' => (string) $t, 'indicator' => null];
            }
        }
        return $out;
    }

    /** Cakupan media: dari "coverage" bila ada, atau jenjang/kelas/mapel utama. Media bisa berisi lebih dari satu jenjang/kelas/mapel. */
    public static function coverage(array $m): array
    {
        $cov = [];
        foreach ((array) ($m['coverage'] ?? []) as $c) {
            if (! empty($c['jenjang']) && ! empty($c['grade'])) {
                $cov[] = ['jenjang' => $c['jenjang'], 'grade' => (int) $c['grade'], 'subject' => $c['subject'] ?? ($m['subject'] ?? null)];
            }
        }
        foreach ((array) ($m['grades'] ?? []) as $g) {
            $cov[] = ['jenjang' => $m['jenjang'] ?? null, 'grade' => (int) $g, 'subject' => $m['subject'] ?? null];
        }
        if (! $cov && ! empty($m['jenjang']) && ! empty($m['grade'])) {
            $cov[] = ['jenjang' => $m['jenjang'], 'grade' => (int) $m['grade'], 'subject' => $m['subject'] ?? null];
        }
        return array_values(array_unique($cov, SORT_REGULAR));
    }

    /** Indeks halaman & aktivitas: dipakai rencana sesi (aktivitas pilihan) dan laporan (tujuan per aktivitas). */
    public static function pagesIndex(string $file, array $m): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            return [];
        }
        $acts = [];
        foreach ((array) ($m['activities'] ?? []) as $ap) {
            $a = json_decode((string) $zip->getFromName($ap), true) ?: [];
            $acts[$ap] = $a;
        }
        $out = [];
        foreach ((array) ($m['pages'] ?? []) as $i => $p) {
            $pg = json_decode((string) $zip->getFromName($p), true) ?: [];
            $list = [];
            foreach ((array) ($pg['components'] ?? []) as $c) {
                if (($c['type'] ?? '') !== 'activity') {
                    continue;
                }
                $ref = $c['props']['ref'] ?? null;
                $a = $ref ? ($acts[$ref] ?? []) : [];
                $tpl = $a['template'] ?? ($c['props']['template'] ?? null);
                $list[] = [
                    'key' => (string) ($c['id'] ?? ($a['id'] ?? 'act'.count($list))),
                    'ref' => $a['id'] ?? null,
                    'template' => $tpl,
                    'label' => PackageInspector::TEMPLATE_LABELS[$tpl] ?? 'Aktivitas',
                    'instruction' => mb_substr((string) ($a['params']['instruction'] ?? ($c['name'] ?? '')), 0, 160),
                    'objective_ids' => array_values(array_map('strval', (array) (($c['objectives'] ?? []) ?: ($pg['objective_ids'] ?? [])))),
                ];
            }
            $out[] = [
                'uid' => (string) ($pg['uid'] ?? $pg['id'] ?? 'p'.($i + 1)),
                'no' => $i + 1,
                'title' => $pg['title'] ?? 'Layar '.($i + 1),
                'kind' => $pg['kind'] ?? 'materi',
                'minutes' => (int) ($pg['duration_minutes'] ?? 0),
                'objective_ids' => array_values(array_map('strval', (array) ($pg['objective_ids'] ?? []))),
                'activities' => $list,
            ];
        }
        $zip->close();
        return $out;
    }

    /** Media yang boleh dipakai sekolah (hak aktif dan belum kedaluwarsa). */
    public static function rightsQuery(int $schoolId)
    {
        return MediaRight::where('school_id', $schoolId)->where('status', 'aktif')
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', now()->toDateString()));
    }

    public static function schoolHasRight(int $schoolId, int $mediaId): bool
    {
        return self::rightsQuery($schoolId)->where('media_id', $mediaId)->exists();
    }
}
