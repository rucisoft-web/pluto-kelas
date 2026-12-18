<script setup lang="ts">
import { me, session } from '../session';
const u = me();
</script>
<template>
  <div class="guide-body narrow" style="max-width: 900px">
    <h1>Panduan Pluto Kelas</h1>
    <p class="lead">Pluto Kelas mengelola sesi pembelajaran di IFP (layar interaktif kelas): rencana, kehadiran, hasil aktivitas, observasi, catatan, dan tindak lanjut. Sesi tetap berjalan tanpa internet dan tersinkron saat koneksi tersedia.</p>
    <h2>Alur singkat</h2>
    <ol>
      <li><b>Operator</b> menyiapkan tahun ajaran, kelas, siswa (CSV), guru dan penugasan, rubrik, serta mendaftarkan IFP.</li>
      <li><b>Operator</b> mengunggah Pluto Media (.pluto) dari Pluto Studio atau Pluto Marketplace ke Pustaka Media.</li>
      <li><b>Guru</b> membuat rencana sesi: kelas, mapel, media, tujuan, aktivitas, jadwal.</li>
      <li>Di <b>IFP</b>, guru masuk sekali saat online, membuat PIN lokal, lalu IFP mengunduh rencana, roster, dan media.</li>
      <li>Saat mengajar, guru membuka sesi dengan PIN. Mode kelas menampilkan materi; mode guru (perlu PIN) untuk presensi, hasil, observasi, catatan, dan tindak lanjut.</li>
      <li>Setelah sesi berakhir, data tersimpan lokal lalu dikirim otomatis saat online. Status di IFP: Tersimpan lokal → Mengirim → Tersinkron (atau Gagal/Konflik).</li>
      <li><b>Guru, kepala sekolah, operator</b> melihat riwayat dan laporan di dashboard ini. Laporan selalu menampilkan peringatan bila ada IFP yang belum sinkron.</li>
    </ol>
    <h2>Untuk guru</h2>
    <ul>
      <li>Koreksi kehadiran, hasil, observasi, atau catatan setelah sesi wajib disertai alasan; nilai lama tetap tersimpan di riwayat.</li>
      <li>Catatan "Pribadi" hanya terlihat oleh Anda. Pilih "Terlihat sekolah" bila ingin dibaca kepala sekolah/operator.</li>
      <li>Konflik muncul bila data yang sama diubah di dashboard dan di IFP sebelum sinkron. Pilih nilai server, nilai IFP, atau tetapkan manual.</li>
      <li>Hasil aktivitas adalah hasil <b>tingkat kelas</b> pada IFP bersama, bukan nilai individu siswa.</li>
      <li>Guru pengganti hanya dapat membuka sesi untuk kelas/mapel dan periode penugasannya.</li>
    </ul>
    <h2>Untuk operator</h2>
    <ul>
      <li>Daftarkan IFP di menu Perangkat IFP; masukkan kode pemasangan di IFP pada alamat <code>/ifp</code>.</li>
      <li>Pantau Log sinkronisasi untuk batch yang ditolak (mis. penugasan berakhir atau media belum menjadi hak sekolah). Data tetap aman di IFP sampai penyebabnya diperbaiki.</li>
      <li>Siswa pindah kelas: ubah kelasnya di menu Siswa. Riwayat sesi lama tetap memakai roster saat itu.</li>
      <li>SMK: aktifkan program keahlian (termasuk program 4 tahun untuk kelas XIII) di Pengaturan sekolah.</li>
    </ul>
    <h2>Untuk kepala sekolah</h2>
    <ul>
      <li>Laporan berisi penggunaan, tujuan/aktivitas yang sulit, kehadiran, dan tindak lanjut, tanpa peringkat guru atau siswa.</li>
      <li>Ekspor CSV atau cetak PDF dari menu Laporan. Setiap ekspor tercatat di jejak audit.</li>
    </ul>
    <h2>Integrasi PLUTO</h2>
    <ul>
      <li><a :href="session.me?.settings.studio_url" target="_blank">Pluto Studio</a>: guru menyusun Pluto Media lalu mengekspor berkas .pluto.</li>
      <li><a :href="session.me?.settings.marketplace_url" target="_blank">Pluto Marketplace</a>: sekolah membeli/mengunduh Pluto Media berlisensi.</li>
      <li>Pluto Kelas memverifikasi manifest dan hash paket yang sama dengan Pluto Player, sehingga media dari kedua sumber dapat dipakai langsung.</li>
    </ul>
    <p class="hint">Masuk sebagai {{ u.role_label }}. PLUTO = Perangkat LUnak Tutorial Online.</p>
  </div>
</template>
