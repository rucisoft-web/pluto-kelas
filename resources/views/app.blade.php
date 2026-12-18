<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="pluto-edukasi-url" content="{{ config('app.pluto_edukasi_url') }}">
  <title>Pluto Kelas</title>
  <link rel="icon" type="image/png" href="/favicon.png">
  @vite('resources/ts/app.ts')
</head>
<body>
  <div id="app"><div style="display:grid;place-items:center;height:100vh;font-family:sans-serif;color:#0A3F7A">Memuat Pluto Kelas…</div></div>
  <noscript>Pluto Kelas membutuhkan JavaScript.</noscript>
</body>
</html>
