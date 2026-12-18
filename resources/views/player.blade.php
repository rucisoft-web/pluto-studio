<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
  <meta name="theme-color" content="#0A3F7A">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="pluto-edukasi-url" content="{{ config('app.pluto_edukasi_url') }}">
  <title>Pluto Player</title>
  <link rel="manifest" href="/manifest.webmanifest">
  <link rel="icon" type="image/png" href="/favicon.png">
  <link rel="apple-touch-icon" href="/pluto-icon-192.png">
  @vite('resources/ts/player.ts')
</head>
<body>
  <div id="app"><div style="display:grid;place-items:center;height:100vh;font-family:sans-serif;color:#fff;background:#062C55">Memuat Pluto Player…</div></div>
</body>
</html>
