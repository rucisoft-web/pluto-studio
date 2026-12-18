@extends('layouts.site')
@section('title', 'Daftar')
@section('body_class', 'auth')
@section('content')
<main class="auth-wrap">
  <form method="post" action="/daftar" class="auth-card">
    @csrf
    <h1>Daftar sebagai guru</h1>
    <p class="muted">Minta <b>kode bergabung sekolah</b> kepada admin sekolah. Akun Anda aktif di sekolah setelah disetujui admin.</p>
    @if ($errors->any())<div class="notice err">{{ $errors->first() }}</div>@endif
    <label>Kode bergabung sekolah<input name="join_code" value="{{ old('join_code') }}" required maxlength="16" style="text-transform:uppercase;letter-spacing:2px" placeholder="Contoh: AB12CD34"></label>
    <label>Nama lengkap<input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></label>
    <label>Email<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label>
    <div class="two">
      <label>Kata sandi (min. 8)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
      <label>Ulangi kata sandi<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
    </div>
    <button class="btn primary block">Daftar</button>
    <p class="muted small">Sudah punya akun? <a href="/masuk">Masuk</a></p>
  </form>
</main>
@endsection
