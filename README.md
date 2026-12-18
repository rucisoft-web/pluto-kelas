# Pluto Kelas v1.3

> **Instalasi dari GitHub lewat Terminal cPanel:** lihat [INSTALASI-DARI-GITHUB.md](INSTALASI-DARI-GITHUB.md).

Pengelolaan sesi kelas berbasis Pluto Media untuk SD, SMP, SMA, dan SMK: dashboard web (Laravel 13 + Vue 3/TypeScript) dan aplikasi IFP offline (PWA) dengan sinkronisasi idempoten.

- Panduan pemasangan di cPanel: **PANDUAN-INSTALASI.md**
- API v1 IFP: `routes/api.php` (Bearer `plk_…`, amplop `{data, meta, errors}`)
- Uji penerimaan: `tests/Feature/AcceptanceTest.php`

Pengembangan (bukan untuk server produksi): `npm install && npm run build` untuk aset, `composer install` untuk dependensi pengembangan lalu `php artisan test`.

Ekosistem Pluto Edukasi (Perangkat LUnak Tutorial Online) · powered by rucisoft.id

## v1.3: tema dan logo seragam

Tema seragam ekosistem Pluto Edukasi: logo P putih di kotak gradasi biru (#2BB6EE→#0A6CC2) dengan titik emas #FDB913, palet navy #0A3F7A, biru #0A6CC2, biru muda #009DDC, emas #FDB913; berlaku sama di Pluto Edukasi, Studio, Kelas, Marketplace, dan Bimbel.
Favicon, ikon PWA (192/512), dan logo di header memakai berkas `public/pluto-icon.svg` yang sama.
