<script setup lang="ts">
import { ref } from 'vue';

interface Step { t: string; img?: string; cap?: string; tips?: string[] }
interface Sec { id: string; title: string; icon: string; intro: string; steps: Step[] }

const SECTIONS: Sec[] = [
  { id: 'mulai', title: 'Masuk dan mendaftar', icon: '🔑', intro: 'Setiap guru memakai akun sendiri dan terhubung ke sekolahnya. Satu sekolah dapat memiliki banyak guru.', steps: [
    { t: 'Buka alamat Pluto Studio di browser, lalu klik <b>Masuk</b>. Isi email dan kata sandi yang diberikan admin sekolah. Saat uji coba, panel <b>Coba sebagai…</b> memudahkan: pilih peran, pilih akun, lalu klik <b>Masuk</b>. Email dan kata sandi terisi otomatis.', img: '01-masuk.png', cap: 'Halaman masuk dengan panel akun demo' },
    { t: 'Belum punya akun? Klik <b>Daftar</b>, isi nama, email, kata sandi, dan <b>kode bergabung sekolah</b> (minta ke admin sekolah). Akun aktif setelah admin sekolah menyetujui.', img: '02-daftar.png', cap: 'Pendaftaran dengan kode sekolah' },
  ] },
  { id: 'beranda', title: 'Beranda', icon: '🏠', intro: 'Beranda menampilkan semua materi Anda, materi rekan di sekolah, dan antrean tinjauan.', steps: [
    { t: 'Kartu materi menunjukkan mapel, kelas, jumlah layar, dan status (Draf, Menunggu tinjauan, Disetujui, Siap ekspor). Klik kartu untuk membuka detail, atau <b>Buka editor</b> untuk langsung menyunting.', img: '03-beranda.png', cap: 'Beranda guru' },
    { t: 'Gunakan kotak <b>Cari</b> untuk menemukan materi berdasarkan judul atau topik. Centang <b>Arsip</b> untuk melihat materi yang sudah diarsipkan.' },
  ] },
  { id: 'baru', title: 'Membuat materi baru', icon: '✨', intro: 'Wizard tiga langkah membantu Anda menyiapkan identitas materi dan memilih templat awal.', steps: [
    { t: 'Klik <b>＋ Buat Materi Baru</b>. Langkah 1: isi judul, sekolah, mapel, kelas, dan topik. Fase Kurikulum Merdeka terisi otomatis dari kelas.', img: '04-baru.png', cap: 'Wizard materi baru' },
    { t: 'Langkah 2: tulis tujuan pembelajaran. Langkah 3: pilih templat (<i>Kosong</i>, <i>Pelajaran</i>, <i>Kuis</i>, atau <i>Eksplorasi</i>). Templat bisa diubah sepenuhnya nanti.' },
  ] },
  { id: 'proyek', title: 'Detail proyek: tujuan, sumber, dan tim', icon: '📁', intro: 'Halaman proyek adalah pusat kendali satu materi.', steps: [
    { t: 'Tab <b>Ringkasan</b> menampilkan peta layar dan cakupan tujuan pembelajaran. Tab <b>Tujuan & Sumber</b> untuk menambah tujuan, indikator, serta sumber materi beserta status haknya.', img: '05-proyek.png', cap: 'Ringkasan proyek dan peta layar' },
    { t: 'Di tab <b>Tujuan & Sumber</b>, klik <b>＋ Tujuan</b> untuk menambah tujuan pembelajaran (TP) beserta indikatornya, lalu catat sumber materi dan status haknya. Tujuan ini nanti dikaitkan ke tiap layar dan aktivitas.', img: '06-tujuan.png', cap: 'Tujuan pembelajaran dan sumber' },
    { t: 'Tab <b>Tim</b> untuk mengundang rekan guru di sekolah yang sama sebagai kolaborator. Tab <b>Versi & Ekspor</b> untuk mengunci versi, meminta tinjauan, dan mengekspor Pluto Media.' },
  ] },
  { id: 'editor', title: 'Mengenal editor', icon: '🎨', intro: 'Editor dirancang untuk mouse, layar sentuh, dan IFP. Kanvas berukuran 1920×1080 (16:9), sama dengan layar IFP.', steps: [
    { t: '<b>Kiri</b>: daftar layar (seret untuk mengubah urutan), daftar objek/lapisan, pustaka aset, asisten AI, dan komentar. <b>Tengah</b>: kanvas. <b>Kanan</b>: panel properti objek atau pengaturan layar. <b>Atas</b>: toolbar grafis.', img: '07-editor.png', cap: 'Tata letak editor' },
    { t: 'Perubahan <b>tersimpan otomatis</b>. Tanda "Tersimpan" di kanan atas menunjukkan semua perubahan sudah aman di server. Gunakan <b>↶ Urungkan</b> dan <b>↷ Ulangi</b> (Ctrl+Z / Ctrl+Y) bila keliru.' },
  ] },
  { id: 'elemen', title: 'Menambahkan elemen dengan seret dan lepas', icon: '🧲', intro: 'Semua elemen bisa diseret dari toolbar ke kanvas, lalu digeser, diubah ukuran, dan diputar langsung dengan jari atau mouse.', steps: [
    { t: 'Seret tombol <b>Teks</b>, <b>Gambar</b>, <b>Audio</b>, <b>Video</b>, <b>Bentuk</b>, atau <b>Aktivitas</b> dari toolbar ke posisi yang diinginkan di kanvas. Anda juga bisa cukup mengetuknya: elemen muncul di tengah layar.', img: '08-toolbar.png', cap: 'Toolbar grafis' },
    { t: 'Pilih elemen lalu tarik <b>titik sudut</b> untuk mengubah ukuran, tarik <b>titik bulat di atas</b> untuk memutar. Garis bantu berwarna muncul saat elemen sejajar dengan elemen lain atau tengah layar.' },
    { t: 'Toolbar grafis menyediakan: bentuk (persegi, lingkaran, segitiga, bintang, panah, balon kata), <b>pena</b> untuk menggambar bebas, isian & garis tepi, transparansi, bayangan, potong gambar, susun lapisan (depan/belakang), ratakan & sebar, kelompokkan, kunci, salin/tempel, dan zoom.', tips: ['Ctrl+C / Ctrl+V untuk salin-tempel', 'Ctrl+G untuk mengelompokkan', 'Tombol panah untuk menggeser 1 piksel (Shift = 10 piksel)', 'Cubit dua jari untuk zoom di IFP'] },
  ] },
  { id: 'latar', title: 'Mengatur latar setiap layar', icon: '🖼️', intro: 'Setiap layar bisa memiliki latar warna, gradasi, atau gambar sendiri.', steps: [
    { t: 'Klik area kosong di kanvas. Panel kanan menampilkan <b>Pengaturan layar</b>: pilih warna siap pakai, warna bebas, gradasi, atau unggah gambar latar dan atur cara gambar memenuhi layar (penuh, pas, atau ubin).', img: '09-latar.png', cap: 'Pengaturan latar layar' },
    { t: 'Di panel yang sama atur judul layar, transisi, tujuan pembelajaran yang dicakup, dan <b>catatan guru</b> yang hanya tampil di Mode Guru Pluto Player.' },
  ] },
  { id: 'teks', title: 'Teks dan suara (text-to-speech)', icon: '🔊', intro: 'Teks dapat dibacakan dengan suara Bahasa Indonesia, cocok untuk siswa yang baru belajar membaca atau kebutuhan khusus.', steps: [
    { t: 'Ketuk dua kali pada teks untuk mengetik langsung di kanvas. Atur huruf, ukuran (minimal 28 agar terbaca dari belakang kelas), warna, dan perataan di panel kanan.', img: '10-teks.png', cap: 'Properti teks dan tombol suara' },
    { t: 'Aktifkan <b>Tampilkan tombol dengarkan 🔊</b> agar siswa dapat mengetuk teks untuk mendengarnya. Atur kecepatan bicara. Suara memakai mesin suara bawaan perangkat (gratis, tanpa internet di sebagian besar IFP Android/Windows).' },
  ] },
  { id: 'media', title: 'Gambar, audio, dan video', icon: '🎬', intro: 'Semua berkas media disimpan di Pustaka Aset proyek dan ikut dikemas ke dalam Pluto Media sehingga bisa diputar tanpa internet.', steps: [
    { t: 'Buka tab <b>Aset</b> lalu klik <b>Unggah</b>, atau seret berkas dari komputer langsung ke kanvas. Isi <b>teks alternatif</b> untuk gambar dan <b>status hak</b> (milik sendiri, lisensi terbuka, izin tertulis, domain publik).', img: '11-aset.png', cap: 'Pustaka aset' },
    { t: 'Video maksimal 15 menit. Tambahkan <b>titik jeda</b> pada video agar pemutaran berhenti dan menampilkan pertanyaan pada detik tertentu.' },
  ] },
  { id: 'aktivitas', title: 'Aktivitas interaktif untuk IFP', icon: '🧩', intro: 'Aktivitas dirancang untuk dimainkan siswa langsung di layar IFP dengan sentuhan.', steps: [
    { t: 'Pilih <b>Aktivitas</b> di toolbar: <i>Kuis</i>, <i>Seret dan lepas</i>, <i>Pasangkan</i>, <i>Urutkan</i>, <i>Label gambar</i>, <i>Pecahan</i>, <i>Simulasi</i>, dan <i>Kolaborasi</i> (papan tempel untuk kelompok).', img: '12-aktivitas.png', cap: 'Pengaturan aktivitas seret dan lepas' },
    { t: 'Isi instruksi (bisa dibacakan), pilihan jawaban, umpan balik benar/salah, dan petunjuk. Area sentuh dibuat besar (minimal 80 piksel) agar mudah dijangkau siswa.' },
  ] },
  { id: 'ai', title: 'Asisten AI: dari dokumen menjadi draf materi', icon: '🤖', intro: 'Unggah buku, modul ajar, atau LKPD (PDF, DOCX, TXT), lalu minta AI menyusun draf materi multi-layar. Guru tetap memutuskan isi akhir.', steps: [
    { t: 'Buka tab <b>AI</b>, pilih tugas <b>Susun draf dari dokumen</b>, pilih dokumen sumber, jumlah layar, dan gaya penyajian, lalu klik <b>Buat draf</b>.', img: '13-ai.png', cap: 'Panel asisten AI' },
    { t: 'Periksa hasilnya. Klik <b>Terapkan</b> untuk menambahkan layar ke materi, atau <b>Tolak</b> bila tidak sesuai. Semua hasil AI berlabel draf dan dapat diedit seperti elemen biasa.', tips: ['AI juga dapat membuat soal, kerangka, narasi, dan memeriksa bahasa', 'Jika AI belum diaktifkan, hubungi admin platform'] },
  ] },
  { id: 'ifp', title: 'Mode IFP', icon: '🖐️', intro: 'Mode IFP memperbesar tombol dan toolbar agar nyaman disentuh jari ketika menyusun materi langsung di depan IFP.', steps: [
    { t: 'Klik tombol <b>🖐 IFP</b> di toolbar. Panel dapat dilipat untuk memberi ruang kanvas lebih luas. Semua fitur, termasuk seret-lepas, pena, cubit untuk zoom, dan menu, dapat dipakai dengan jari atau pena IFP.', img: '14-ifp.png', cap: 'Editor dalam Mode IFP' },
  ] },
  { id: 'pratinjau', title: 'Pratinjau dan uji coba', icon: '▶️', intro: 'Pratinjau menjalankan materi persis seperti di Pluto Player.', steps: [
    { t: 'Klik <b>▶ Pratinjau</b>. Coba semua tombol, audio, video, dan aktivitas. Tekan <b>Mode Guru</b> untuk melihat catatan guru, membuka kunci jawaban, mengulang aktivitas, memakai pengatur waktu, dan pemilih nama acak.', img: '15-pratinjau.png', cap: 'Pratinjau materi' },
  ] },
  { id: 'validasi', title: 'Validasi kesiapan', icon: '✅', intro: 'Pluto Studio memeriksa materi sebelum diekspor agar layak dipakai di IFP dan tanpa internet.', steps: [
    { t: 'Klik <b>Periksa</b>. Daftar temuan dibagi menjadi <b>Error</b> (wajib diperbaiki), <b>Peringatan</b> (perlu konfirmasi), dan <b>Saran</b>. Klik temuan untuk langsung menuju layar dan objek yang bermasalah.', img: '16-validasi.png', cap: 'Hasil validasi' },
    { t: 'Contoh pemeriksaan: teks terlalu kecil, kontras kurang, area sentuh terlalu kecil, aset tanpa status hak, tautan internet, video terlalu panjang, dan tujuan yang belum punya aktivitas.' },
  ] },
  { id: 'versi', title: 'Versi, tinjauan, dan ekspor Pluto Media', icon: '📦', intro: 'Versi terkunci tidak dapat diubah, sehingga yang ditinjau sama persis dengan yang diekspor.', steps: [
    { t: 'Di tab <b>Versi & Ekspor</b>, klik <b>Kunci versi</b>. Lalu klik <b>Ajukan tinjauan</b> agar penelaah atau admin sekolah memeriksanya.', img: '17-versi.png', cap: 'Daftar versi proyek' },
    { t: 'Penelaah membuka menu <b>Tinjauan</b>, mencoba pratinjau, lalu memilih <b>Setujui</b> atau <b>Perlu revisi</b> disertai catatan.', img: '18-tinjauan.png', cap: 'Antrean tinjauan' },
    { t: 'Setelah disetujui, klik <b>Ekspor .pluto</b>, lalu <b>Unduh</b>. Salin berkas .pluto ke flashdisk untuk dibawa ke IFP.' },
  ] },
  { id: 'marketplace', title: 'Mengirim ke Pluto Marketplace', icon: '🛒', intro: 'Materi yang sudah disetujui dapat dikirim langsung ke Pluto Marketplace untuk dibagikan gratis atau dijual ke guru dan sekolah lain. Fitur ini aktif bila admin mengisi alamat Marketplace di server.', steps: [
    { t: 'Sekali saja: buka Pluto Marketplace, masuk dengan akun guru kreator, buka <b>Akun › Profil kreator & Studio</b>, lalu tekan <b>Buat token</b> dan salin token (diawali <code>plmk_</code>). Di Studio, buka <b>Profil › Pluto Marketplace</b>, tempel token, lalu tekan <b>Hubungkan</b>.', img: '23-marketplace-hubung.png', cap: 'Profil Studio yang sudah terhubung ke Marketplace' },
    { t: 'Di tab <b>Versi, tinjauan & ekspor</b>, pastikan versi sudah <b>disetujui</b> dan sudah <b>diekspor</b> menjadi .pluto. Klik <b>🛒 Kirim ke Marketplace</b>, tulis catatan perubahan, centang pernyataan hak, lalu kirim.', img: '24-marketplace-kirim.png', cap: 'Mengirim versi ke Marketplace', tips: ['Semua aset dan sumber harus berstatus hak yang jelas (milik sendiri, izin tertulis, lisensi terbuka, atau domain publik). Sumber berstatus "kutipan wajar" atau "belum jelas" menahan pengiriman.', 'Bila materi yang sama sudah ada di Marketplace, kiriman masuk sebagai versi baru dari karya tersebut, sehingga pembeli lama mendapat pembaruan.'] },
    { t: 'Paket masuk sebagai <b>draf</b> di <b>Karya saya</b> Marketplace. Lengkapi info katalog, harga, gambar, dan halaman contoh di sana, lalu ajukan ke kurator. Di Studio, klik <b>⟳ Perbarui status</b> untuk melihat apakah materi sudah dikurasi dan terbit.', img: '25-marketplace-status.png', cap: 'Status Marketplace di daftar versi' },
  ] },
  { id: 'player', title: 'Memutar di IFP dengan Pluto Player', icon: '🖥️', intro: 'Pluto Player berjalan di browser IFP dan tetap bekerja tanpa internet setelah dibuka sekali.', steps: [
    { t: 'Di IFP, buka <b>/player</b> dari alamat Pluto Studio (sekali saja saat ada internet; tambahkan ke layar utama bila ditawarkan). Klik <b>Impor dari flashdisk</b> dan pilih berkas .pluto. Player memeriksa keutuhan paket sebelum menyimpannya.', img: '19-player.png', cap: 'Pustaka Pluto Player' },
    { t: 'Satu IFP dipakai banyak guru? Gunakan saringan <b>Kelas</b>, <b>Mapel</b>, dan <b>Guru</b>, atau ketik di kolom cari. Materi dikelompokkan per kelas, dan daftar <b>Baru dibuka</b> memudahkan melanjutkan. Tekan <b>✕ Hapus saringan</b> sebelum bergantian dengan guru lain. Tombol <b>Simpan semua ke perangkat</b> mengunduh semua contoh sekaligus.' },
    { t: 'Ketuk materi untuk memulai. Geser atau ketuk panah untuk berpindah layar. Mode Guru menyediakan catatan, kunci jawaban, pengatur waktu, dan pemilih nama acak.', img: '20-player-main.png', cap: 'Materi diputar di Pluto Player' },
  ] },
  { id: 'admin', title: 'Untuk admin sekolah', icon: '🏫', intro: 'Admin sekolah mengelola guru dan kode bergabung sekolahnya.', steps: [
    { t: 'Menu <b>Sekolah & Guru</b> menampilkan sekolah Anda, jumlah guru, dan kode bergabung. Klik <b>Kelola guru</b> untuk menyetujui pendaftar, mengubah peran, menonaktifkan akun, atau mengatur ulang kata sandi.', img: '21-sekolah.png', cap: 'Daftar sekolah' },
    { t: 'Peran yang tersedia: <b>Guru</b>, <b>Penelaah</b>, dan <b>Admin sekolah</b>.', img: '22-guru.png', cap: 'Kelola guru sekolah' },
  ] },
];

const zoom = ref<string | null>(null);
const broken = ref<Record<string, boolean>>({});
function go(id: string) { document.getElementById('g-' + id)?.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
</script>

<template>
  <div class="guide">
    <aside class="guide-toc">
      <h3>📘 Panduan Pengguna</h3>
      <a v-for="(s, i) in SECTIONS" :key="s.id" href="#" @click.prevent="go(s.id)">{{ i + 1 }}. {{ s.title }}</a>
    </aside>
    <div class="guide-body">
      <h1>Panduan Pengguna Pluto Studio</h1>
      <p class="acro-line"><b>PLUTO</b> = <b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline</p>
      <p class="lead">Panduan langkah demi langkah untuk guru: dari membuat materi, menyusun layar dengan seret dan lepas, memakai AI, hingga memutar Pluto Media di IFP kelas.</p>
      <section v-for="(s, i) in SECTIONS" :id="'g-' + s.id" :key="s.id" class="guide-sec">
        <h2><span class="gnum">{{ i + 1 }}</span> {{ s.icon }} {{ s.title }}</h2>
        <p class="muted">{{ s.intro }}</p>
        <div v-for="(st, j) in s.steps" :key="j" class="guide-step">
          <div class="gstep-n">{{ j + 1 }}</div>
          <div class="grow">
            <p v-html="st.t" />
            <ul v-if="st.tips" class="tips"><li v-for="tip in st.tips" :key="tip">💡 {{ tip }}</li></ul>
            <figure v-if="st.img && !broken[st.img]" class="shot" @click="zoom = st.img!">
              <img :src="'/panduan/' + st.img" :alt="st.cap" loading="lazy" @error="broken[st.img!] = true" />
              <figcaption>{{ st.cap }} · klik untuk memperbesar</figcaption>
            </figure>
          </div>
        </div>
      </section>
      <p class="muted small">Butuh bantuan lebih lanjut? Hubungi admin sekolah Anda atau tim Pluto Edukasi.</p>
    </div>
    <div v-if="zoom" class="modal zoom" @click="zoom = null"><img :src="'/panduan/' + zoom" alt="" /></div>
  </div>
</template>
