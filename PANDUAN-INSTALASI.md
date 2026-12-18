# Panduan Instalasi Pluto Kelas di cPanel (pluto-edukasi.com)

**PLUTO** = **P**erangkat **LU**nak **T**utorial **O**nline

Pluto Kelas adalah aplikasi pengelolaan sesi kelas untuk SD, SMP, SMA, dan SMK. Guru menyiapkan rencana sesi di dashboard web, menjalankan Pluto Media di layar interaktif (IFP) **walaupun internet sekolah putus**, mencatat kehadiran, hasil aktivitas kelas, observasi, catatan, dan tindak lanjut. Semua data dari IFP dikirim ke server dengan sinkronisasi yang aman diulang (tidak pernah dobel).

Paket ini terdiri dari dua bagian yang dipasang sekaligus:

| Bagian | Alamat | Dipakai oleh |
|---|---|---|
| **Dashboard web** | `https://kelas.pluto-edukasi.com/app` | Operator sekolah, kepala sekolah, guru, admin platform |
| **Pluto Kelas IFP** (aplikasi offline / PWA) | `https://kelas.pluto-edukasi.com/ifp` | Dibuka di browser IFP (Chrome/Edge) di tiap ruang kelas |

Folder `vendor/` (PHP) dan `public/build/` (Vue + TypeScript yang sudah dikompilasi) sudah disertakan. **Server tidak perlu Node.js, npm, maupun Composer.**

Contoh di panduan ini memakai alamat `kelas.pluto-edukasi.com`. Ganti bila Anda memakai alamat lain.

---


> **Baru di v1.2:** setiap halaman kini memuat tautan ke situs induk **Pluto Edukasi** (https://pluto-edukasi.com) di header dan footer. Alamatnya diatur lewat `PLUTO_EDUKASI_URL` di `.env`; bila baris ini tidak ada, otomatis memakai https://pluto-edukasi.com. Setelah mengubahnya, jalankan `php artisan config:cache`. Tidak ada migrasi database untuk perubahan ini.

## 1. Kebutuhan server

| Kebutuhan | Keterangan |
|---|---|
| PHP | **8.3 atau lebih baru** (cPanel › *MultiPHP Manager* / *Select PHP Version*) |
| Ekstensi PHP | `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, **`zip`**, `curl`, `dom` |
| Database | MySQL 5.7+ atau MariaDB 10.3+ |
| HTTPS | **Wajib.** Aplikasi IFP offline (service worker) hanya berjalan di https |
| Akses | Terminal cPanel (atau SSH) |

Cek di Terminal cPanel:

```bash
php -v
php -m | grep -i -E "zip|pdo_mysql"
```

Bila yang muncul bukan 8.3, gunakan jalur PHP lengkap, misalnya `/opt/cpanel/ea-php83/root/usr/bin/php`, dan ganti `php` di semua perintah di bawah dengan jalur itu.

---

## 2. Buat subdomain

1. cPanel › **Domains** › **Create A New Domain**.
2. Domain: `kelas.pluto-edukasi.com`.
3. **Document Root**: `pluto-kelas/public` (hapus centang *Share document root* bila ada).
4. Simpan, lalu aktifkan HTTPS di cPanel › **SSL/TLS Status** › *Run AutoSSL*.

> Document root **harus** folder `public`. Folder lain (termasuk `.env` dan `storage`) tidak boleh dapat dibuka dari browser.

---

## 3. Unggah dan ekstrak

1. cPanel › **File Manager** › folder home (`/home/AKUNCPANEL`).
2. Unggah `pluto-kelas-v1.3.zip`.
3. Di **Terminal** cPanel:

```bash
cd ~
unzip -q pluto-kelas-v1.3.zip
ls pluto-kelas
```

Hasilnya folder `~/pluto-kelas` berisi `app`, `public`, `vendor`, dan lainnya.

---

## 4. Buat database

1. cPanel › **MySQL® Database Wizard**.
2. Nama database, misalnya `plutokelas` (menjadi `AKUNCPANEL_plutokelas`).
3. Buat user database, misalnya `plutokelas`, dengan kata sandi kuat. Catat kata sandinya.
4. Beri user itu **ALL PRIVILEGES** pada database tadi.

---

## 5. Atur `.env`

```bash
cd ~/pluto-kelas
cp .env.example .env
nano .env
```

Ubah minimal baris berikut:

```ini
APP_URL=https://kelas.pluto-edukasi.com
# Tautan ke situs induk Pluto Edukasi (tampil di header & footer)
PLUTO_EDUKASI_URL=https://pluto-edukasi.com

DB_DATABASE=AKUNCPANEL_plutokelas
DB_USERNAME=AKUNCPANEL_plutokelas
DB_PASSWORD=kata-sandi-database

# Alamat aplikasi Pluto lain (untuk tautan di dashboard)
PLUTO_STUDIO_URL=https://studio.pluto-edukasi.com
PLUTO_PLAYER_URL=https://studio.pluto-edukasi.com/player
PLUTO_MARKETPLACE_URL=https://market.pluto-edukasi.com
```

Simpan dengan `Ctrl+O`, `Enter`, lalu `Ctrl+X`. Buat kunci aplikasi:

```bash
php artisan key:generate --force
```

Pengaturan khusus Pluto Kelas (boleh dibiarkan bawaan):

| Variabel | Bawaan | Arti |
|---|---|---|
| `KELAS_OFFLINE_PERMIT_DAYS` | `14` | Lama guru boleh memakai IFP tanpa masuk ulang secara online |
| `KELAS_SYNC_MAX_EVENTS` | `500` | Batas event per kiriman sinkron (IFP otomatis memecah kiriman besar) |
| `KELAS_CLOCK_TOLERANCE` | `5` | Selisih jam IFP dan server (menit) yang ditandai "jam perangkat mencurigakan" |
| `KELAS_DEVICE_STALE_HOURS` | `48` | IFP dianggap tertinggal di laporan bila tidak sinkron selama N jam |
| `KELAS_PACKAGE_MAX_MB` | `512` | Ukuran maksimum Pluto Media (.pluto) yang diunggah ke Pustaka Media |
| `KELAS_ANNOTATION_RETENTION_DAYS` | `30` | Lama anotasi papan disimpan di IFP |
| `PLUTO_DEMO_LOGIN` | `true` | Panel "Coba sebagai…" di halaman masuk (matikan setelah uji coba) |

---

## 6. Izin folder

```bash
cd ~/pluto-kelas
chmod -R 775 storage bootstrap/cache
```

---

## 7. Buat tabel dan data

### Pilihan A: dengan data contoh (dianjurkan untuk uji coba)

```bash
cd ~/pluto-kelas
php artisan migrate --seed --force
```

Proses ini sekitar 30–60 detik. Data contoh berisi:

- **4 sekolah**: SD Negeri Harapan Bangsa, SMP Negeri Cahaya Ilmu, SMA Negeri Bintang Timur, SMK Negeri Karya Mandiri (termasuk kelas XIII program 4 tahun).
- Tahun ajaran, rombongan belajar, ±440 siswa (kode internal, tanpa data pribadi berlebih), penugasan guru, wali kelas, dan **guru pengganti** dengan periode delegasi.
- Katalog jenjang, kelas, kurikulum, mapel umum, mapel pilihan SMA, mapel kejuruan per program keahlian, dan muatan lokal. Versi **KM-2025** diisi dari paket bersama `pluto/katalog` sesuai struktur kurikulum resmi **Permendikdasmen 13/2025** (termasuk Koding dan Kecerdasan Artifisial, Bahasa Inggris wajib mulai SD kelas III). Versi KM-2022 tetap memakai susunan lama untuk riwayat.
- **28 Pluto Media** contoh (sama dengan data contoh Pluto Studio dan Pluto Marketplace), termasuk dua versi "Mengenal Pecahan" (1.0.0 dan 1.1.0).
- Lebih dari 100 sesi tersinkron beserta kehadiran, hasil aktivitas kelas, observasi rubrik, catatan, tindak lanjut, satu **konflik** sinkron yang menunggu keputusan, satu dugaan **sesi ganda**, dan IFP yang tertinggal sinkron (untuk melihat peringatan kelengkapan laporan).
- 4 IFP aktif di SD dan **1 IFP baru yang menunggu dipasang dengan kode `HRPN-2026`**.

### Pilihan B: instalasi bersih (tanpa data contoh)

```bash
cd ~/pluto-kelas
php artisan migrate --force
php artisan pluto:admin admin@rucisoft.id "Admin Pluto Kelas"
```

Perintah terakhir mengisi katalog awal (jenjang, kurikulum, mapel) lalu meminta kata sandi admin. Masuk sebagai admin, buat sekolah dan akun operatornya di menu **Sekolah**, lalu matikan login demo (langkah 12).

---

## 8. Optimasi produksi

```bash
cd ~/pluto-kelas
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Jalankan ulang ketiga perintah ini setiap kali `.env` diubah.

---

## 9. Batas ukuran unggahan

Pluto Media bisa berukuran ratusan MB. Berkas `public/.user.ini` sudah berisi nilai yang dianjurkan. Bila tidak berpengaruh, di cPanel › **MultiPHP INI Editor** pilih domain `kelas.pluto-edukasi.com` lalu atur:

| Pengaturan | Nilai |
|---|---|
| `upload_max_filesize` | `512M` |
| `post_max_size` | `520M` |
| `max_execution_time` | `300` |
| `memory_limit` | `512M` |

---

## 10. Cron (dianjurkan)

cPanel › **Cron Jobs** › tambahkan, setiap menit (`* * * * *`):

```bash
cd ~/pluto-kelas && php artisan schedule:run >> /dev/null 2>&1
```

Cron ini membersihkan token IFP yang sudah lama kedaluwarsa dan kode pasang IFP yang habis masa berlakunya.

---

## 11. Uji coba dashboard

Buka `https://kelas.pluto-edukasi.com`, tekan **Masuk**. Panel **Coba sebagai…** mengisi email dan kata sandi otomatis.

### Akun contoh (Pilihan A)

Semua akun memakai kata sandi **`PlutoDemo2026`**.

| Peran | Email | Yang bisa dicoba |
|---|---|---|
| Admin platform | `admin@pluto-demo.id` | Sekolah & operator, katalog mapel/kurikulum, hak media, log sinkron, audit lintas sekolah |
| Operator SD | `siti.rahmawati@sdnharapan.sch.id` | Tahun ajaran, kelas, impor siswa CSV, guru & penugasan, IFP & kode pasang, Pustaka Media, rubrik, laporan |
| Kepala SD | `hendra.gunawan@sdnharapan.sch.id` | Rekap sekolah, kelengkapan data, penggunaan media, kesulitan belajar, kehadiran, tindak lanjut |
| Guru SD | `rina.kartika@sdnharapan.sch.id` | Rencana sesi 4A/4B, riwayat sesi, koreksi beralasan, **konflik sinkron**, tindak lanjut |
| Guru pengganti SD | `lestari.wulandari@sdnharapan.sch.id` | Menggantikan Rina di 4A Matematika selama periode delegasi |
| Guru SD lain | `bambang.sutrisno@`, `nur.aini@`, `yohanes.pratama@`, `ahmad.fauzi@`, `dewi.anggraini@` + `sdnharapan.sch.id` | Kelas masing-masing |
| SMP | `fajar.nugroho@` (operator), `sri.mulyani@` (kepala), `wahyu.setiawan@`, `maria.ulfa@` (guru) + `smpcahaya.sch.id` | |
| SMA | `rizky.hasibuan@` (operator), `tigor.simanjuntak@` (kepala), `benny.siregar@`, `rahmi.lubis@` (guru) + `smabintang.sch.id` | Mapel pilihan (Fisika) |
| SMK | `yuliana.putri@` (operator), `bambang.hartono@` (kepala), `agus.prasetyo@` (TJKT), `dian.permatasari@` (PPLG), `endang.kusumawati@` (TKI, kelas XIII) + `smkkarya.sch.id` | Mapel kejuruan per program keahlian |

### Alur yang dianjurkan

1. **Guru Rina** › **Rencana sesi** › **Buat rencana**: pilih kelas, mapel, lalu Pluto Media. Aplikasi menandai media **cocok**, **lintas kelas** (perlu centang konfirmasi), atau **tidak sesuai jenjang** (ditolak).
2. **Rina** › **Konflik sinkron**: bandingkan nilai di server dan di IFP, pilih salah satu dengan alasan.
3. **Rina** › **Sesi** › buka sesi › tab Kehadiran/Hasil/Catatan: koreksi selalu meminta alasan dan tercatat di Riwayat.
4. **Kepala Hendra** › **Laporan**: perhatikan kotak **kelengkapan data** (IFP tertinggal, jumlah sesi tersinkron, waktu sinkron terakhir). Unduh CSV atau **Cetak**.
5. **Operator Siti** › **Perangkat IFP**: buat kode pasang untuk IFP baru.

---

## 12. Memasang dan memakai Pluto Kelas IFP

Lakukan di setiap IFP (layar interaktif) kelas, **saat internet tersedia**:

1. Buka Chrome/Edge di IFP, masuk ke `https://kelas.pluto-edukasi.com/ifp`.
2. (Dianjurkan) Pasang sebagai aplikasi: menu browser › **Instal Pluto Kelas** / *Install app*. Ikon akan muncul di layar IFP.
3. **Pasangkan IFP**: masukkan kode pasang dari operator (menu **Perangkat IFP › Buat kode pasang**, berlaku 2 hari). Pada data contoh pakai **`HRPN-2026`**.
4. **Masuk guru**: email dan kata sandi akun, lalu buat **PIN 4–8 angka**. Data kelas, roster, rencana sesi, dan Pluto Media yang direncanakan diunduh otomatis.
5. Mulai sekarang guru cukup memilih nama dan mengetik PIN. IFP dapat dipakai **offline hingga 14 hari**.

Saat mengajar:

- **Mulai** sesi dari daftar rencana (atau **Sesi tanpa rencana**). Tanda kesiapan menunjukkan apakah media, roster, dan izin offline sudah siap.
- **Mode kelas** (bawaan) hanya menampilkan materi. Nama siswa, kehadiran, dan catatan pribadi tidak tampil.
- **Mode guru** (perlu PIN): presensi H/I/S/A, hasil aktivitas kelas, observasi rubrik per tujuan, catatan, tindak lanjut, jeda/akhiri/batalkan sesi.
- Semua perubahan langsung tersimpan di IFP. Bila IFP mati atau browser tertutup, buka lagi, ketik PIN, lalu **Lanjutkan** sesi.
- **Sinkron** berjalan otomatis saat online. Menu **Sinkron** menampilkan antrean, hasil, dan konflik. Data hanya dihapus dari IFP setelah server mengonfirmasi.
- **Keluar dari IFP** ditahan bila masih ada data yang belum terkirim (IFP bersama: guru berikutnya tidak melihat data pribadi guru sebelumnya).
- **Impor dari flashdisk**: Pluto Media (.pluto) dapat diimpor tanpa internet. Isinya diverifikasi (manifest & hash).

---

## 13. Hubungan dengan aplikasi Pluto lain

| Aplikasi | Hubungan |
|---|---|
| **Pluto Studio** (`studio.pluto-edukasi.com`) | Guru menyusun Pluto Media di Studio lalu mengekspor berkas **.pluto**. Operator (atau guru) mengunggahnya ke **Pustaka Media** Pluto Kelas. Tujuan pembelajaran, halaman, dan cakupan jenjang/kelas dibaca langsung dari paket. Versi baru dari Studio menjadi versi baru media yang sama; sesi lama tetap merujuk versi aslinya. |
| **Pluto Marketplace** (`market.pluto-edukasi.com`) | Sekolah membeli lisensi media di Marketplace, mengunduh .pluto dari **Pustaka**, lalu mengunggahnya ke Pustaka Media Pluto Kelas dengan sumber "Marketplace". |
| **Pluto Player** | Pemutar halaman Pluto Media di dashboard (pratinjau) dan di IFP memakai mesin pemutar yang sama dengan Pluto Studio, jadi tampilan materi identik. |

Data contoh ketiga aplikasi saling cocok: misalnya "Mengenal Pecahan" milik Rina Kartika memiliki pengenal media yang sama di Studio, Marketplace, dan Pluto Kelas.

---

## 14. Matikan login demo setelah uji coba

Di `.env` ubah:

```ini
PLUTO_DEMO_LOGIN=false
```

lalu jalankan `php artisan config:cache`. Ganti juga kata sandi akun contoh yang tetap dipakai, atau mulai ulang dengan Pilihan B.

---

## 15. Cadangan penting

| Yang dicadangkan | Cara |
|---|---|
| Database | cPanel › **Backup** › *Download a MySQL Database Backup* |
| Pluto Media yang diunggah | folder `~/pluto-kelas/storage/app` |
| Konfigurasi | `~/pluto-kelas/.env` |

---

## 16. Memperbarui instalasi yang sudah ada

Data sekolah, sesi, dan unggahan tetap aman. Zip tidak berisi `.env` dan isi `storage/`.

```bash
cd ~
unzip -oq pluto-kelas-vX.Y.zip -d ~/kelas-baru
cd ~/pluto-kelas
php artisan down
cp -a ~/kelas-baru/pluto-kelas/. ~/pluto-kelas/
php artisan migrate --force
php artisan kelas:katalog-sinkron
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
rm -rf ~/kelas-baru
```

### Ke Pluto Kelas v1.3: tema dan logo seragam

Ikuti langkah pembaruan di atas dengan `pluto-kelas-v1.3.zip`. Versi ini menyeragamkan tampilan dengan seluruh ekosistem Pluto Edukasi: logo P putih di kotak gradasi biru dengan titik emas, warna navy `#0A3F7A`, biru `#0A6CC2`, biru muda `#009DDC`, dan emas `#FDB913`. Logo di header, favicon, dan ikon aplikasi (192/512 px) memakai berkas `public/pluto-icon.svg` yang sama di kelima aplikasi. Data dan pengaturan tidak berubah.

Setelah memperbarui, jalankan `php artisan view:cache`. Bila browser masih menampilkan logo atau warna lama, muat ulang paksa (Ctrl+F5). IFP yang memasang aplikasi sebagai ikon di layar memperbarui ikonnya saat online berikutnya; bila ikon lama tetap tampil, hapus lalu pasang ulang pintasannya.


IFP memperbarui dirinya sendiri saat online berikutnya. Data yang belum tersinkron di IFP tidak hilang.

`kelas:katalog-sinkron` menyelaraskan mapel KM-2025 dengan struktur kurikulum resmi. Perintah ini aman diulang dan tidak menghapus apa pun:

- Kode lama diganti tanpa mengubah data: `PAI` menjadi `AGAMA`, `PRK` menjadi `SBP` (Seni, Budaya, dan Prakarya), `PKK` menjadi `KIK` (Kreativitas, Inovasi, dan Kewirausahaan).
- Penawaran mapel yang tidak ada di struktur resmi diberi status **nonaktif**, misalnya Bahasa Inggris SD kelas I–II dan Konsentrasi Keahlian di SMK kelas XIII. Penugasan guru yang sudah ada tetap tersimpan; operator sekolah sebaiknya memindahkannya ke mapel yang aktif.
- Mapel SMK kelas XII sekarang dibedakan untuk program 3 tahun dan 4 tahun.

Untuk **mengulang data contoh dari awal** (semua data dihapus):

```bash
cd ~/pluto-kelas
php artisan migrate:fresh --seed --force
```

> Setelah mengulang data contoh, IFP yang pernah dipasang harus dipasangkan ulang (menu IFP › **Keluar dari IFP**, atau hapus data situs di browser IFP).

---

## Mengatasi masalah

| Gejala | Solusi |
|---|---|
| Error 500 | Lihat `storage/logs/laravel-*.log`. Periksa izin `storage` dan `bootstrap/cache`, lalu `php artisan config:clear`. |
| Halaman putih atau CSS hilang | Pastikan document root `pluto-kelas/public` dan folder `public/build` ikut terunggah. |
| "419 Page Expired" saat masuk | `APP_URL` harus sama persis dengan alamat yang dibuka (https). Jalankan `php artisan config:cache`. |
| IFP tidak bisa dibuka saat offline | IFP harus dibuka **sekali dengan https saat online** agar aplikasi tersimpan. Pastikan alamat memakai https. |
| "Kode pasang tidak dikenal atau kedaluwarsa" | Buat kode baru di **Perangkat IFP**. Kode berlaku 2 hari dan hanya sekali pakai. |
| "Akun ini bukan guru di sekolah pemilik IFP" | IFP hanya menerima guru dari sekolah yang memasangkannya. |
| Sesi ditolak "MEDIA_TIDAK_BERHAK" | Media diimpor dari flashdisk tetapi belum ada di Pustaka Media sekolah. Operator mengunggahnya, lalu tekan **Kirim ulang** di menu Sinkron IFP. |
| Sesi ditolak "PENUGASAN_TIDAK_BERLAKU" | Guru tidak ditugaskan di kelas tersebut pada tanggal sesi. Operator memeriksa penugasan/delegasi, lalu kirim ulang. |
| Unggah media gagal | Naikkan `upload_max_filesize` dan `post_max_size` (langkah 9). |
| `php artisan` memakai PHP versi lama | Pakai jalur PHP 8.3 lengkap (langkah 1). |

---

## Lampiran: hasil uji penerimaan

Skenario uji spesifikasi (bagian 11 dan skenario tambahan) sudah dijalankan pada versi ini:

| Kode | Skenario | Hasil |
|---|---|---|
| AT-01 | Rencana sesi tersedia di IFP saat offline | Lulus |
| AT-02 | Sesi offline, presensi & catatan, IFP dimulai ulang | Lulus (sesi, presensi, catatan pulih) |
| AT-03 | Batch yang sama dikirim dua kali | Lulus (satu sesi, satu salinan tiap event) |
| AT-04 | Ack hilang setelah server menyimpan | Lulus (kirim ulang diakui "duplikat", hasil tidak berlipat) |
| AT-05 | Kehadiran diubah di dashboard dan IFP | Lulus (konflik, dua nilai tampil, dapat diselesaikan) |
| AT-06 | Media versi baru setelah sesi lama | Lulus (sesi lama tetap versi & tujuan asli) |
| AT-07 | Mode kelas & catatan pribadi | Lulus |
| AT-08 | Guru sekolah lain meminta data | Lulus (ditolak 403 dan tercatat di audit) |
| AT-09 / AT-17 | Laporan saat sebagian IFP belum sinkron | Lulus (peringatan, jumlah & waktu sinkron terakhir) |
| AT-10 | Aktivitas kolaboratif | Lulus (hasil tingkat kelas, tanpa skor per siswa) |
| AT-11 | Koreksi catatan setelah sinkron | Lulus (alasan wajib, nilai lama di riwayat) |
| AT-12 | Guru SD kelas 2 memakai materi SMP kelas 8 | Lulus (ditolak; lintas kelas sejenjang perlu konfirmasi) |
| AT-13 | Guru SMK memilih mapel program lain | Lulus (ditolak, riwayat utuh) |
| AT-14 | Katalog berubah setelah sesi | Lulus (laporan memakai snapshot pelaksanaan) |
| AT-15 | IFP mati sebelum sinkron | Lulus (antrean pulih, tanpa salinan ganda) |
| AT-16 | IFP bersama, guru A keluar lalu guru B masuk | Lulus |

Uji otomatis berada di `tests/Feature/AcceptanceTest.php` (dijalankan di SQLite dan MariaDB 10.11).

---

Pluto Kelas · Ekosistem Pluto Edukasi (Perangkat LUnak Tutorial Online) · powered by rucisoft.id
