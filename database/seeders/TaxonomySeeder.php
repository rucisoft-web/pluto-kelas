<?php

namespace Database\Seeders;

use App\Models\Curriculum;
use App\Models\CurriculumVersion;
use App\Models\EducationLevel;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\VocationalProgram;
use App\Services\KatalogSync;
use Illuminate\Database\Seeder;

/**
 * Katalog terpusat jenjang, kelas, kurikulum, mapel, dan program SMK. Aman diulang.
 * KM-2025 diisi dari paket bersama pluto/katalog (Permendikdasmen 13/2025) lewat KatalogSync.
 * KM-2022 tetap memakai susunan lama Pluto Kelas agar riwayat tahun ajaran lama tidak berubah.
 */
class TaxonomySeeder extends Seeder
{
    public function run(): void
    {
        $levels = [['SD', 'Sekolah Dasar', 1, 6], ['SMP', 'Sekolah Menengah Pertama', 7, 9], ['SMA', 'Sekolah Menengah Atas', 10, 12], ['SMK', 'Sekolah Menengah Kejuruan', 10, 13]];
        $L = [];
        foreach ($levels as $i => [$code, $name, $min, $max]) {
            $L[$code] = EducationLevel::updateOrCreate(['code' => $code], ['name' => $name, 'grade_min' => $min, 'grade_max' => $max, 'sort' => $i]);
            for ($g = $min; $g <= $max; $g++) {
                Grade::updateOrCreate(['education_level_id' => $L[$code]->id, 'number' => $g], ['name' => 'Kelas '.$g, 'four_year_only' => $g === 13]);
            }
        }

        $km = Curriculum::updateOrCreate(['code' => 'KM'], ['name' => 'Kurikulum Merdeka']);
        $v22 = CurriculumVersion::updateOrCreate(['code' => 'KM-2022'], ['curriculum_id' => $km->id, 'name' => 'Kurikulum Merdeka 2022', 'effective_from' => '2022-07-01']);
        $v25 = CurriculumVersion::updateOrCreate(['code' => 'KM-2025'], ['curriculum_id' => $km->id, 'name' => 'Kurikulum Merdeka (penyesuaian 2025)', 'effective_from' => '2025-07-01']);

        $progs = [
            ['TJKT', 'Teknik Jaringan Komputer dan Telekomunikasi', 'Teknologi Informasi', 3],
            ['PPLG', 'Pengembangan Perangkat Lunak dan Gim', 'Teknologi Informasi', 3],
            ['AKL', 'Akuntansi dan Keuangan Lembaga', 'Bisnis dan Manajemen', 3],
            ['TKI', 'Teknik Kimia Industri', 'Teknologi Manufaktur dan Rekayasa', 4],
        ];
        $P = [];
        foreach ($progs as [$code, $name, $field, $years]) {
            $P[$code] = VocationalProgram::updateOrCreate(['code' => $code, 'school_id' => null], ['name' => $name, 'field' => $field, 'duration_years' => $years]);
        }

        // Kode lama dipetakan ke kode baku katalog (PAI→AGAMA, PRK→SBP, PKK→KIK) agar seeder aman diulang setelah sinkron.
        $baku = app(\Pluto\Katalog\Katalog::class);
        $S = fn (string $code, string $name, string $group = 'umum') => Subject::firstOrCreate(['code' => $baku->kodeBaku($code), 'school_id' => null], ['name' => $name, 'group' => $group]);
        $subj = [
            'PAI' => $S('PAI', 'Pendidikan Agama dan Budi Pekerti'), 'PP' => $S('PP', 'Pendidikan Pancasila'), 'BIN' => $S('BIN', 'Bahasa Indonesia'),
            'MAT' => $S('MAT', 'Matematika'), 'IPAS' => $S('IPAS', 'IPAS'), 'PJOK' => $S('PJOK', 'PJOK'), 'SB' => $S('SB', 'Seni Budaya'),
            'BING' => $S('BING', 'Bahasa Inggris'), 'MULOK' => $S('MULOK', 'Muatan Lokal', 'muatan_lokal'),
            'IPA' => $S('IPA', 'Ilmu Pengetahuan Alam (IPA)'), 'IPS' => $S('IPS', 'Ilmu Pengetahuan Sosial (IPS)'), 'INF' => $S('INF', 'Informatika'),
            'PRK' => $S('PRK', 'Prakarya'), 'FIS' => $S('FIS', 'Fisika', 'pilihan'), 'KIM' => $S('KIM', 'Kimia', 'pilihan'), 'BIO' => $S('BIO', 'Biologi', 'pilihan'),
            'SEJ' => $S('SEJ', 'Sejarah'), 'GEO' => $S('GEO', 'Geografi', 'pilihan'), 'EKO' => $S('EKO', 'Ekonomi', 'pilihan'), 'SOS' => $S('SOS', 'Sosiologi', 'pilihan'),
            'MATL' => $S('MATL', 'Matematika Tingkat Lanjut', 'pilihan'), 'PIPAS' => $S('PIPAS', 'Projek IPAS'), 'PKK' => $S('PKK', 'Projek Kreatif dan Kewirausahaan'),
            'DDTJKT' => $S('DDTJKT', 'Dasar-dasar Teknik Jaringan Komputer dan Telekomunikasi', 'kejuruan'),
            'KKTJKT' => $S('KKTJKT', 'Konsentrasi Keahlian Teknik Komputer dan Jaringan', 'kejuruan'),
            'DDPPLG' => $S('DDPPLG', 'Dasar-dasar Pengembangan Perangkat Lunak dan Gim', 'kejuruan'),
            'KKRPL' => $S('KKRPL', 'Konsentrasi Keahlian Rekayasa Perangkat Lunak', 'kejuruan'),
            'DDAKL' => $S('DDAKL', 'Dasar-dasar Akuntansi dan Keuangan Lembaga', 'kejuruan'),
            'KKAKL' => $S('KKAKL', 'Konsentrasi Keahlian Akuntansi', 'kejuruan'),
            'DDTKI' => $S('DDTKI', 'Dasar-dasar Teknik Kimia', 'kejuruan'),
            'KKTKI' => $S('KKTKI', 'Konsentrasi Keahlian Teknik Kimia Industri', 'kejuruan'),
            'PKL' => $S('PKL', 'Praktik Kerja Lapangan', 'kejuruan'),
        ];

        $offer = function (string $code, string $level, array $grades, ?string $prog = null, bool $elective = false) use ($subj, $L, $P, $v22, $v25) {
            foreach ([$v22] as $v) {
                foreach ($grades as $g) {
                    SubjectOffering::updateOrCreate([
                        'subject_id' => $subj[$code]->id, 'education_level_id' => $L[$level]->id, 'grade' => $g, 'curriculum_version_id' => $v->id,
                        'vocational_program_id' => $prog ? $P[$prog]->id : null,
                    ], ['is_elective' => $elective, 'status' => 'aktif']);
                }
            }
        };
        // SD
        foreach (['PAI', 'PP', 'BIN', 'MAT', 'PJOK', 'SB', 'MULOK'] as $c) {
            $offer($c, 'SD', range(1, 6));
        }
        $offer('IPAS', 'SD', range(3, 6));
        $offer('BING', 'SD', range(1, 6), null, true);
        // SMP
        foreach (['PAI', 'PP', 'BIN', 'MAT', 'IPA', 'IPS', 'BING', 'PJOK', 'INF', 'SB', 'PRK', 'MULOK'] as $c) {
            $offer($c, 'SMP', range(7, 9));
        }
        // SMA
        foreach (['PAI', 'PP', 'BIN', 'MAT', 'BING', 'PJOK', 'SEJ', 'SB'] as $c) {
            $offer($c, 'SMA', range(10, 12));
        }
        foreach (['IPA', 'IPS', 'INF'] as $c) {
            $offer($c, 'SMA', [10]);
        }
        foreach (['FIS', 'KIM', 'BIO', 'GEO', 'EKO', 'SOS', 'MATL', 'INF'] as $c) {
            $offer($c, 'SMA', [11, 12], null, true);
        }
        // SMK: umum
        foreach (['PAI', 'PP', 'BIN', 'MAT', 'BING', 'PJOK'] as $c) {
            $offer($c, 'SMK', range(10, 12));
        }
        $offer('SEJ', 'SMK', [10, 11]);
        $offer('INF', 'SMK', [10]);
        $offer('PIPAS', 'SMK', [10]);
        $offer('SB', 'SMK', [10]);
        // SMK: kejuruan terikat program
        foreach (['TJKT' => ['DDTJKT', 'KKTJKT'], 'PPLG' => ['DDPPLG', 'KKRPL'], 'AKL' => ['DDAKL', 'KKAKL'], 'TKI' => ['DDTKI', 'KKTKI']] as $prog => [$dd, $kk]) {
            $offer($dd, 'SMK', [10], $prog);
            $offer($kk, 'SMK', $prog === 'TKI' ? [11, 12, 13] : [11, 12], $prog);
            $offer('PKK', 'SMK', $prog === 'TKI' ? [11, 12, 13] : [11, 12], $prog);
            $offer('PKL', 'SMK', [$prog === 'TKI' ? 13 : 12], $prog);
        }

        app(KatalogSync::class)->run('KM-2025');
    }
}
