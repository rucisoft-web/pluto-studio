# Panduan Instalasi Pluto Studio di cPanel (pluto-edukasi.com)

Paket ini sudah siap pakai: folder `vendor/` (PHP) dan `public/build/` (Vue + TypeScript yang sudah dikompilasi) sudah disertakan. **Server tidak perlu Node.js, npm, maupun Composer.**

---


> **Baru di v1.2:** setiap halaman kini memuat tautan ke situs induk **Pluto Edukasi** (https://pluto-edukasi.com) di header dan footer. Alamatnya diatur lewat `PLUTO_EDUKASI_URL` di `.env`; bila baris ini tidak ada, otomatis memakai https://pluto-edukasi.com. Setelah mengubahnya, jalankan `php artisan config:cache`. Tidak ada migrasi database untuk perubahan ini.

## 1. Kebutuhan server

| Kebutuhan | Keterangan |
|---|---|
| PHP | **8.3 atau lebih baru** (atur di cPanel › *MultiPHP Manager* / *Select PHP Version*) |
| Ekstensi PHP | `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `zip`, `curl`, `dom`, `gd` (biasanya sudah aktif) |
| Database | MySQL 5.7+ atau MariaDB 10.3+ |
| Akses | Terminal cPanel (atau SSH) |

Cek versi PHP di Terminal cPanel:

```bash
php -v
```

Bila yang muncul bukan 8.3, gunakan perintah PHP versi lengkap, misalnya `/opt/cpanel/ea-php83/root/usr/bin/php` (atau `/usr/local/bin/ea-php83`). Ganti `php` di semua perintah di bawah dengan jalur itu.

---

## 2. Buat subdomain

Contoh memakai **studio.pluto-edukasi.com**.

1. cPanel › **Domains** › **Create A New Domain**.
2. Isi `studio.pluto-edukasi.com`.
3. Hapus centang *Share document root*. Isi **Document Root** dengan:
   ```
   pluto-studio/public
   ```
   Folder `public` adalah satu-satunya bagian aplikasi yang boleh dibuka dari internet.
4. Aktifkan SSL di cPanel › **SSL/TLS Status** › *Run AutoSSL*.

> Bila document root tidak bisa diarahkan ke `public/`, berkas `.htaccess` di folder utama paket sudah disiapkan. Berkas itu meneruskan semua permintaan ke `public/` dan memblokir `.env`, `vendor`, `storage`, dan folder internal lainnya. Cara ini hanya cadangan. Cara yang dianjurkan tetap mengarahkan document root ke `public/`.

---

## 3. Unggah dan ekstrak

1. cPanel › **File Manager** › masuk ke folder home (`/home/AKUNCPANEL`).
2. **Upload** `pluto-studio-v1.3.zip`.
3. Klik kanan › **Extract**. Hasilnya folder `pluto-studio/`.

Atau lewat Terminal:

```bash
cd ~
unzip pluto-studio-v1.3.zip
```

---

## 4. Buat database

1. cPanel › **MySQL® Databases**.
2. Buat database, misalnya `pluto`. Nama lengkapnya menjadi `AKUNCPANEL_pluto`.
3. Buat user, misalnya `pluto`, dengan kata sandi yang kuat. Nama lengkapnya menjadi `AKUNCPANEL_pluto`.
4. **Add User To Database** › centang **ALL PRIVILEGES**.

---

## 5. Atur `.env`

```bash
cd ~/pluto-studio
cp .env.example .env
nano .env
```

Ubah minimal baris berikut:

```ini
APP_URL=https://studio.pluto-edukasi.com
# Tautan ke situs induk Pluto Edukasi (tampil di header & footer)
PLUTO_EDUKASI_URL=https://pluto-edukasi.com

DB_DATABASE=AKUNCPANEL_pluto
DB_USERNAME=AKUNCPANEL_pluto
DB_PASSWORD=kata-sandi-database

# Opsional, untuk asisten AI (Claude). Kosongkan bila belum dipakai.
ANTHROPIC_API_KEY=sk-ant-...

# Opsional (v1.1): alamat Pluto Marketplace agar guru dapat "Kirim ke Marketplace".
PLUTO_MARKETPLACE_URL=https://market.pluto-edukasi.com
```

Simpan dengan `Ctrl+O`, `Enter`, lalu `Ctrl+X`.

Buat kunci aplikasi:

```bash
php artisan key:generate --force
```

> **Keamanan:** kunci `ANTHROPIC_API_KEY` hanya disimpan di `.env` di server. Kunci ini tidak pernah dikirim ke browser guru. Jangan bagikan berkas `.env`.

---

## 6. Izin folder

```bash
cd ~/pluto-studio
chmod -R 775 storage bootstrap/cache
```

---

## 7. Buat tabel dan data

### Pilihan A: dengan data contoh (dianjurkan untuk uji coba)

```bash
php artisan migrate --seed --force
```

Isi data contoh:

- 3 sekolah, masing-masing dengan 7 guru:
  - SDN Harapan Bangsa (Bandung)
  - SD Muhammadiyah Cendekia (Yogyakarta)
  - SDN Tunas Nusantara (Makassar)
- **20 Pluto Media** yang sudah ditelaah, disetujui, dan diekspor. Semuanya disusun atas nama guru-guru contoh, terdiri dari 8–10 layar, dan memakai fitur IFP (seret-lepas, pasangkan, urutkan, simulasi, kuis, tantangan antarkelompok, papan tulis, dan suara Bahasa Indonesia):

| Kelas | Materi |
|---|---|
| 1 | Mengenal Huruf Vokal (B. Indonesia) · Penjumlahan sampai 20 (Matematika) · Gerak Dasar Lokomotor (PJOK) |
| 2 | Colors and Shapes (B. Inggris) · Aturan di Rumah dan Sekolah (Pend. Pancasila) · Warna Primer dan Sekunder (Seni Budaya) |
| 3 | Perkalian sebagai Penjumlahan Berulang (Matematika) · Bagian Tubuh Tumbuhan (IPAS) · Kata Benda, Kata Kerja, dan Kata Sifat (B. Indonesia) |
| 4 | Mengenal Pecahan (Matematika) · Gaya di Sekitar Kita (IPAS) · Makna Sila-Sila Pancasila (Pend. Pancasila) |
| 5 | Keragaman Budaya Indonesia (IPAS, aspek IPS) · Menentukan Ide Pokok Paragraf (B. Indonesia) · Luas Persegi Panjang dan Segitiga (Matematika) · Permainan Tradisional Nusantara (Muatan Lokal) |
| 6 | Sistem Tata Surya (IPAS, aspek IPA) · Lingkaran: Keliling dan Luas (Matematika) · Rangkaian Listrik Sederhana (IPAS) · My Daily Activities (B. Inggris) |

  Kedua puluh berkas `.pluto` juga tersedia di Pluto Player (`/player` › *Contoh materi*).
- Beberapa draf dengan status yang berbeda-beda.

Proses ini butuh sekitar 10 sampai 30 detik.

### Pilihan B: instalasi bersih (tanpa data contoh)

```bash
php artisan migrate --force
php artisan pluto:admin admin@rucisoft.id "Admin Pluto"
```

Perintah kedua meminta kata sandi. Setelah itu, masuk sebagai admin dan buat sekolah pertama di menu **Sekolah & Guru**.

> Perintah `pluto:admin` juga bisa dipakai kapan saja untuk mereset kata sandi admin.

---

## 8. Optimasi produksi

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

> Setiap kali `.env` diubah, jalankan ulang `php artisan config:cache`.

---

## 9. Batas ukuran unggahan

Berkas `public/.user.ini` sudah mengatur batas berikut:

- `upload_max_filesize = 512M`
- `post_max_size = 520M`

Batas ini cukup untuk video pembelajaran. Bila tidak berpengaruh, atur lewat cPanel › **MultiPHP INI Editor** › pilih domain, lalu isi:

| Opsi | Nilai |
|---|---|
| `upload_max_filesize` | `512M` |
| `post_max_size` | `520M` |
| `memory_limit` | `512M` |
| `max_execution_time` | `300` |

---

## 10. Cron (dianjurkan)

cPanel › **Cron Jobs** › *Once Per Minute* (`* * * * *`). Isi perintah:

```bash
cd /home/AKUNCPANEL/pluto-studio && php artisan schedule:run >> /dev/null 2>&1
```

Secara bawaan, `QUEUE_CONNECTION=sync`, artinya AI dan ekspor langsung diproses saat diminta. Bila proses AI sering terputus karena batas waktu hosting:

1. Ubah ke `QUEUE_CONNECTION=database`.
2. Jalankan `php artisan config:cache`.

Antrean akan dikerjakan oleh cron di atas.

---

## 11. Uji coba

Buka `https://studio.pluto-edukasi.com`.

| Halaman | Alamat |
|---|---|
| Landing page | `/` |
| Masuk | `/masuk` |
| Pluto Studio | `/studio` |
| Pluto Player (untuk IFP, bisa offline) | `/player` |

### Akun contoh (bila memakai Pilihan A)

Di halaman **Masuk** ada panel **Coba sebagai…**: pilih peran (Admin platform, Kurator, Admin sekolah, Penelaah, Guru), pilih akun, lalu klik **Masuk**. Email dan kata sandi terisi otomatis. Panel ini aktif bila `.env` berisi `PLUTO_DEMO_LOGIN=true` (bawaan di `.env.example`). Setelah masa uji coba, ubah ke `PLUTO_DEMO_LOGIN=false` lalu jalankan `php artisan config:cache`.

Semua akun memakai kata sandi **`PlutoDemo2026`**.

| Peran | Email |
|---|---|
| Admin platform | admin@pluto-demo.id |
| Kurator | kurator@pluto-demo.id |
| Admin sekolah (SDN Harapan Bangsa) | siti.rahmawati@sdnharapan.sch.id |
| Penelaah (SDN Harapan Bangsa) | ahmad.fauzi@sdnharapan.sch.id |
| Guru Matematika Kelas 4 | rina.kartika@sdnharapan.sch.id |

Daftar lengkap ada di menu **Sekolah & Guru** saat masuk sebagai admin.

Kode bergabung sekolah untuk mendaftar sebagai guru baru:

- `HARAPAN1`
- `CENDEKIA`
- `TUNASNUS`

> **Penting setelah uji coba:** matikan panel demo (`PLUTO_DEMO_LOGIN=false`) dan ganti kata sandi semua akun contoh. Caranya: menu **Sekolah & Guru** › *Reset sandi*, dan `php artisan pluto:admin admin@pluto-demo.id`. Cara lain: kosongkan data dengan `php artisan migrate:fresh --force` lalu buat admin dengan `pluto:admin`.
>
> Folder `public/contoh/` berisi 3 berkas `.pluto` contoh yang ditampilkan di Pluto Player. Hapus folder itu bila tidak ingin contoh tersebut tampil.

---

## 12. Memakai di IFP

1. Di IFP, buka `https://studio.pluto-edukasi.com/player` satu kali saat ada internet. Bila ditawari, pilih *Tambahkan ke layar utama*.
2. Salin berkas `.pluto` hasil ekspor ke flashdisk.
3. Di Player, klik **Impor dari flashdisk**.
4. Setelah diimpor, materi bisa diputar **tanpa internet**.
5. Satu IFP bisa dipakai banyak guru. Pustaka Player bisa disaring menurut **kelas**, **mata pelajaran**, dan **guru**, dilengkapi kolom cari. Tombol **Simpan semua ke perangkat** mengunduh semua materi contoh sekaligus.

Untuk menyusun materi langsung di IFP, buka editor lalu tekan tombol **🖐 IFP**. Tombol dan panel akan membesar dan siap dipakai dengan jari atau pena.

---

## 13. Memperbarui instalasi yang sudah ada (misalnya dari v1.0 ke v1.1)

Data guru, materi, dan unggahan tetap aman. Zip tidak berisi `.env` dan isi `storage/`.

```bash
cd ~
unzip -oq pluto-studio-v1.3.zip -d ~/pluto-baru
cd ~/pluto-studio
php artisan down
cp -a ~/pluto-baru/pluto-studio/. ~/pluto-studio/
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
rm -rf ~/pluto-baru
```

### Ke Pluto Studio v1.3: tema dan logo seragam

Ikuti langkah pembaruan di atas dengan `pluto-studio-v1.3.zip`. Versi ini menyeragamkan tampilan dengan seluruh ekosistem Pluto Edukasi: logo P putih di kotak gradasi biru dengan titik emas, warna navy `#0A3F7A`, biru `#0A6CC2`, biru muda `#009DDC`, dan emas `#FDB913`. Logo di header, favicon, dan ikon aplikasi (192/512 px) memakai berkas `public/pluto-icon.svg` yang sama di kelima aplikasi. Data dan pengaturan tidak berubah.

Setelah memperbarui, jalankan `php artisan view:cache`. Bila browser masih menampilkan logo atau warna lama, muat ulang paksa (Ctrl+F5). IFP yang memasang aplikasi sebagai ikon di layar memperbarui ikonnya saat online berikutnya; bila ikon lama tetap tampil, hapus lalu pasang ulang pintasannya.


`php artisan migrate --force` wajib dijalankan saat naik ke v1.1 karena ada kolom baru untuk sambungan Marketplace.

Untuk menambahkan **17 materi contoh baru** ke instalasi yang sudah memakai data contoh (tanpa menghapus data lain), jalankan:

```bash
php artisan db:seed --class=MateriTambahanSeeder --force
```

Perintah ini aman diulang. Materi contoh dengan judul yang sama akan diganti, dan daftar contoh di Pluto Player diperbarui menjadi 20 materi.

---

## 14. Menghubungkan ke Pluto Marketplace (v1.1)

Dengan sambungan ini, guru menekan **🛒 Kirim ke Marketplace** di Studio, lalu berkas .pluto versi yang sudah disetujui langsung masuk sebagai draf di **Karya saya** Pluto Marketplace.

1. Pasang Pluto Marketplace lebih dulu (lihat panduan instalasi Marketplace), misalnya di `https://market.pluto-edukasi.com`.
2. Di `~/pluto-studio/.env` isi:
   ```ini
   PLUTO_MARKETPLACE_URL=https://market.pluto-edukasi.com
   ```
   lalu jalankan `php artisan config:cache`.
3. Setiap guru menghubungkan akunnya sendiri, sekali saja:
   - Di Marketplace: **Akun › Profil kreator & Studio › Buat token**, lalu salin token `plmk_…`.
   - Di Studio: **Profil › Pluto Marketplace**, tempel token, lalu tekan **Hubungkan**. Studio menguji token ke Marketplace sebelum menyimpannya (terenkripsi).
4. Uji: buka materi yang sudah disetujui dan diekspor, buka tab **Versi, tinjauan & ekspor**, lalu tekan **Kirim ke Marketplace**.

Catatan:
- Bila `PLUTO_MARKETPLACE_URL` dikosongkan, Studio bekerja seperti v1.0 (pengajuan publikasi internal).
- Server Studio harus dapat menghubungi alamat Marketplace lewat HTTPS. Bila keduanya di akun cPanel yang sama, ini biasanya langsung berjalan.
- Data contoh Studio dan Marketplace sudah saling cocok: materi contoh "Mengenal Pecahan" milik Rina Kartika di Studio akan masuk sebagai **versi baru** karya yang sama di Marketplace.

---

## Mengatasi masalah

| Gejala | Solusi |
|---|---|
| Error 500 | Lihat `storage/logs/laravel-*.log`. Periksa izin `storage` dan `bootstrap/cache`, lalu jalankan `php artisan config:clear`. |
| Halaman putih atau CSS hilang | Pastikan document root mengarah ke `pluto-studio/public` dan folder `public/build` ikut terunggah. |
| "419 Page Expired" saat masuk | `APP_URL` harus sama persis dengan alamat yang dibuka (https). Jalankan `php artisan config:cache`. |
| Unggah video gagal | Naikkan `upload_max_filesize` dan `post_max_size` (langkah 9). |
| Panel AI berkata "belum diaktifkan" | Isi `ANTHROPIC_API_KEY` di `.env`, lalu jalankan `php artisan config:cache`. |
| "Marketplace tidak dapat dihubungi" | Periksa `PLUTO_MARKETPLACE_URL` (harus https dan tanpa garis miring di akhir), lalu jalankan `php artisan config:cache`. |
| "Token tidak dikenali Marketplace" | Buat token baru di Marketplace (token lama otomatis tidak berlaku), lalu hubungkan ulang di Profil Studio. |
| `php artisan` memakai PHP versi lama | Pakai jalur PHP 8.3 lengkap (lihat langkah 1). |

---

Pluto Studio · Ekosistem Pluto Edukasi (Perangkat LUnak Tutorial Online) · powered by rucisoft.id
