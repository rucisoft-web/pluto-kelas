#!/usr/bin/env python3
"""Membangun data/katalog.json dari struktur kurikulum resmi.

Sumber utama: Lampiran Permendikdasmen Nomor 13 Tahun 2025 (perubahan atas
Permendikbudristek Nomor 12 Tahun 2024), Bab struktur kurikulum, Tabel 1-15.
JP = jam pelajaran per tahun: [intrakurikuler, kokurikuler].
Jalankan: python3 tools/bangun-data.py  (menulis ulang data/katalog.json)
"""
import json, pathlib

VERSI_DATA = "2025.1"

JENJANG = [
    {"kode": "SD", "nama": "Sekolah Dasar", "setara": ["MI"], "kelas_min": 1, "kelas_max": 6, "menit_per_jp": 35},
    {"kode": "SMP", "nama": "Sekolah Menengah Pertama", "setara": ["MTs"], "kelas_min": 7, "kelas_max": 9, "menit_per_jp": 40},
    {"kode": "SMA", "nama": "Sekolah Menengah Atas", "setara": ["MA"], "kelas_min": 10, "kelas_max": 12, "menit_per_jp": 45},
    {"kode": "SMK", "nama": "Sekolah Menengah Kejuruan", "setara": ["MAK"], "kelas_min": 10, "kelas_max": 13, "menit_per_jp": 45},
]

ROMAWI = {1: "I", 2: "II", 3: "III", 4: "IV", 5: "V", 6: "VI", 7: "VII", 8: "VIII", 9: "IX", 10: "X", 11: "XI", 12: "XII", 13: "XIII"}
FASE = {1: "A", 2: "A", 3: "B", 4: "B", 5: "C", 6: "C", 7: "D", 8: "D", 9: "D", 10: "E", 11: "F", 12: "F", 13: "F"}
MINGGU = {1: 36, 2: 36, 3: 36, 4: 36, 5: 36, 6: 32, 7: 36, 8: 36, 9: 32, 10: 36, 11: 36, 12: 32, 13: 32}

AGAMA = [["ISLAM", "Pendidikan Agama Islam dan Budi Pekerti"], ["KRISTEN", "Pendidikan Agama Kristen dan Budi Pekerti"],
         ["KATOLIK", "Pendidikan Agama Katolik dan Budi Pekerti"], ["BUDDHA", "Pendidikan Agama Buddha dan Budi Pekerti"],
         ["HINDU", "Pendidikan Agama Hindu dan Budi Pekerti"], ["KHONGHUCU", "Pendidikan Agama Khonghucu dan Budi Pekerti"]]
SENI = [["MUSIK", "Seni Musik"], ["RUPA", "Seni Rupa"], ["TEATER", "Seni Teater"], ["TARI", "Seni Tari"]]
PRAKARYA = [["BUDIDAYA", "Prakarya Budi Daya"], ["KERAJINAN", "Prakarya Kerajinan"], ["REKAYASA", "Prakarya Rekayasa"], ["PENGOLAHAN", "Prakarya Pengolahan"]]

def v(lst):
    return [{"kode": k, "nama": n} for k, n in lst]

# kode, nama, kelompok, varian (pilih satu), catatan
MAPEL = [
    ("AGAMA", "Pendidikan Agama dan Budi Pekerti", "umum", v(AGAMA), "Diikuti sesuai agama peserta didik."),
    ("PP", "Pendidikan Pancasila", "umum", None, None),
    ("BIN", "Bahasa Indonesia", "umum", None, None),
    ("MAT", "Matematika", "umum", None, None),
    ("IPAS", "Ilmu Pengetahuan Alam dan Sosial", "umum", None, None),
    ("IPA", "Ilmu Pengetahuan Alam", "umum", None, "SMA kelas X: muatan Fisika, Kimia, Biologi dalam satu mapel."),
    ("IPS", "Ilmu Pengetahuan Sosial", "umum", None, "SMA kelas X: muatan Sosiologi, Ekonomi, Sejarah, Geografi dalam satu mapel."),
    ("BING", "Bahasa Inggris", "umum", None, None),
    ("PJOK", "Pendidikan Jasmani, Olahraga, dan Kesehatan", "umum", None, None),
    ("INF", "Informatika", "umum", None, None),
    ("SB", "Seni dan Budaya", "umum", v(SENI), "Sekolah menyediakan minimal 1 jenis seni; peserta didik memilih 1."),
    ("SBP", "Seni, Budaya, dan Prakarya", "umum", v(SENI + PRAKARYA), "Sekolah menyediakan minimal 1 jenis seni atau prakarya; peserta didik memilih 1."),
    ("SEJ", "Sejarah", "umum", None, None),
    ("KKA", "Koding dan Kecerdasan Artifisial", "pilihan", None, "Mapel pilihan, disediakan sesuai sumber daya sekolah."),
    ("MULOK", "Muatan Lokal", "muatan_lokal", None, "Paling banyak 2 JP per minggu; boleh diintegrasikan ke mapel lain atau kokurikuler."),
    # SMA kelas XI-XII: mapel pilihan
    ("MATL", "Matematika Tingkat Lanjut", "pilihan", None, None),
    ("FIS", "Fisika", "pilihan", None, None),
    ("KIM", "Kimia", "pilihan", None, None),
    ("BIO", "Biologi", "pilihan", None, None),
    ("GEO", "Geografi", "pilihan", None, None),
    ("SEJL", "Sejarah Tingkat Lanjut", "pilihan", None, None),
    ("SOS", "Sosiologi", "pilihan", None, None),
    ("EKO", "Ekonomi", "pilihan", None, None),
    ("ANT", "Antropologi", "pilihan", None, None),
    ("BINL", "Bahasa Indonesia Tingkat Lanjut", "pilihan", None, None),
    ("BINGL", "Bahasa Inggris Tingkat Lanjut", "pilihan", None, None),
    ("BARAB", "Bahasa Arab", "pilihan", None, None),
    ("BJEPANG", "Bahasa Jepang", "pilihan", None, None),
    ("BJERMAN", "Bahasa Jerman", "pilihan", None, None),
    ("BKOREA", "Bahasa Korea", "pilihan", None, None),
    ("BMANDARIN", "Bahasa Mandarin", "pilihan", None, None),
    ("BPRANCIS", "Bahasa Prancis", "pilihan", None, None),
    ("PKWU", "Prakarya dan Kewirausahaan", "pilihan", v(PRAKARYA), None),
    # SMK
    ("PIPAS", "Projek Ilmu Pengetahuan Alam dan Sosial", "kejuruan", None, "Proporsi IPA/IPS menyesuaikan program keahlian."),
    ("DDPK", "Dasar-Dasar Program Keahlian", "kejuruan", None, "Nama mapel menyesuaikan program keahlian (lihat program_smk)."),
    ("KK", "Konsentrasi Keahlian", "kejuruan", None, "Nama mapel menyesuaikan konsentrasi keahlian (lihat program_smk)."),
    ("KIK", "Kreativitas, Inovasi, dan Kewirausahaan", "kejuruan", None, None),
    ("PKL", "Praktik Kerja Lapangan", "kejuruan", None, "Program 3 tahun: min. 1 semester/16 minggu. Program 4 tahun: min. 10 bulan/26 minggu."),
    ("MPIL", "Mata Pelajaran Pilihan (SMK)", "kejuruan", None, "Slot mapel yang dipilih peserta didik; KKA dapat menjadi salah satunya."),
]

# Kode lama di aplikasi Pluto -> kode katalog
ALIAS = {
    "PAI": "AGAMA",   # Kelas memakai PAI untuk semua agama
    "PRK": "SBP",     # SMP: Prakarya digabung ke Seni, Budaya, dan Prakarya
    "PKK": "KIK",     # SMK: nama lama Projek Kreatif dan Kewirausahaan
}

W, P, L = "wajib", "pilihan", "muatan_lokal"
TAWAR = []  # (jenjang, kelas, mapel, status, intra, ko, program_tahun)

def add(j, kelas, rows, prog=None):
    for g in kelas:
        for kode, status, intra, ko in rows:
            TAWAR.append({"jenjang": j, "kelas": g, "mapel": kode, "status": status, "jp_intrakurikuler": intra, "jp_kokurikuler": ko, **({"program_tahun": prog} if prog else {})})

# SD (Tabel 1-5)
add("SD", [1], [("AGAMA", W, 108, 36), ("PP", W, 144, 36), ("BIN", W, 252, 36), ("MAT", W, 144, 36), ("PJOK", W, 108, 36), ("SB", W, 108, 36), ("MULOK", L, 72, 0)])
add("SD", [2], [("AGAMA", W, 108, 36), ("PP", W, 144, 36), ("BIN", W, 288, 36), ("MAT", W, 180, 36), ("PJOK", W, 108, 36), ("SB", W, 108, 36), ("MULOK", L, 72, 0)])
sd34 = [("AGAMA", W, 108, 36), ("PP", W, 144, 36), ("BIN", W, 216, 36), ("MAT", W, 180, 36), ("IPAS", W, 180, 36), ("PJOK", W, 108, 36), ("SB", W, 108, 36), ("BING", W, 72, 0), ("MULOK", L, 72, 0)]
add("SD", [3, 4], sd34)
add("SD", [5], sd34 + [("KKA", P, 72, 0)])
add("SD", [6], [("AGAMA", W, 96, 32), ("PP", W, 128, 32), ("BIN", W, 192, 32), ("MAT", W, 160, 32), ("IPAS", W, 160, 32), ("PJOK", W, 96, 32), ("SB", W, 96, 32), ("BING", W, 64, 0), ("KKA", P, 64, 0), ("MULOK", L, 64, 0)])
# SMP (Tabel 6-7)
add("SMP", [7, 8], [("AGAMA", W, 72, 36), ("PP", W, 72, 36), ("BIN", W, 180, 36), ("MAT", W, 144, 36), ("IPA", W, 144, 36), ("IPS", W, 108, 36), ("BING", W, 108, 36), ("PJOK", W, 72, 36), ("INF", W, 72, 36), ("SBP", W, 72, 36), ("KKA", P, 72, 0), ("MULOK", L, 72, 0)])
add("SMP", [9], [("AGAMA", W, 64, 32), ("PP", W, 64, 32), ("BIN", W, 160, 32), ("MAT", W, 128, 32), ("IPA", W, 128, 32), ("IPS", W, 96, 32), ("BING", W, 96, 32), ("PJOK", W, 64, 32), ("INF", W, 64, 32), ("SBP", W, 64, 32), ("KKA", P, 64, 0), ("MULOK", L, 64, 0)])
# SMA (Tabel 8-10)
add("SMA", [10], [("AGAMA", W, 72, 36), ("PP", W, 72, 0), ("BIN", W, 108, 36), ("MAT", W, 108, 36), ("IPA", W, 216, 108), ("IPS", W, 288, 144), ("BING", W, 108, 0), ("PJOK", W, 72, 36), ("INF", W, 72, 0), ("SBP", W, 72, 0), ("KKA", P, 72, 0), ("MULOK", L, 72, 0)])
SMA_PIL = ["MATL", "FIS", "KIM", "BIO", "GEO", "SEJL", "SOS", "EKO", "BINL", "BINGL", "BARAB", "BJEPANG", "BJERMAN", "BKOREA", "BMANDARIN", "BPRANCIS", "ANT", "INF", "KKA"]
add("SMA", [11], [("AGAMA", W, 72, 36), ("PP", W, 72, 0), ("BIN", W, 108, 36), ("MAT", W, 108, 36), ("BING", W, 108, 0), ("PJOK", W, 72, 36), ("SEJ", W, 72, 0), ("SB", W, 72, 0)]
    + [(k, P, 180, 0) for k in SMA_PIL] + [("PKWU", P, 72, 0), ("MULOK", L, 72, 0)])
add("SMA", [12], [("AGAMA", W, 64, 32), ("PP", W, 64, 0), ("BIN", W, 96, 32), ("MAT", W, 96, 32), ("BING", W, 96, 0), ("SB", W, 64, 0), ("PJOK", W, 64, 32), ("SEJ", W, 64, 0)]
    + [(k, P, 160, 0) for k in SMA_PIL] + [("PKWU", P, 64, 0), ("MULOK", L, 64, 0)])
# SMK (Tabel 11-15). program_tahun: berlaku untuk program 3 atau 4 tahun saja; tanpa = keduanya.
add("SMK", [10], [("AGAMA", W, 108, 0), ("PP", W, 72, 0), ("BIN", W, 108, 36), ("PJOK", W, 108, 0), ("SEJ", W, 72, 0), ("SB", W, 72, 0),
                  ("MAT", W, 108, 36), ("BING", W, 108, 36), ("INF", W, 108, 36), ("PIPAS", W, 180, 36), ("DDPK", W, 432, 0), ("KKA", P, 72, 0), ("MULOK", L, 72, 0)])
smk11 = [("AGAMA", W, 90, 18), ("PP", W, 54, 18), ("BIN", W, 90, 18), ("PJOK", W, 54, 18), ("SEJ", W, 54, 18),
         ("MAT", W, 90, 18), ("BING", W, 108, 36), ("KK", W, 648, 0), ("KIK", W, 180, 0), ("MPIL", W, 144, 0), ("MULOK", L, 72, 0)]
add("SMK", [11], smk11)
add("SMK", [12], [("AGAMA", W, 32, 16), ("PP", W, 32, 0), ("BIN", W, 32, 16), ("MAT", W, 48, 0), ("BING", W, 64, 0), ("KK", W, 352, 0),
                  ("KIK", W, 80, 0), ("PKL", W, 736, 0), ("MPIL", W, 64, 0), ("MULOK", L, 32, 0)], prog=3)
add("SMK", [12], smk11, prog=4)
add("SMK", [13], [("MAT", W, 64, 0), ("BING", W, 192, 0), ("PKL", W, 1216, 0)], prog=4)

# Contoh program keahlian (diambil dari katalog Kelas). Spektrum lengkap: Keputusan Kepala BSKAP tentang Spektrum Keahlian SMK/MAK.
PROGRAM_SMK = [
    {"kode": "TJKT", "nama": "Teknik Jaringan Komputer dan Telekomunikasi", "bidang": "Teknologi Informasi", "lama_tahun": 3,
     "dasar": {"kode_mapel": "DDTJKT", "nama": "Dasar-Dasar Teknik Jaringan Komputer dan Telekomunikasi"}, "konsentrasi": [{"kode": "TKJ", "kode_mapel": "KKTJKT", "nama": "Teknik Komputer dan Jaringan"}]},
    {"kode": "PPLG", "nama": "Pengembangan Perangkat Lunak dan Gim", "bidang": "Teknologi Informasi", "lama_tahun": 3,
     "dasar": {"kode_mapel": "DDPPLG", "nama": "Dasar-Dasar Pengembangan Perangkat Lunak dan Gim"}, "konsentrasi": [{"kode": "RPL", "kode_mapel": "KKRPL", "nama": "Rekayasa Perangkat Lunak"}]},
    {"kode": "AKL", "nama": "Akuntansi dan Keuangan Lembaga", "bidang": "Bisnis dan Manajemen", "lama_tahun": 3,
     "dasar": {"kode_mapel": "DDAKL", "nama": "Dasar-Dasar Akuntansi dan Keuangan Lembaga"}, "konsentrasi": [{"kode": "AK", "kode_mapel": "KKAKL", "nama": "Akuntansi"}]},
    {"kode": "TKI", "nama": "Teknik Kimia Industri", "bidang": "Teknologi Manufaktur dan Rekayasa", "lama_tahun": 4,
     "dasar": {"kode_mapel": "DDTKI", "nama": "Dasar-Dasar Teknik Kimia"}, "konsentrasi": [{"kode": "TKI", "kode_mapel": "KKTKI", "nama": "Teknik Kimia Industri"}]},
]

data = {
    "format": "pluto-katalog",
    "versi_data": VERSI_DATA,
    "kurikulum": {"kode": "KURNAS", "nama": "Kurikulum Nasional (Kurikulum Merdeka)"},
    "versi_kurikulum": [
        {"kode": "KM-2025", "nama": "Kurikulum Merdeka sesuai Permendikdasmen 13/2025", "berlaku_mulai": "2025-07-15",
         "dasar_hukum": ["Permendikbudristek Nomor 12 Tahun 2024", "Permendikdasmen Nomor 13 Tahun 2025"], "status": "aktif"},
    ],
    "sumber": [
        {"judul": "Permendikdasmen Nomor 13 Tahun 2025 tentang Perubahan atas Permendikbudristek Nomor 12 Tahun 2024 tentang Kurikulum pada PAUD, Jenjang Pendidikan Dasar, dan Jenjang Pendidikan Menengah",
         "url": "https://jdih.kemendikdasmen.go.id/produk-hukum/peraturan-perundang-undangan/peraturan-menteri-pendidikan-dasar-dan-menengah-nomor-13-tahun-2025-tentang-perubahan-atas-peraturan-menteri-pendidikan-kebudayaan-riset-dan-teknologi-nomor-12-tahun-2024-tentang-kurikulum-pada-pendidikan-anak-usia-dini-jenjang-pendidikan-dasar-dan-jenjang-pendidikan-menengah",
         "bagian": "Lampiran, Struktur Kurikulum, Tabel 1-15", "diakses": "2026-12-15"},
    ],
    "aturan": {
        "SMA_XI_XII": "Sekolah wajib membuka semua mapel wajib dan paling sedikit 7 mapel pilihan; peserta didik memilih 4-5 mapel pilihan (20-25 JP/minggu), boleh ganti paling lambat kelas XI semester 2.",
        "SMA_X_IPA_IPS": "IPA dan IPS kelas X tidak dipisah menjadi mapel spesifik; sekolah boleh mengajarkan terintegrasi, bergantian per blok, atau paralel.",
        "SMK_PKL": "PKL dilaksanakan secara blok, 46 JP per minggu.",
    },
    "jenjang": JENJANG,
    "kelas": [{"jenjang": j["kode"], "kelas": g, "romawi": ROMAWI[g], "fase": FASE[g], "minggu_per_tahun": MINGGU[g], "hanya_program_4_tahun": g == 13}
              for j in JENJANG for g in range(j["kelas_min"], j["kelas_max"] + 1)],
    "mapel": [{"kode": k, "nama": n, "kelompok": grp, **({"varian": var} if var else {}), **({"catatan": c} if c else {})} for k, n, grp, var, c in MAPEL],
    "alias": ALIAS,
    "penawaran": [dict(t, versi_kurikulum="KM-2025") for t in TAWAR],
    "program_smk": PROGRAM_SMK,
}

kode = {m["kode"] for m in data["mapel"]}
assert all(t["mapel"] in kode for t in data["penawaran"]), "kode mapel tidak dikenal"
assert all(a in kode for a in ALIAS.values())
out = pathlib.Path(__file__).resolve().parent.parent / "data" / "katalog.json"
out.write_text(json.dumps(data, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
print(f"{out}: {len(data['mapel'])} mapel, {len(data['penawaran'])} penawaran")
