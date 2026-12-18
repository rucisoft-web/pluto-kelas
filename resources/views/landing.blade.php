@extends('layouts.site')
@section('title', 'Sesi kelas IFP yang tetap jalan tanpa internet')
@php
$stats = [
  'sekolah' => \App\Models\School::where('status', 'aktif')->count(),
  'ifp' => \App\Models\Device::where('status', 'aktif')->count(),
  'sesi' => \App\Models\ClassSession::where('status', 'tersinkron')->count(),
  'media' => \App\Models\Media::count(),
];
@endphp
@section('content')
<section class="hero">
  <div class="hero-in">
    <div>
      <span class="eyebrow">Ekosistem Pluto Edukasi · SD · SMP · SMA · SMK</span>
      <h1>Kelola sesi kelas di IFP <em>dari rencana sampai tindak lanjut</em>, tetap jalan tanpa internet</h1>
      <p class="acro"><b>PLUTO</b> = <b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline</p>
      <p>Pluto Kelas menghubungkan Pluto Media dengan kelas nyata: guru menyiapkan rencana, membuka sesi di IFP, mencatat kehadiran, hasil aktivitas, observasi, dan catatan. Semuanya tersimpan di IFP lalu tersinkron otomatis ke dashboard sekolah.</p>
      <div class="cta">
        <a href="/masuk" class="btn gold lg">Coba akun demo</a>
        <a href="/ifp" class="btn ghost lg">Buka aplikasi IFP</a>
      </div>
      <ul class="hero-points">
        <li>✅ Offline-first, sinkron idempoten</li>
        <li>✅ Konflik tidak pernah ditimpa diam-diam</li>
        <li>✅ Laporan dengan peringatan kelengkapan data</li>
      </ul>
    </div>
    <div class="hero-art">
      <div class="ifp">
        <div class="ifp-screen">
          <div class="ifp-title">Kelas 4A · Pecahan</div>
          <div class="ifp-pie"></div>
          <div class="ifp-chips"><span>H 24</span><span>I 1</span><span>S 1</span></div>
          <div class="ifp-btn">Akhiri sesi</div>
        </div>
        <div class="ifp-stand"></div>
      </div>
      <div class="flash">💾 Tersimpan lokal → 🔄 Tersinkron</div>
    </div>
  </div>
</section>

<section class="sec">
  <div class="sec-in">
    <div class="stat-band">
      <div><b>{{ $stats['sekolah'] }}</b><span>sekolah</span></div>
      <div><b>{{ $stats['ifp'] }}</b><span>IFP terpasang</span></div>
      <div><b>{{ $stats['sesi'] }}</b><span>sesi tersinkron</span></div>
      <div><b>{{ $stats['media'] }}</b><span>Pluto Media di pustaka</span></div>
    </div>
  </div>
</section>

<section class="sec alt" id="alur">
  <div class="sec-in">
    <span class="eyebrow dark">Alur kerja</span>
    <h2>Dari Pluto Media ke kelas, lalu kembali menjadi tindak lanjut</h2>
    <div class="flowline">
      <div><span>1</span>Media dari Pluto Studio / Marketplace</div><i>→</i>
      <div><span>2</span>Operator unggah ke Pustaka Media</div><i>→</i>
      <div><span>3</span>Guru buat rencana sesi</div><i>→</i>
      <div><span>4</span>IFP unduh rencana, roster, media</div><i>→</i>
      <div><span>5</span>Sesi berjalan offline</div><i>→</i>
      <div><span>6</span>Sinkron, laporan, tindak lanjut</div>
    </div>
    <div class="principle"><b>Prinsip:</b> data kelas milik sekolah. Hasil aktivitas di IFP bersama adalah hasil tingkat kelas, bukan nilai individu. Tidak ada peringkat guru atau siswa.</div>
  </div>
</section>

<section class="sec" id="offline">
  <div class="sec-in">
    <span class="eyebrow dark">Offline &amp; sinkronisasi</span>
    <h2>Dirancang untuk sekolah dengan internet yang tidak menentu</h2>
    <div class="sol-grid">
      <div class="sol"><div class="sol-ic">💾</div><h3>Simpan dulu, kirim kemudian</h3><p>Setiap tindakan dicatat sebagai event dengan ID unik di IFP sebelum ditampilkan. Data tetap aman walau listrik padam atau aplikasi tertutup.</p></div>
      <div class="sol"><div class="sol-ic">🔁</div><h3>Idempoten</h3><p>Batch yang terkirim ulang karena koneksi putus tidak membuat sesi, presensi, atau hasil ganda. Server membalas status per event.</p></div>
      <div class="sol"><div class="sol-ic">⚖️</div><h3>Konflik terlihat</h3><p>Bila data yang sama diubah di dashboard dan IFP, keduanya disimpan dan guru memilih nilai yang benar beserta alasannya.</p></div>
      <div class="sol"><div class="sol-ic">🔐</div><h3>PIN lokal &amp; izin offline</h3><p>Guru masuk sekali saat online, lalu membuka sesi dengan PIN. Token terikat ke perangkat dan berlaku terbatas.</p></div>
    </div>
  </div>
</section>

<section class="sec alt" id="peran">
  <div class="sec-in">
    <span class="eyebrow dark">Peran</span>
    <h2>Satu sistem untuk seluruh sekolah</h2>
    <div class="roles">
      <div><b>👩‍🏫 Guru</b><span>Rencana sesi, sesi di IFP, presensi, hasil, observasi rubrik, catatan, tindak lanjut, koreksi dengan alasan.</span></div>
      <div><b>🏫 Kepala sekolah</b><span>Laporan pemakaian, tujuan yang sulit, kehadiran, tindak lanjut, ekspor CSV/PDF.</span></div>
      <div><b>🛠️ Operator sekolah</b><span>Tahun ajaran, kelas, siswa (impor CSV), guru & penugasan pengganti, IFP, Pustaka Media, rubrik.</span></div>
      <div><b>🌐 Admin platform</b><span>Sekolah (tenant), katalog jenjang SD–SMK, kurikulum, program keahlian, hak media.</span></div>
    </div>
  </div>
</section>

<section class="cta-band">
  <h2>Siap mencoba?</h2>
  <p>Masuk dengan akun demo SD, SMP, SMA, atau SMK. Email dan kata sandi terisi otomatis.</p>
  <div class="cta"><a href="/masuk" class="btn gold lg">Coba sebagai…</a><a href="/ifp" class="btn ghost lg">Aplikasi IFP</a></div>
</section>
@endsection
