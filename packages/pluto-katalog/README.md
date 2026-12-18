# pluto/katalog

Katalog bersama ekosistem Pluto: jenjang, kelas, fase, kurikulum, dan mata pelajaran beserta alokasi JP per tahun. Datanya diambil dari struktur kurikulum resmi **Permendikdasmen Nomor 13 Tahun 2025** (perubahan atas Permendikbudristek Nomor 12 Tahun 2024), Lampiran, Tabel 1–15. Dokumen sumber diunduh dari [JDIH Kemendikdasmen](https://jdih.kemendikdasmen.go.id/produk-hukum/peraturan-perundang-undangan/peraturan-menteri-pendidikan-dasar-dan-menengah-nomor-13-tahun-2025-tentang-perubahan-atas-peraturan-menteri-pendidikan-kebudayaan-riset-dan-teknologi-nomor-12-tahun-2024-tentang-kurikulum-pada-pendidikan-anak-usia-dini-jenjang-pendidikan-dasar-dan-jenjang-pendidikan-menengah) pada 15 Desember 2026.

Dasarnya katalog Pluto Kelas (`TaxonomySeeder`), lalu disesuaikan dengan peraturan. Kode mapel Kelas dipertahankan bila artinya sama.

## Isi

| Berkas | Isi |
| --- | --- |
| `data/katalog.json` | Data katalog (bebas bahasa pemrograman, bisa dibaca frontend Vue) |
| `src/Katalog.php` | Kelas PHP tanpa ketergantungan Laravel |
| `src/Laravel/KatalogServiceProvider.php` | Mendaftarkan `Katalog` sebagai singleton di Laravel |
| `tools/bangun-data.py` | Sumber data yang bisa ditinjau; menulis ulang `data/katalog.json` |
| `tests/uji.php` | Uji: total JP wajib per kelas sama dengan tabel resmi, dan aturan penting lain |

Ringkasan data versi 2025.1: 4 jenjang (SD, SMP, SMA, SMK), 13 kelas dengan fase A–F, 39 mapel, 206 baris penawaran mapel per kelas, 4 contoh program keahlian SMK.

## Mapel per jenjang dan kelas

Tanda * = mapel pilihan. Semua jenjang punya Muatan Lokal (paling banyak 2 JP per minggu).

| Jenjang | Kelas (fase) | Mapel wajib | Pilihan |
| --- | --- | --- | --- |
| SD | I–II (A) | Agama, Pendidikan Pancasila, B. Indonesia, Matematika, PJOK, Seni dan Budaya | – |
| SD | III–IV (B) | + IPAS, Bahasa Inggris | – |
| SD | V–VI (C) | sama dengan III–IV | Koding dan Kecerdasan Artifisial (KKA)* |
| SMP | VII–IX (D) | Agama, PP, B. Indonesia, Matematika, IPA, IPS, B. Inggris, PJOK, Informatika, Seni, Budaya, dan Prakarya | KKA* |
| SMA | X (E) | Agama, PP, B. Indonesia, Matematika, IPA (Fisika, Kimia, Biologi), IPS (Sosiologi, Ekonomi, Sejarah, Geografi), B. Inggris, PJOK, Informatika, Seni, Budaya, dan Prakarya | KKA* |
| SMA | XI–XII (F) | Agama, PP, B. Indonesia, Matematika, B. Inggris, PJOK, Sejarah, Seni dan Budaya | 19 mapel @5 JP/minggu: Matematika/Sejarah/B. Indonesia/B. Inggris Tingkat Lanjut, Fisika, Kimia, Biologi, Geografi, Sosiologi, Ekonomi, Antropologi, B. Arab, Jepang, Jerman, Korea, Mandarin, Prancis, Informatika, KKA; ditambah Prakarya dan Kewirausahaan (2 JP). Sekolah membuka min. 7, siswa memilih 4–5 |
| SMK | X (E) | Agama, PP, B. Indonesia, PJOK, Sejarah, Seni dan Budaya; Matematika, B. Inggris, Informatika, Projek IPAS, Dasar-Dasar Program Keahlian | KKA* |
| SMK | XI (F) | Agama, PP, B. Indonesia, PJOK, Sejarah; Matematika, B. Inggris, Konsentrasi Keahlian, Kreativitas, Inovasi, dan Kewirausahaan (KIK), Mata Pelajaran Pilihan | – |
| SMK | XII, program 3 tahun | Agama, PP, B. Indonesia; Matematika, B. Inggris, Konsentrasi Keahlian, KIK, PKL, Mata Pelajaran Pilihan | – |
| SMK | XII, program 4 tahun | sama dengan kelas XI | – |
| SMK | XIII, program 4 tahun | Matematika, B. Inggris, PKL | – |

## Perbedaan dengan katalog Pluto Kelas v1.0

1. **SD Bahasa Inggris:** dulu pilihan kelas I–VI; sekarang wajib kelas III–VI dan tidak ada di kelas I–II.
2. **Koding dan Kecerdasan Artifisial (KKA)** ditambahkan sebagai mapel pilihan: SD V–VI, SMP, SMA, SMK kelas X.
3. **SMP dan SMA kelas X:** Seni Budaya dan Prakarya dulu dua mapel; sekarang satu mapel **Seni, Budaya, dan Prakarya** (siswa memilih 1 dari 8 jenis).
4. **SMA kelas X:** Sejarah bukan mapel terpisah (masuk IPS). Sejarah wajib di kelas XI–XII.
5. **SMA XI–XII:** 11 mapel pilihan baru (Sejarah/B. Indonesia/B. Inggris Tingkat Lanjut, 6 bahasa asing, Antropologi, KKA) dan Prakarya dan Kewirausahaan.
6. **SMK:** nama "Projek Kreatif dan Kewirausahaan" menjadi **Kreativitas, Inovasi, dan Kewirausahaan**; ada slot **Mata Pelajaran Pilihan** di kelas XI–XII.
7. **SMK kelas XII** dibedakan untuk program 3 tahun dan 4 tahun; PJOK dan Sejarah tidak ada di kelas XII program 3 tahun.
8. **SMK kelas XIII** hanya Matematika, Bahasa Inggris, dan PKL (dulu masih ada Konsentrasi Keahlian dan PKK).

Kode lama tetap dikenali lewat alias: `PAI`→`AGAMA`, `PRK`→`SBP`, `PKK`→`KIK`.

## Cara pakai

```php
use Pluto\Katalog\Katalog;

$k = Katalog::default();
$k->penawaran('SD', 5);                 // mapel SD kelas V + JP per tahun
$k->penawaran('SMK', 12, programTahun: 3);
$k->ditawarkan('BING', 'SD', 2);        // false
$k->kodeBaku('PAI');                    // "AGAMA"
$k->fase(10);                           // "E"
```

Di Laravel, paket ini terdaftar otomatis; ambil dengan `app(\Pluto\Katalog\Katalog::class)`.

Memasang di aplikasi Pluto (server cPanel tidak perlu Composer, karena `vendor/` ikut di zip):

1. Salin folder paket ke `packages/pluto-katalog` di aplikasi.
2. Di `composer.json` aplikasi, tambahkan repositori `{"type": "path", "url": "packages/pluto-katalog", "options": {"symlink": false}}` dan `"pluto/katalog": "^2025.1"` di `require`.
3. Jalankan `composer update pluto/katalog --no-dev` di komputer pengembang, lalu kemas ulang zip.

Pluto Kelas v1.1 sudah memakai paket ini (`app/Services/KatalogSync.php`, perintah `php artisan kelas:katalog-sinkron`).

## Memperbarui data

Ubah `tools/bangun-data.py`, jalankan `python3 tools/bangun-data.py`, lalu `php tests/uji.php`. Naikkan `version` di `composer.json` dan `VERSI_DATA`.

## Belum tercakup

- **Spektrum keahlian SMK lengkap.** Baru 4 program contoh dari Kelas (TJKT, PPLG, AKL, TKI). Daftar lengkapnya ada di Keputusan Kepala BSKAP tentang Spektrum Keahlian SMK/MAK dan belum diambil.
- **Pendidikan khusus (SDLB/SMPLB/SMALB)** dan **Paket A/B/C** punya struktur sendiri di peraturan yang sama (Tabel berikutnya), belum dimasukkan.
- **Madrasah** (MI/MTs/MA) mengikuti struktur ini untuk mapel umum, tetapi mapel agamanya diatur Kementerian Agama.
- **Versi KM-2022** di Kelas tidak diverifikasi terhadap peraturan; hanya dipertahankan untuk riwayat tahun ajaran lama.
- **Capaian Pembelajaran** per mapel dan fase (Keputusan Kepala BSKAP) belum dimasukkan.
