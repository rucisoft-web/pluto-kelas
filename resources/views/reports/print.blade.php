@php
$fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->locale('id')->translatedFormat('j F Y') : '-';
$fmtT = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->locale('id')->translatedFormat('j M Y H:i') : '-';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan Pluto Kelas · {{ $school?->name ?? 'Platform' }}</title>
<style>
  body { font-family: "Segoe UI", Roboto, Arial, sans-serif; color: #1B2A41; margin: 0; padding: 24px 32px; font-size: 13px; }
  h1 { color: #0A3F7A; font-size: 22px; margin: 0; }
  h2 { color: #0A3F7A; font-size: 16px; margin: 22px 0 8px; border-bottom: 2px solid #0089C9; padding-bottom: 3px; }
  .head { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 3px solid #0A3F7A; padding-bottom: 10px; }
  .muted { color: #5F6F88; }
  .warn { background: #FFF6DD; border: 1px solid #F2DB9A; padding: 8px 12px; border-radius: 8px; margin: 12px 0; }
  .ok { background: #E3F6EC; border: 1px solid #B9E5CB; padding: 8px 12px; border-radius: 8px; margin: 12px 0; }
  table { width: 100%; border-collapse: collapse; margin-top: 4px; }
  th { background: #F0F4FA; text-align: left; padding: 6px 8px; font-size: 11px; text-transform: uppercase; }
  td { padding: 6px 8px; border-top: 1px solid #E1E7F0; vertical-align: top; }
  .stats { display: flex; gap: 10px; margin-top: 10px; }
  .stats div { flex: 1; border: 1px solid #D5DEEB; border-radius: 8px; padding: 8px 10px; }
  .stats b { display: block; font-size: 20px; color: #0A3F7A; }
  .def { font-size: 11px; color: #5F6F88; margin-top: 4px; }
  .btn { position: fixed; right: 20px; top: 20px; background: #0A6CC2; color: #fff; border: 0; border-radius: 8px; padding: 10px 16px; font-size: 14px; cursor: pointer; }
  @media print { .btn { display: none; } body { padding: 0; } h2 { break-after: avoid; } tr { break-inside: avoid; } }
</style>
</head>
<body>
<button class="btn" onclick="window.print()">🖨 Cetak / simpan PDF</button>
<div class="head">
  <div><h1>Laporan Pembelajaran IFP</h1><div class="muted">{{ $school?->name ?? 'Platform' }} · Periode {{ $fmt($c['period']['from']) }} – {{ $fmt($c['period']['to']) }}</div></div>
  <div class="muted" style="text-align:right">Pluto Kelas<br>Dicetak {{ $fmtT(now()) }} oleh {{ $user->name }}</div>
</div>

<div class="{{ $c['complete'] ? 'ok' : 'warn' }}">
  <b>{{ $c['complete'] ? 'Data periode ini lengkap.' : 'Data mungkin belum lengkap.' }}</b>
  {{ $c['synced_sessions'] }} sesi tersinkron · sinkron terakhir {{ $fmtT($c['last_session_sync_at']) }}.
  @foreach ($c['warnings'] as $w)<br>• {{ $w }}@endforeach
  <div class="def">{{ $c['source'] }}</div>
</div>

<h2>Ringkasan</h2>
<div class="stats">
  <div><b>{{ $s['sessions'] }}</b>sesi terlaksana</div>
  <div><b>{{ $s['minutes'] }}</b>menit bersih</div>
  <div><b>{{ $s['classrooms'] }}</b>kelas</div>
  <div><b>{{ $s['media'] }}</b>Pluto Media</div>
  <div><b>{{ $s['class_accuracy']['pct'] !== null ? str_replace('.', ',', $s['class_accuracy']['pct']).'%' : '–' }}</b>ketepatan kelas</div>
</div>
<div class="def">{{ $s['note'] }}</div>

<h2>Penggunaan per kelas dan mapel</h2>
<table>
  <tr><th>Kelas</th><th>Mapel</th><th>Direncanakan</th><th>Terlaksana</th><th>Menit</th><th>Media</th></tr>
  @foreach ($u['rows'] as $r)
  <tr><td>{{ $r['classroom'] }}</td><td>{{ $r['subject'] ?? '–' }}</td><td>{{ $r['planned'] }}</td><td>{{ $r['done'] }}</td><td>{{ $r['minutes'] }}</td><td>{{ implode(', ', $r['media']) }}</td></tr>
  @endforeach
</table>
@foreach ($u['definitions'] as $k => $v)<div class="def"><b>{{ $k }}</b>: {{ $v }}</div>@endforeach

<h2>Tujuan pembelajaran yang perlu diulang</h2>
<table>
  <tr><th>Tujuan</th><th>Media</th><th>Sesi terukur</th><th>Sesi perlu diulang</th></tr>
  @forelse ($d['objectives'] as $o)
  <tr><td><b>{{ $o['code'] }}</b> {{ $o['text'] }}</td><td>{{ $o['media_title'] }}</td><td>{{ $o['sessions_measured'] }}</td><td>{{ $o['sessions_repeat'] }}</td></tr>
  @empty <tr><td colspan="4" class="muted">Tidak ada data.</td></tr> @endforelse
</table>
<h2>Aktivitas dengan ketepatan terendah</h2>
<table>
  <tr><th>Aktivitas</th><th>Media</th><th>Benar/jumlah</th><th>Ketepatan</th><th>Sesi</th></tr>
  @foreach ($d['activities'] as $a)
  <tr><td>{{ $a['title'] }}</td><td>{{ $a['media_title'] }}</td><td>{{ $a['correct'] }}/{{ $a['total'] }}</td><td>{{ $a['accuracy'] }}%</td><td>{{ $a['sessions_measured'] }}</td></tr>
  @endforeach
</table>
<div class="def">{{ $d['note'] }}</div>

<h2>Kehadiran</h2>
<table>
  <tr><th>Kelas</th><th>Sesi</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Alpa</th><th>Belum</th><th>% hadir</th></tr>
  @foreach ($a['rows'] as $r)
  <tr><td>{{ $r['classroom'] }}</td><td>{{ $r['sessions'] }}</td><td>{{ $r['hadir'] }}</td><td>{{ $r['izin'] }}</td><td>{{ $r['sakit'] }}</td><td>{{ $r['alpa'] }}</td><td>{{ $r['belum'] }}</td><td>{{ $r['hadir_pct'] !== null ? str_replace('.', ',', $r['hadir_pct']).'%' : '–' }}</td></tr>
  @endforeach
</table>
@foreach ($a['definitions'] as $k => $v)<div class="def"><b>{{ $k }}</b>: {{ $v }}</div>@endforeach

<h2>Tindak lanjut</h2>
<div>Terbuka {{ $f['counts']['terbuka'] }} · selesai {{ $f['counts']['selesai'] }} · batal {{ $f['counts']['batal'] }} · memiliki rencana lanjutan {{ $f['counts']['with_next_plan'] }}</div>
<table>
  <tr><th>Tindakan</th><th>Tujuan / uraian</th><th>Kelas</th><th>Tenggat</th><th>Status</th></tr>
  @foreach (array_slice($f['rows'], 0, 60) as $x)
  <tr><td>{{ $x['action_label'] }}</td><td>{{ $x['objective_text'] ?? $x['description'] }}</td><td>{{ $x['classroom'] }}</td><td>{{ $fmt($x['due_on']) }}</td><td>{{ $x['status'] }}</td></tr>
  @endforeach
</table>
<p class="def" style="margin-top:20px">Laporan ini tidak memuat peringkat guru atau siswa. Hasil aktivitas berasal dari IFP bersama dan menggambarkan capaian tingkat kelas.</p>
</body>
</html>
