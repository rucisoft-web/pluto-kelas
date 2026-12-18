<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Pluto Kelas') · Pluto Edukasi</title>
  <meta name="description" content="Pluto Kelas: manajemen sesi pembelajaran di Interactive Flat Panel (IFP) untuk SD, SMP, SMA, dan SMK. Berjalan offline, tersinkron ke dashboard sekolah.">
  <link rel="icon" type="image/png" href="/favicon.png">
  @vite('resources/css/site.css')
</head>
<body class="@yield('body_class')">
  <header class="site-top">
    <a href="/" class="brand"><img src="/pluto-icon.svg" alt="" width="34" height="34"><span class="brand-txt">PLUTO KELAS<small>Perangkat LUnak Tutorial Online</small></span></a>
    <nav>
      <a href="/#alur">Alur kerja</a>
      <a href="/#offline">Offline &amp; sinkron</a>
      <a href="/#peran">Peran</a>
      <a href="/ifp">Aplikasi IFP</a>
      <a href="{{ config('app.pluto_edukasi_url') }}" rel="noopener">Pluto Edukasi ↗</a>
    </nav>
    <div class="spacer"></div>
    @auth
      <a href="/app" class="btn teal">Buka dashboard</a>
    @else
      <a href="/masuk" class="btn teal">Masuk</a>
    @endauth
  </header>
  @yield('content')
  <footer class="site-foot">
    <div><b><a href="{{ config('app.pluto_edukasi_url') }}" rel="noopener">Pluto Edukasi</a></b> (Perangkat LUnak Tutorial Online) · Pluto Studio · Pluto Media · Pluto Marketplace · Pluto Player · Pluto Kelas</div>
    <div>powered by <a href="https://rucisoft.id" rel="noopener">rucisoft.id</a></div>
  </footer>
</body>
</html>
