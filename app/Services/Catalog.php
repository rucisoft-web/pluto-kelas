<?php

namespace App\Services;

use App\Models\Classroom;
use App\Models\EducationLevel;
use App\Models\MediaVersion;
use App\Models\SchoolProgram;
use App\Models\SchoolSubjectSetting;
use App\Models\SubjectOffering;

/** Aturan katalog jenjang, kelas, mapel (Lampiran A) dan kecocokan media. */
class Catalog
{
    public const LEVEL_GRADES = ['SD' => [1, 6], 'SMP' => [7, 9], 'SMA' => [10, 12], 'SMK' => [10, 13]];

    /**
     * Validasi kombinasi jenjang/kelas/program. Mengembalikan pesan galat atau null.
     * Kelas 1–6 hanya SD, 7–9 hanya SMP, 10–12 SMA/SMK, kelas 13 hanya SMK empat tahun yang diaktifkan.
     */
    public static function validateGrade(int $schoolId, string $level, int $grade, ?int $programId): ?string
    {
        if (! isset(self::LEVEL_GRADES[$level])) {
            return 'Jenjang tidak dikenal.';
        }
        [$min, $max] = self::LEVEL_GRADES[$level];
        if ($grade < $min || $grade > $max) {
            return "Kelas $grade tidak berlaku untuk jenjang $level.";
        }
        if ($level === 'SMK') {
            if (! $programId) {
                return 'Kelas SMK wajib memilih program/kompetensi keahlian.';
            }
            $sp = SchoolProgram::where('school_id', $schoolId)->where('vocational_program_id', $programId)->where('status', 'aktif')->first();
            if (! $sp) {
                return 'Program keahlian belum diaktifkan untuk sekolah ini.';
            }
            if ($grade === 13 && ! $sp->four_year) {
                return 'Kelas 13 hanya untuk program SMK empat tahun yang diaktifkan.';
            }
        } elseif ($programId) {
            return 'Program keahlian hanya berlaku untuk SMK.';
        }
        return null;
    }

    /** Mapel yang tersedia untuk kelas: sesuai jenjang, kelas, kurikulum tahun ajaran, program SMK, dan aktif di sekolah. */
    public static function offeringsFor(Classroom $c)
    {
        $c->loadMissing('academicYear', 'level');
        $disabled = SchoolSubjectSetting::where('school_id', $c->school_id)->where('active', false)->pluck('subject_offering_id');
        return SubjectOffering::with('subject', 'level', 'program', 'curriculumVersion')
            ->where('education_level_id', $c->education_level_id)->where('grade', $c->grade)
            ->where('curriculum_version_id', $c->academicYear->curriculum_version_id)->where('status', 'aktif')
            ->whereHas('subject', fn ($q) => $q->where('status', 'aktif')->where(fn ($w) => $w->whereNull('school_id')->orWhere('school_id', $c->school_id)))
            ->where(fn ($q) => $q->whereNull('vocational_program_id')->orWhere('vocational_program_id', $c->vocational_program_id))
            ->whereNotIn('id', $disabled)->get();
    }

    /**
     * Validasi mapel untuk kelas (AT-13): mapel kejuruan wajib sesuai program kelas.
     */
    public static function validateOffering(Classroom $c, SubjectOffering $o): ?string
    {
        $c->loadMissing('academicYear');
        $o->loadMissing('subject');
        if ($o->subject?->group === 'kejuruan' && ! $o->vocational_program_id) {
            return 'Mapel kejuruan wajib terikat program keahlian.';
        }
        if ($o->vocational_program_id && $o->vocational_program_id !== $c->vocational_program_id) {
            return 'Mapel kejuruan ini milik program keahlian lain. Pilih mapel dari program kelas ini.';
        }
        if ($o->education_level_id !== $c->education_level_id || (int) $o->grade !== (int) $c->grade) {
            return 'Mapel tidak sesuai jenjang/kelas rombongan belajar.';
        }
        if ($o->curriculum_version_id !== $c->academicYear->curriculum_version_id) {
            return 'Mapel berasal dari kurikulum/versi yang berbeda dengan tahun ajaran kelas.';
        }
        if (SchoolSubjectSetting::where('school_id', $c->school_id)->where('subject_offering_id', $o->id)->where('active', false)->exists()) {
            return 'Mapel ini dinonaktifkan oleh sekolah.';
        }
        return null;
    }

    /**
     * Kecocokan cakupan media dengan kelas (AT-12).
     * - cocok      : jenjang & kelas tercantum dalam cakupan media
     * - lintas_kelas: jenjang sama, kelas berbeda → boleh dengan pilihan eksplisit guru
     * - tidak      : jenjang berbeda dan tidak ada cakupan lintas jenjang yang sah → ditolak
     */
    public static function mediaFit(Classroom $c, MediaVersion $v): string
    {
        $c->loadMissing('level');
        $level = $c->level->code;
        $cov = $v->coverage ?: [];
        foreach ($cov as $x) {
            if (($x['jenjang'] ?? null) === $level && (int) ($x['grade'] ?? 0) === (int) $c->grade) {
                return 'cocok';
            }
        }
        foreach ($cov as $x) {
            if (($x['jenjang'] ?? null) === $level) {
                return 'lintas_kelas';
            }
        }
        return 'tidak';
    }

    public static function levelId(string $code): ?int
    {
        return EducationLevel::where('code', $code)->value('id');
    }
}
