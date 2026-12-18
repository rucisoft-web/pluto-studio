@extends('layouts.site')
@section('title', 'Sumber belajar interaktif untuk IFP')
@php
$masalah = [
  ['ic' => '🖥️', 'judul' => 'IFP sudah terpasang, tetapi belum dimanfaatkan maksimal', 'isi' => 'Banyak kelas memiliki Interactive Flat Panel, namun layar sentuh besar itu lebih sering dipakai sebagai proyektor atau papan tulis biasa.',
   'sebab' => ['Materi yang tersedia berupa PDF atau slide statis yang tidak memanfaatkan sentuhan.', 'Guru belum mendapat pelatihan cara merancang pembelajaran untuk layar sentuh.', 'Aplikasi bawaan IFP berbeda di tiap merek dan jarang berisi materi kurikulum Indonesia.']],
  ['ic' => '📚', 'judul' => 'Sulit menemukan materi yang sesuai Kurikulum Merdeka', 'isi' => 'Guru menghabiskan waktu mencari konten yang cocok dengan capaian, tujuan pembelajaran, dan tingkat kelas siswanya.',
   'sebab' => ['Konten di internet tersebar, sebagian berbahasa asing, dan tidak dipetakan ke CP/TP.', 'Materi jadi tidak dapat disesuaikan dengan konteks lokal dan kemampuan siswa.', 'Belum ada pustaka materi IFP bersama di tingkat sekolah.']],
  ['ic' => '⏳', 'judul' => 'Membuat materi interaktif butuh waktu dan keahlian teknis', 'isi' => 'Membuat kuis seret-lepas, simulasi, atau video bertanya biasanya membutuhkan keterampilan pemrograman atau aplikasi desain.',
   'sebab' => ['Aplikasi pembuat konten interaktif umumnya rumit, berbayar, dan berbahasa Inggris.', 'Beban administrasi guru tinggi sehingga waktu menyiapkan materi terbatas.', 'Tidak ada templat aktivitas yang siap disesuaikan untuk anak SD.']],
  ['ic' => '📶', 'judul' => 'Internet sekolah terbatas atau tidak stabil', 'isi' => 'Materi daring dan video streaming sering macet di tengah pelajaran, terutama di daerah dengan jaringan lemah.',
   'sebab' => ['Bandwidth sekolah dipakai bersama banyak perangkat.', 'Sebagian IFP tidak tersambung jaringan sama sekali.', 'Materi daring bergantung pada server luar yang bisa berubah atau hilang.']],
  ['ic' => '🔌', 'judul' => 'Materi tidak berjalan di semua IFP', 'isi' => 'Materi yang berjalan di satu perangkat sering gagal di perangkat lain, atau harus dipasang sebagai aplikasi terpisah.',
   'sebab' => ['Setiap vendor IFP memiliki sistem dan aplikasi yang berbeda.', 'Materi dikemas sebagai APK atau format khusus yang terkunci pada satu perangkat.', 'Teknologi lama seperti Flash sudah tidak didukung.']],
  ['ic' => '🤝', 'judul' => 'Materi sulit dibagikan, ditelaah, dan dijaga mutunya', 'isi' => 'Materi bagus tersimpan di laptop pribadi guru dan hilang saat guru pindah, tanpa proses telaah dan kejelasan hak cipta.',
   'sebab' => ['Tidak ada wadah bersama yang tertata per sekolah dan per mata pelajaran.', 'Belum ada alur telaah sejawat sebelum materi dipakai di kelas.', 'Gambar dan video sering diambil dari internet tanpa lisensi yang jelas.']],
  ['ic' => '🙋', 'judul' => 'Siswa pasif dan pemahaman sulit dipantau', 'isi' => 'Pembelajaran satu arah membuat siswa cepat bosan, dan guru baru mengetahui kesulitan siswa saat ulangan.',
   'sebab' => ['Materi tidak mengajak siswa maju menyentuh, menyeret, atau mencoba.', 'Tidak ada umpan balik langsung saat siswa menjawab.', 'Siswa dengan kesulitan membaca tidak terbantu oleh teks panjang.']],
];
$solusi = [
  ['ic' => '🎨', 'judul' => 'Pluto Studio: editor seret dan lepas', 'isi' => 'Guru menyusun materi multi-layar berisi teks, gambar, audio, video, dan aktivitas cukup dengan menyeret elemen ke kanvas 16:9. Bisa dipakai di laptop maupun langsung di IFP dengan Mode IFP.', 'untuk' => 'Menjawab masalah 1 dan 3'],
  ['ic' => '🧩', 'judul' => 'Templat aktivitas interaktif', 'isi' => 'Kuis, seret-lepas, pasangkan, urutkan, label gambar, pecahan, simulasi, video bertanya, dan permainan kelompok, semuanya dirancang untuk sentuhan jari dan umpan balik langsung.', 'untuk' => 'Menjawab masalah 1, 3, dan 7'],
  ['ic' => '🤖', 'judul' => 'Asisten AI dari dokumen sendiri', 'isi' => 'Unggah modul ajar, buku, atau LKPD (PDF/DOCX), lalu AI menyusun draf layar, soal, dan narasi sesuai tujuan pembelajaran. Hasil AI selalu berupa draf yang diperiksa guru.', 'untuk' => 'Menjawab masalah 2 dan 3'],
  ['ic' => '🎯', 'judul' => 'Selaras Kurikulum Merdeka', 'isi' => 'Setiap materi dipetakan ke fase, kelas, capaian, dan tujuan pembelajaran. Studio menandai tujuan yang belum memiliki aktivitas.', 'untuk' => 'Menjawab masalah 2'],
  ['ic' => '📦', 'judul' => 'Pluto Media: satu berkas .pluto', 'isi' => 'Materi dikemas menjadi satu berkas berisi seluruh konten dan aset, dibawa dengan flashdisk, lalu diputar tanpa internet. Keutuhan berkas diperiksa sebelum diputar.', 'untuk' => 'Menjawab masalah 4 dan 5'],
  ['ic' => '▶️', 'judul' => 'Pluto Player lintas merek', 'isi' => 'Pemutar berbasis browser yang berjalan di IFP Android maupun Windows, tanpa memasang aplikasi per materi. Dilengkapi Mode Guru: catatan, kunci jawaban, pengatur waktu, dan pemilih nama acak.', 'untuk' => 'Menjawab masalah 4, 5, dan 7'],
  ['ic' => '🏫', 'judul' => 'Ruang kerja sekolah dan alur telaah', 'isi' => 'Banyak sekolah, banyak guru per sekolah. Materi disimpan di server sekolah, dapat dikerjakan bersama, ditelaah penelaah, dikunci per versi, dan dicek status hak cipta asetnya.', 'untuk' => 'Menjawab masalah 6'],
  ['ic' => '🔊', 'judul' => 'Suara Bahasa Indonesia', 'isi' => 'Teks, petunjuk aktivitas, dan soal dapat dibacakan dengan suara Bahasa Indonesia (text-to-speech) sehingga ramah bagi siswa yang belum lancar membaca.', 'untuk' => 'Menjawab masalah 7'],
];
$langkah = [
  ['judul' => 'Pendaftaran sekolah', 'isi' => 'Sekolah didaftarkan oleh admin platform. Kepala sekolah menunjuk admin sekolah yang mendapat kode bergabung untuk guru.', 'waktu' => 'Minggu 1'],
  ['judul' => 'Pemetaan kebutuhan dan perangkat', 'isi' => 'Data IFP di tiap kelas (merek, sistem, browser, port USB), mata pelajaran prioritas, serta tujuan pembelajaran yang ingin dikembangkan.', 'waktu' => 'Minggu 1'],
  ['judul' => 'Pelatihan guru', 'isi' => 'Dua sesi praktik: menyusun materi dengan Studio dan aktivitas interaktif, lalu memakai AI, validasi, dan ekspor .pluto. Panduan bergambar tersedia di dalam aplikasi.', 'waktu' => 'Minggu 2'],
  ['judul' => 'Penyusunan materi perdana', 'isi' => 'Tim guru per mata pelajaran menyusun 1 sampai 3 materi awal, saling memberi komentar, lalu mengajukan tinjauan ke penelaah sekolah.', 'waktu' => 'Minggu 2 sampai 4'],
  ['judul' => 'Penyiapan Pluto Player di IFP', 'isi' => 'Buka alamat /player di browser setiap IFP saat terhubung internet, tambahkan ke layar utama, lalu uji impor berkas .pluto dari flashdisk.', 'waktu' => 'Minggu 3'],
  ['judul' => 'Uji coba di kelas', 'isi' => 'Materi dipakai dalam pembelajaran nyata. Guru mencatat kendala teknis dan respons siswa, lalu merevisi materi dan mengunci versi baru.', 'waktu' => 'Minggu 4 sampai 6'],
  ['judul' => 'Perluasan dan berbagi', 'isi' => 'Materi yang terbukti baik menjadi pustaka sekolah, dibagikan ke sekolah lain atau diajukan ke Marketplace. Evaluasi pemakaian dilakukan tiap semester.', 'waktu' => 'Berkelanjutan'],
];
@endphp
@section('content')
<section class="hero">
  <div class="hero-in">
    <div>
      <span class="eyebrow">Ekosistem pembelajaran untuk Interactive Flat Panel</span>
      <p class="acro"><b>PLUTO</b> = <b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline</p>
      <h1>Materi interaktif buatan guru, siap diputar di IFP <em>tanpa internet</em>.</h1>
      <p>Pluto Edukasi membantu sekolah menyusun sumber belajar yang memanfaatkan layar sentuh IFP: sesuai Kurikulum Merdeka, mudah dibuat dengan seret dan lepas, dibantu AI, lalu dibawa ke kelas cukup dengan flashdisk.</p>
      <div class="cta">
        <a href="/daftar" class="btn gold lg">Mulai menyusun materi</a>
        <a href="#masalah" class="btn ghost lg">Pelajari dulu</a>
      </div>
      <ul class="hero-points"><li>✔ Untuk banyak sekolah dan banyak guru</li><li>✔ Teks, gambar, audio, video, aktivitas</li><li>✔ Suara Bahasa Indonesia</li></ul>
    </div>
    <div class="hero-art" aria-hidden="true">
      <div class="ifp">
        <div class="ifp-screen">
          <div class="ifp-title">Mengenal Pecahan</div>
          <div class="ifp-pie"></div>
          <div class="ifp-chips"><span>½</span><span>¼</span><span>¾</span></div>
          <div class="ifp-btn">✓ Periksa</div>
        </div>
        <div class="ifp-stand"></div>
      </div>
      <div class="flash">💾 materi.pluto</div>
    </div>
  </div>
</section>

<section id="masalah" class="sec">
  <div class="sec-in">
    <span class="eyebrow dark">Masalah</span>
    <h2>Tantangan sekolah dan warganya dalam menyediakan sumber belajar untuk IFP</h2>
    <p class="sec-lead">Pemerintah dan sekolah telah berinvestasi pada IFP, tetapi manfaatnya bergantung pada ketersediaan materi yang cocok. Berikut masalah yang paling sering kami temui beserta penyebabnya.</p>
    <div class="prob-grid">
      @foreach ($masalah as $i => $m)
      <article class="prob">
        <div class="prob-head"><span class="prob-no">{{ $i + 1 }}</span><span class="prob-ic">{{ $m['ic'] }}</span></div>
        <h3>{{ $m['judul'] }}</h3>
        <p>{{ $m['isi'] }}</p>
        <div class="cause">
          <b>Penyebab</b>
          <ul>@foreach ($m['sebab'] as $s)<li>{{ $s }}</li>@endforeach</ul>
        </div>
      </article>
      @endforeach
    </div>
  </div>
</section>

<section id="solusi" class="sec alt">
  <div class="sec-in">
    <span class="eyebrow dark">Solusi</span>
    <h2>Apa yang ditawarkan Pluto Edukasi</h2>
    <p class="sec-lead">Satu alur utuh dari menyusun hingga memutar materi: <b>Pluto Studio</b> untuk membuat, <b>Pluto Media</b> sebagai paket portabel, dan <b>Pluto Player</b> untuk memutarnya di IFP.</p>
    <div class="flowline">
      <div><span>1</span>Susun di Studio</div><i>→</i><div><span>2</span>Uji &amp; telaah</div><i>→</i><div><span>3</span>Ekspor .pluto</div><i>→</i><div><span>4</span>Flashdisk</div><i>→</i><div><span>5</span>Putar di IFP</div>
    </div>
    <div class="sol-grid">
      @foreach ($solusi as $s)
      <article class="sol">
        <div class="sol-ic">{{ $s['ic'] }}</div>
        <h3>{{ $s['judul'] }}</h3>
        <p>{{ $s['isi'] }}</p>
        <span class="tag">{{ $s['untuk'] }}</span>
      </article>
      @endforeach
    </div>
    <div class="principle">
      <b>Guru tetap memegang kendali.</b> AI hanya menyusun draf. Setiap materi diperiksa guru, ditelaah rekan, dan dikunci per versi sebelum dipakai di kelas.
    </div>
  </div>
</section>

<section id="langkah" class="sec">
  <div class="sec-in">
    <span class="eyebrow dark">Penerapan</span>
    <h2>Langkah-langkah menerapkan Pluto Edukasi di sekolah</h2>
    <p class="sec-lead">Penerapan dilakukan bertahap agar guru nyaman dan materi benar-benar dipakai di kelas.</p>
    <ol class="steps">
      @foreach ($langkah as $i => $l)
      <li>
        <div class="step-no">{{ $i + 1 }}</div>
        <div class="step-body"><div class="step-time">{{ $l['waktu'] }}</div><h3>{{ $l['judul'] }}</h3><p>{{ $l['isi'] }}</p></div>
      </li>
      @endforeach
    </ol>
    <div class="roles">
      <div><b>👩‍💼 Admin sekolah</b><span>Mengelola guru, kode bergabung, dan menyetujui pendaftar.</span></div>
      <div><b>👩‍🏫 Guru</b><span>Menyusun materi, mengundang rekan, dan memakai di kelas.</span></div>
      <div><b>🔍 Penelaah</b><span>Meninjau mutu, kesesuaian kurikulum, dan hak cipta.</span></div>
      <div><b>🧑‍🎓 Siswa</b><span>Belajar aktif dengan menyentuh, menyeret, dan mencoba di IFP.</span></div>
    </div>
  </div>
</section>

<section class="cta-band">
  <h2>Siap membuat materi IFP pertama Anda?</h2>
  <p>Minta kode bergabung kepada admin sekolah, daftar, lalu ikuti panduan bergambar di dalam Studio.</p>
  <div class="cta"><a href="/daftar" class="btn gold lg">Daftar sebagai guru</a><a href="/masuk" class="btn ghost lg">Masuk</a></div>
</section>
@endsection
