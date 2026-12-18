<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Pluto Edukasi') · Pluto Studio</title>
  <meta name="description" content="Pluto Edukasi: sumber belajar interaktif untuk Interactive Flat Panel (IFP), disusun guru, berjalan tanpa internet.">
  <link rel="icon" type="image/png" href="/favicon.png">
  @vite('resources/css/site.css')
</head>
<body class="@yield('body_class')">
  <header class="site-top">
    <a href="/" class="brand"><img src="/pluto-icon.svg" alt="" width="34" height="34"><span class="brand-txt">PLUTO STUDIO<small>Perangkat LUnak Tutorial Online</small></span></a>
    <nav>
      <a href="/#masalah">Masalah</a>
      <a href="/#solusi">Solusi</a>
      <a href="/#langkah">Penerapan</a>
      <a href="/player">Pluto Player</a>
      <a href="{{ config('app.pluto_edukasi_url') }}" rel="noopener">Pluto Edukasi ↗</a>
    </nav>
    <div class="spacer"></div>
    @auth
      <a href="/studio" class="btn teal">Buka Studio</a>
    @else
      <a href="/masuk" class="btn ghost">Masuk</a>
      <a href="/daftar" class="btn teal">Daftar guru</a>
    @endauth
  </header>
  @yield('content')
  <footer class="site-foot">
    <div><b><a href="{{ config('app.pluto_edukasi_url') }}" rel="noopener">Pluto Edukasi</a></b> (Perangkat LUnak Tutorial Online) · Pluto Studio · Pluto Media · Pluto Player</div>
    <div>powered by <a href="https://rucisoft.id" rel="noopener">rucisoft.id</a></div>
  </footer>
</body>
</html>
