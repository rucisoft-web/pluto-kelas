<?php

namespace Pluto\Katalog;

use InvalidArgumentException;

/**
 * Katalog bersama ekosistem Pluto (data/katalog.json).
 * Tanpa ketergantungan Laravel: dapat dipakai di Hub, Studio, Kelas, Marketplace, dan Bimbel.
 */
final class Katalog
{
    private static ?self $default = null;

    /** @var array<string, mixed> */
    private array $data;

    /** @var array<string, array<string, mixed>> */
    private array $mapelByKode = [];

    public function __construct(?string $path = null)
    {
        $path ??= dirname(__DIR__).'/data/katalog.json';
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new InvalidArgumentException("Berkas katalog tidak ditemukan: $path");
        }
        $this->data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($this->data['format'] ?? null) !== 'pluto-katalog') {
            throw new InvalidArgumentException('Format katalog tidak dikenal.');
        }
        foreach ($this->data['mapel'] as $m) {
            $this->mapelByKode[$m['kode']] = $m;
        }
    }

    public static function default(): self
    {
        return self::$default ??= new self();
    }

    public function versiData(): string
    {
        return $this->data['versi_data'];
    }

    /** @return array<string, string> */
    public function kurikulum(): array
    {
        return $this->data['kurikulum'];
    }

    /** @return list<array<string, mixed>> */
    public function versiKurikulum(): array
    {
        return $this->data['versi_kurikulum'];
    }

    /** @return list<array<string, mixed>> */
    public function jenjang(): array
    {
        return $this->data['jenjang'];
    }

    /** @return list<array<string, mixed>> */
    public function kelas(?string $jenjang = null): array
    {
        return array_values(array_filter($this->data['kelas'], fn ($k) => $jenjang === null || $k['jenjang'] === $jenjang));
    }

    /** Fase Kurikulum Merdeka untuk nomor kelas (1-13), misalnya 5 => "C". */
    public function fase(int $kelas): ?string
    {
        foreach ($this->data['kelas'] as $k) {
            if ($k['kelas'] === $kelas) {
                return $k['fase'];
            }
        }
        return null;
    }

    /** @return list<array<string, mixed>> */
    public function mapel(): array
    {
        return $this->data['mapel'];
    }

    /** Mapel menurut kode; kode lama (alias) ikut dikenali. */
    public function mapelKode(string $kode): ?array
    {
        return $this->mapelByKode[$this->kodeBaku($kode)] ?? null;
    }

    /** Ubah kode lama aplikasi Pluto ke kode katalog, misalnya PAI => AGAMA. */
    public function kodeBaku(string $kode): string
    {
        $kode = strtoupper(trim($kode));
        return $this->data['alias'][$kode] ?? $kode;
    }

    /** @return array<string, string> */
    public function alias(): array
    {
        return $this->data['alias'];
    }

    /**
     * Mapel yang ditawarkan untuk satu kelas.
     *
     * @param  int|null  $programTahun  Khusus SMK kelas XII-XIII: 3 atau 4. Null = semua baris.
     * @param  string|null  $status  wajib | pilihan | muatan_lokal; null = semua.
     * @return list<array<string, mixed>> baris penawaran ditambah 'nama' dan 'kelompok' mapel
     */
    public function penawaran(string $jenjang, int $kelas, ?int $programTahun = null, ?string $status = null, string $versi = 'KM-2025'): array
    {
        $rows = [];
        foreach ($this->data['penawaran'] as $p) {
            if ($p['jenjang'] !== $jenjang || $p['kelas'] !== $kelas || $p['versi_kurikulum'] !== $versi) {
                continue;
            }
            if ($programTahun !== null && isset($p['program_tahun']) && $p['program_tahun'] !== $programTahun) {
                continue;
            }
            if ($status !== null && $p['status'] !== $status) {
                continue;
            }
            $m = $this->mapelByKode[$p['mapel']];
            $rows[] = $p + ['nama' => $m['nama'], 'kelompok' => $m['kelompok'], 'jp_total' => $p['jp_intrakurikuler'] + $p['jp_kokurikuler']];
        }
        return $rows;
    }

    /** Apakah mapel ditawarkan di jenjang/kelas tersebut (kode lama ikut dikenali). */
    public function ditawarkan(string $kodeMapel, string $jenjang, int $kelas, ?int $programTahun = null): bool
    {
        $kode = $this->kodeBaku($kodeMapel);
        foreach ($this->penawaran($jenjang, $kelas, $programTahun) as $p) {
            if ($p['mapel'] === $kode) {
                return true;
            }
        }
        return false;
    }

    /** @return list<array<string, mixed>> */
    public function programSmk(): array
    {
        return $this->data['program_smk'];
    }

    /** @return array<string, string> */
    public function aturan(): array
    {
        return $this->data['aturan'];
    }

    /** @return list<array<string, string>> */
    public function sumber(): array
    {
        return $this->data['sumber'];
    }

    /** Seluruh data mentah, misalnya untuk dikirim ke frontend. */
    public function toArray(): array
    {
        return $this->data;
    }
}
