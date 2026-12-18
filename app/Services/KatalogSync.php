<?php

namespace App\Services;

use App\Models\Curriculum;
use App\Models\CurriculumVersion;
use App\Models\EducationLevel;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\VocationalProgram;
use Illuminate\Support\Facades\DB;
use Pluto\Katalog\Katalog;

/**
 * Menyelaraskan katalog Pluto Kelas dengan paket bersama pluto/katalog
 * (struktur kurikulum resmi Permendikdasmen 13/2025). Aman diulang.
 *
 * - Jenjang, kelas, program SMK, dan mapel pusat dibuat atau diperbarui.
 * - Kode lama diganti ke kode baku (PAI→AGAMA, PRK→SBP, PKK→KIK) tanpa mengubah id, jadi data sesi tetap utuh.
 * - Penawaran mapel versi kurikulum katalog dibuat; penawaran pusat versi itu yang tidak ada di katalog dinonaktifkan, tidak dihapus.
 * - Mapel lokal sekolah dan versi kurikulum lain (misalnya KM-2022) tidak disentuh.
 */
class KatalogSync
{
    private const GROUP = ['umum' => 'umum', 'pilihan' => 'pilihan', 'kejuruan' => 'kejuruan', 'muatan_lokal' => 'muatan_lokal'];

    /** Mapel generik SMK yang namanya mengikuti program/konsentrasi; diganti mapel per program. */
    private const PER_PROGRAM = ['DDPK', 'KK'];

    public function __construct(private Katalog $k) {}

    /** @return array{versi: string, mapel: int, penawaran: int, nonaktif: int, ganti_kode: list<string>} */
    public function run(string $versi = 'KM-2025'): array
    {
        return DB::transaction(function () use ($versi) {
            $levels = $this->levels();
            $cv = $this->curriculumVersion($versi);
            $programs = $this->programs();
            $renamed = $this->applyAliases();
            [$subjects, $perProgram] = $this->subjects();

            $keep = [];
            foreach ($this->k->toArray()['penawaran'] as $row) {
                if ($row['versi_kurikulum'] !== $versi) {
                    continue;
                }
                $level = $levels[$row['jenjang']];
                $years = $row['program_tahun'] ?? null;
                $elective = $row['status'] === 'pilihan';

                if (in_array($row['mapel'], self::PER_PROGRAM, true)) {
                    foreach ($programs as $code => $prog) {
                        if ($years && $prog->duration_years !== $years) {
                            continue;
                        }
                        foreach ($perProgram[$code][$row['mapel']] as $subjectId) {
                            $keep[] = $this->offer($subjectId, $level, $row['kelas'], $cv, $prog->id, $elective);
                        }
                    }
                    continue;
                }

                $subject = $subjects[$row['mapel']];
                $bindProgram = $row['jenjang'] === 'SMK' && ($subject->group === 'kejuruan' || $years);
                if ($bindProgram) {
                    foreach ($programs as $prog) {
                        if (! $years || $prog->duration_years === $years) {
                            $keep[] = $this->offer($subject->id, $level, $row['kelas'], $cv, $prog->id, $elective);
                        }
                    }
                } else {
                    $keep[] = $this->offer($subject->id, $level, $row['kelas'], $cv, null, $elective);
                }
            }

            $off = SubjectOffering::where('curriculum_version_id', $cv->id)->where('status', 'aktif')
                ->whereNotIn('id', $keep)
                ->whereHas('subject', fn ($q) => $q->whereNull('school_id'))
                ->update(['status' => 'nonaktif']);

            return ['versi' => $versi, 'mapel' => count($subjects) + array_sum(array_map(fn ($p) => count($p['DDPK']) + count($p['KK']), $perProgram)),
                'penawaran' => count(array_unique($keep)), 'nonaktif' => $off, 'ganti_kode' => $renamed];
        });
    }

    /** @return array<string, EducationLevel> */
    private function levels(): array
    {
        $out = [];
        foreach ($this->k->jenjang() as $i => $j) {
            $out[$j['kode']] = EducationLevel::updateOrCreate(['code' => $j['kode']], ['name' => $j['nama'], 'grade_min' => $j['kelas_min'], 'grade_max' => $j['kelas_max'], 'sort' => $i]);
        }
        foreach ($this->k->kelas() as $g) {
            Grade::updateOrCreate(['education_level_id' => $out[$g['jenjang']]->id, 'number' => $g['kelas']], ['name' => 'Kelas '.$g['kelas'], 'four_year_only' => $g['hanya_program_4_tahun']]);
        }
        return $out;
    }

    private function curriculumVersion(string $versi): CurriculumVersion
    {
        $km = Curriculum::updateOrCreate(['code' => 'KM'], ['name' => 'Kurikulum Merdeka']);
        $v = collect($this->k->versiKurikulum())->firstWhere('kode', $versi) ?? throw new \InvalidArgumentException("Versi kurikulum $versi tidak ada di katalog.");
        return CurriculumVersion::updateOrCreate(['code' => $versi], ['curriculum_id' => $km->id, 'name' => $v['nama'], 'effective_from' => $v['berlaku_mulai']]);
    }

    /** @return array<string, VocationalProgram> */
    private function programs(): array
    {
        $out = [];
        foreach ($this->k->programSmk() as $p) {
            $out[$p['kode']] = VocationalProgram::updateOrCreate(['code' => $p['kode'], 'school_id' => null], ['name' => $p['nama'], 'field' => $p['bidang'], 'duration_years' => $p['lama_tahun']]);
        }
        return $out;
    }

    /** @return list<string> */
    private function applyAliases(): array
    {
        $done = [];
        foreach ($this->k->alias() as $old => $new) {
            $o = Subject::whereNull('school_id')->where('code', $old)->first();
            if ($o && ! Subject::whereNull('school_id')->where('code', $new)->exists()) {
                $o->update(['code' => $new]);
                $done[] = "$old → $new";
            }
        }
        return $done;
    }

    /** @return array{0: array<string, Subject>, 1: array<string, array<string, list<int>>>} */
    private function subjects(): array
    {
        $subjects = [];
        foreach ($this->k->mapel() as $m) {
            if (in_array($m['kode'], self::PER_PROGRAM, true)) {
                continue;
            }
            $subjects[$m['kode']] = Subject::updateOrCreate(['code' => $m['kode'], 'school_id' => null], ['name' => $m['nama'], 'group' => self::GROUP[$m['kelompok']], 'status' => 'aktif']);
        }
        $per = [];
        foreach ($this->k->programSmk() as $p) {
            $dd = Subject::updateOrCreate(['code' => $p['dasar']['kode_mapel'], 'school_id' => null], ['name' => $p['dasar']['nama'], 'group' => 'kejuruan', 'status' => 'aktif']);
            $per[$p['kode']]['DDPK'] = [$dd->id];
            $per[$p['kode']]['KK'] = [];
            foreach ($p['konsentrasi'] as $c) {
                $per[$p['kode']]['KK'][] = Subject::updateOrCreate(['code' => $c['kode_mapel'], 'school_id' => null], ['name' => 'Konsentrasi Keahlian '.$c['nama'], 'group' => 'kejuruan', 'status' => 'aktif'])->id;
            }
        }
        return [$subjects, $per];
    }

    private function offer(int $subjectId, EducationLevel $level, int $grade, CurriculumVersion $cv, ?int $programId, bool $elective): int
    {
        return SubjectOffering::updateOrCreate([
            'subject_id' => $subjectId, 'education_level_id' => $level->id, 'grade' => $grade, 'curriculum_version_id' => $cv->id, 'vocational_program_id' => $programId,
        ], ['is_elective' => $elective, 'status' => 'aktif'])->id;
    }
}
