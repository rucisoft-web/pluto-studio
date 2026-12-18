<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\ProjectCollaborator;
use App\Models\ProjectSource;
use App\Models\School;
use App\Models\User;

/**
 * 17 Pluto Media tambahan (kelas 1–6, berbagai mapel) yang disusun oleh guru-guru data contoh.
 * Aman dijalankan ulang: materi dengan judul yang sama di sekolah yang sama diganti.
 *
 *   php artisan db:seed --class=MateriTambahanSeeder --force
 */
class MateriTambahanSeeder extends DemoSeeder
{
    /** [indeks sekolah, nama guru] sesuai DemoSeeder */
    private const SCHOOLS = ['90000001', '90000002', '90000003'];

    public function run(): void
    {
        $this->command?->info('Menyusun 17 Pluto Media tambahan…');
        $made = [];
        foreach ($this->specs() as $s) {
            $school = School::where('npsn', self::SCHOOLS[$s['school']])->first();
            $owner = User::where('email', $s['owner'])->first();
            $reviewer = User::where('email', $s['reviewer'])->first();
            if (! $school || ! $owner || ! $reviewer) {
                $this->command?->warn('  Lewati "'.$s['title'].'": data sekolah/guru contoh belum ada. Jalankan DemoSeeder dulu.');
                continue;
            }
            $p = $this->lesson($school, $owner, $s);
            $this->publishFlow($p, $owner, $reviewer);
            $made[] = $p;
        }
        $this->writeAllSamples();
        $this->command?->info('Selesai: '.count($made).' materi tambahan.');
    }

    /** Tulis ulang public/contoh dengan semua Pluto Media contoh yang berhasil diekspor. */
    protected function writeAllSamples(): void
    {
        $emails = array_merge(...array_map(fn ($d) => User::where('email', 'like', '%@'.$d)->pluck('id')->all(), config('pluto.demo_domains')));
        $projects = Project::whereIn('owner_id', $emails)->where('status', 'siap_ekspor')->orderBy('grade')->orderBy('subject')->get()->all();
        $this->writeSampleIndex($projects);
    }

    // ---------------------------------------------------------------- penyusun materi

    private function lesson(School $school, User $owner, array $s): Project
    {
        $g = $s['grade'];
        $p = $this->newProject($school, $owner, [
            'title' => $s['title'], 'grade' => $g, 'phase' => $g <= 2 ? 'A' : ($g <= 4 ? 'B' : 'C'), 'subject' => $s['subject'], 'topic' => $s['topic'],
            'description' => $s['desc'], 'duration_minutes' => $s['min'] ?? 70, 'prerequisites' => $s['pre'] ?? null,
        ]);
        if (! empty($s['collab']) && ($c = User::where('email', $s['collab'])->first())) {
            ProjectCollaborator::create(['project_id' => $p->id, 'user_id' => $c->id]);
        }
        $obj = $this->objectives($p, array_map(fn ($o, $i) => ['TP '.$g.'.'.($i + 1), $o[0], $o[1]], $s['obj'], array_keys($s['obj'])));
        ProjectSource::create(['project_id' => $p->id, 'kind' => 'buku', 'title' => $s['book'], 'author' => 'Kemendikbudristek', 'publisher' => 'Pusat Perbukuan', 'edition' => '2022', 'rights' => 'kutipan_wajar', 'attribution' => 'Rujukan capaian dan konsep; teks, contoh, dan soal disusun ulang oleh guru.']);

        $A = $s['color'];
        $soft = $s['soft'];
        $all = $obj;
        $o = fn (int $i) => [$obj[min($i, count($obj) - 1)]];
        $img = ! empty($s['image']) ? $this->asset($s['image'][0], $s['image'][1]) : null;
        $audio = ! empty($s['audio']) ? $this->asset($s['audio'][0], $s['audio'][1]) : null;

        // 1. Pembukaan
        $intro = [
            $this->title($s['emoji'].' '.$s['title'], $A),
            $this->t($s['intro'], 140, 210, 980, 420, ['fontSize' => $g <= 2 ? 44 : 40, 'speak' => true, 'bg' => '#FFFFFF', 'radius' => 24], 'Pengantar'),
            $img
                ? $this->c('image', 1180, 190, 600, 600, ['asset' => $img, 'alt' => $s['image'][1], 'fit' => 'contain', 'radius' => 24, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Gambar pembuka', ['anim' => 'zoom'])
                : $this->c('shape', 1220, 200, 520, 520, ['shape' => 'ellipse', 'fill' => '#FFFFFF', 'stroke' => $A, 'strokeWidth' => 10, 'radius' => 0, 'label' => $s['emoji'], 'labelColor' => $A, 'labelSize' => 220], 'Ilustrasi', ['anim' => 'zoom', 'shadow' => true]),
            $this->tts($s['intro'], 140, 670),
            $this->c('shape', 560, 670, 560, 100, ['shape' => 'rect', 'fill' => $A, 'stroke' => $A, 'strokeWidth' => 0, 'radius' => 24, 'label' => $s['subject'].' · Kelas '.$g, 'labelColor' => '#FFFFFF', 'labelSize' => 32], 'Label kelas'),
            $this->btn('Mulai belajar ▶', 'next', 1440, 880, 360, 110, ['bg' => '#E2A021', 'color' => '#13254B'], 'Tombol mulai'),
        ];
        if ($audio) {
            $intro[] = $this->c('audio', 140, 800, 980, 150, ['asset' => $audio, 'label' => $s['audio'][1], 'autoplay' => false, 'transcript' => $s['audio'][2], 'bg' => '#FFFFFF', 'color' => '#13254B'], 'Audio pembuka', ['shadow' => true]);
        }
        $pages = [['title' => 'Pembukaan', 'min' => 5, 'bg' => $this->bg($soft), 'obj' => $o(0), 'notes' => $s['notes'][0] ?? "Apersepsi: hubungkan topik dengan pengalaman siswa.\nKetuk tombol Dengarkan agar siswa menyimak pengantar.", 'c' => $intro]];

        // 2. Konsep + kartu balik + contoh tersembunyi
        $hidden = $this->t($s['extra'], 140, 740, 880, 150, ['fontSize' => 30, 'bg' => '#FFF4D6', 'radius' => 20], 'Contoh tersembunyi', ['hidden' => true, 'anim' => 'zoom']);
        $cards = [];
        foreach ($s['cards'] as $i => [$front, $back]) {
            $cards[] = $this->c('card', 140 + $i * 560, 410, 520, 300, ['title' => $front, 'bg' => $i % 2 ? '#FFF4D6' : '#FFFFFF', 'color' => '#13254B', 'fontSize' => 34, 'flip' => true, 'back' => $back, 'backBg' => $A, 'radius' => 24], 'Kartu '.($i + 1), ['shadow' => true]);
        }
        $pages[] = ['title' => $s['conceptTitle'], 'min' => 8, 'bg' => $this->bg('#FFFFFF'), 'obj' => $o(0), 'notes' => $s['notes'][1] ?? 'Minta siswa bergiliran menyentuh kartu lalu menjelaskan isinya dengan kata-kata sendiri. Tombol "Contoh lain" memunculkan contoh tambahan.', 'c' => array_merge([
            $this->title($s['conceptTitle'], $A),
            $this->t($s['concept'], 140, 180, 1640, 210, ['fontSize' => 38, 'speak' => true], 'Penjelasan'),
        ], $cards, [$hidden, $this->btn('💡 Contoh lain', 'toggle', 1060, 900, 360, 100, ['target' => $hidden['id'], 'bg' => '#0B7C75'], 'Tombol contoh'), $this->next()])];

        // 3. Kelompokkan (seret dan lepas)
        $palette = ['#1769C2', '#0B7C75', '#B3475F', '#7A4FB5'];
        $targets = array_map(fn ($l, $i) => ['id' => 't'.($i + 1), 'label' => $l, 'color' => $palette[$i % 4]], $s['dd']['targets'], array_keys($s['dd']['targets']));
        $items = array_map(fn ($it, $i) => ['id' => 'i'.($i + 1), 'label' => $it[0], 'target' => 't'.($it[1] + 1)], $s['dd']['items'], array_keys($s['dd']['items']));
        $pages[] = ['title' => $s['dd']['title'], 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg($soft), 'obj' => $o(1), 'notes' => 'Siswa bergiliran maju menyeret satu kartu dengan jari. Bila salah, minta teman memberi alasan sebelum mencoba lagi.', 'c' => [
            $this->title($s['dd']['title'], $A),
            $this->act(['template' => 'dragdrop', 'instruction' => $s['dd']['instruction'], 'targets' => $targets, 'items' => $items, 'hint' => $s['dd']['hint']], 160, 190, 1600, 790, 'Seret dan lepas'),
        ]];

        // 4. Pasangkan
        $pages[] = ['title' => $s['match']['title'], 'kind' => 'aktivitas', 'min' => 7, 'bg' => $this->bg('#FFFFFF'), 'obj' => $o(1), 'notes' => 'Aktivitas berpasangan: satu siswa menyentuh kartu kiri, temannya menyentuh pasangannya.', 'c' => [
            $this->title($s['match']['title'], $A),
            $this->act(['template' => 'match', 'instruction' => 'Sentuh kartu di kiri, lalu sentuh pasangannya di kanan.', 'shuffle' => true, 'timeLimit' => $g >= 4 ? 120 : 0,
                'pairs' => array_map(fn ($pr) => ['left' => $pr[0], 'right' => $pr[1]], $s['match']['pairs'])], 160, 190, 1600, 800, 'Pasangkan'),
        ]];

        // 5. Urutkan (opsional)
        if (! empty($s['seq'])) {
            $horizontal = count($s['seq']['items']) <= 6 && max(array_map('mb_strlen', $s['seq']['items'])) <= 22;
            $pages[] = ['title' => $s['seq']['title'], 'kind' => 'aktivitas', 'min' => 6, 'bg' => $this->bg($soft), 'obj' => $o(1), 'notes' => 'Ajak siswa membacakan urutan yang sudah benar bersama-sama.', 'c' => [
                $this->title($s['seq']['title'], $A),
                $this->act(['template' => 'sequence', 'instruction' => $s['seq']['instruction'], 'direction' => $horizontal ? 'horizontal' : 'vertical', 'items' => $s['seq']['items'], 'hint' => $s['seq']['hint'] ?? '', 'bg' => 'rgba(255,255,255,.95)'],
                    $horizontal ? 120 : 260, $horizontal ? 220 : 190, $horizontal ? 1680 : 1400, $horizontal ? 600 : 800, 'Urutkan'),
            ]];
        }

        // 6. Simulasi (opsional)
        if (! empty($s['sim'])) {
            $sim = $s['sim'];
            $pages[] = ['title' => $sim['title'], 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg('#FFFFFF'), 'obj' => $o(2), 'notes' => 'Minta siswa menebak hasilnya dulu sebelum menggeser. Catat dugaan di papan, lalu buktikan dengan simulasi.', 'c' => [
                $this->title($sim['title'], $A),
                $this->act(['template' => 'simulation', 'instruction' => $sim['instruction'],
                    'variables' => array_map(fn ($v) => ['name' => $v[0], 'label' => $v[1], 'min' => $v[2], 'max' => $v[3], 'step' => $v[4], 'value' => $v[5], 'unit' => $v[6] ?? ''], $sim['vars']),
                    'formula' => $sim['formula'], 'outputLabel' => $sim['out'], 'outputUnit' => $sim['unit'] ?? '', 'color' => $A, 'reflection' => $sim['reflection']], 160, 190, 1600, 680, 'Simulasi'),
                $this->next(),
            ]];
        }

        // 7. Kuis
        $q = fn (array $x) => $this->q($x[0], $x[1], $x[2], $x[3] ?? [], $x[4] ?? '');
        $pages[] = ['title' => 'Kuis', 'kind' => 'aktivitas', 'min' => 10, 'bg' => $this->bg('#EEF4FD'), 'obj' => $all, 'notes' => 'Kerjakan bersama. Gunakan pemilih nama acak di Mode Guru untuk memilih siswa yang menjawab.', 'c' => [
            $this->title('Kuis: '.$s['short'], $A),
            $this->act(['template' => 'quiz', 'instruction' => 'Pilih jawaban yang benar, lalu tekan Periksa.', 'shuffle' => false, 'showScore' => true, 'questions' => array_map($q, $s['quiz'])], 160, 190, 1600, 800, 'Kuis'),
        ]];

        // 8. Tantangan antarkelompok
        $pages[] = ['title' => 'Tantangan antarkelompok', 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg($soft), 'obj' => $all, 'notes' => 'Bagi kelas menjadi dua tim. Perwakilan tim bergantian menjawab langsung di IFP.', 'c' => [
            $this->title('Tantangan antarkelompok 🏆', $A),
            $this->act(['template' => 'collab', 'instruction' => 'Tim bergantian menjawab. Jawaban benar mendapat 1 poin.', 'teams' => $s['teams'] ?? ['Tim Merah', 'Tim Biru'], 'questions' => array_map($q, $s['collabQ'])], 160, 190, 1600, 800, 'Kolaborasi'),
        ]];

        // 9. Papan tulis
        $pages[] = ['title' => 'Ayo berkarya', 'kind' => 'aktivitas', 'min' => 6, 'bg' => $this->bg('#FFFFFF'), 'obj' => $o(2), 'notes' => 'Siswa bergantian menulis atau menggambar di papan. Gunakan warna berbeda untuk tiap siswa.', 'c' => [
            $this->title('Ayo berkarya ✏️', $A),
            $this->t($s['board'], 140, 180, 1640, 110, ['fontSize' => 34], 'Petunjuk'),
            $this->c('whiteboard', 140, 300, 1640, 700, ['bg' => '#FFFFFF', 'colors' => ['#13254B', '#E23D3D', '#1769C2', '#14A39A', '#E2A021'], 'width' => 8], 'Papan tulis'),
        ]];

        // 10. Kesimpulan
        $sum = "• ".implode("\n• ", $s['summary']);
        $pages[] = ['title' => 'Kesimpulan', 'kind' => 'penutup', 'min' => 5, 'bg' => $this->bg($A, null, 'linear-gradient(160deg,#13254B 0%,'.$A.' 100%)'), 'obj' => $all, 'notes' => 'Ajak siswa membacakan kesimpulan bersama. Tanyakan bagian yang masih sulit sebagai bahan pertemuan berikutnya.', 'c' => [
            $this->title('Apa yang sudah kita pelajari?', '#FFFFFF'),
            $this->t($sum, 140, 210, 1640, 460, ['fontSize' => 40, 'color' => '#FFFFFF', 'speak' => true, 'lineHeight' => 1.5], 'Kesimpulan'),
            $this->tts(implode(' ', $s['summary']), 140, 720, 420),
            $this->btn('↺ Ulang dari awal', 'first', 1440, 880, 360, 110, ['bg' => '#E2A021', 'color' => '#13254B'], 'Tombol ulang'),
        ]];

        $this->pages($p, $pages);
        return $p;
    }

    // ---------------------------------------------------------------- isi materi

    private function specs(): array
    {
        $H = '@sdnharapan.sch.id';
        $C = '@sdcendekia.sch.id';
        $T = '@sdntunas.sch.id';
        $B = fn (string $mapel, int $k) => 'Buku Siswa '.$mapel.' untuk SD/MI Kelas '.['', 'I', 'II', 'III', 'IV', 'V', 'VI'][$k].' (Kurikulum Merdeka)';

        return [
            // ===== KELAS 1
            [
                'school' => 0, 'owner' => 'yohanes.pratama'.$H, 'reviewer' => 'ahmad.fauzi'.$H, 'collab' => 'nur.aini'.$H,
                'title' => 'Mengenal Huruf Vokal', 'short' => 'huruf vokal', 'subject' => 'Bahasa Indonesia', 'grade' => 1, 'topic' => 'Huruf vokal a, i, u, e, o',
                'desc' => 'Siswa mengenal lima huruf vokal melalui nama benda di sekitar, mendengarkan bunyinya, dan mengelompokkan kata berdasarkan huruf awal.',
                'book' => $B('Bahasa Indonesia', 1), 'emoji' => '🔤', 'color' => '#1769C2', 'soft' => '#EEF5FF',
                'obj' => [['Mengenal bentuk dan bunyi huruf vokal a, i, u, e, o.', 'Siswa dapat menunjuk dan melafalkan lima huruf vokal.'], ['Menentukan huruf vokal di awal nama benda.', 'Siswa dapat mengelompokkan kata berdasarkan huruf vokal awal.'], ['Menulis huruf vokal dengan benar.', 'Siswa dapat menulis a, i, u, e, o di papan.']],
                'intro' => 'Halo anak-anak! Dengarkan baik-baik: a, i, u, e, o. Lima huruf ini disebut huruf vokal. Huruf vokal ada di hampir semua kata. Ayo kita kenali bersama!',
                'conceptTitle' => 'Lima huruf vokal', 'concept' => 'Huruf vokal ada lima: A, I, U, E, O. Coba ucapkan dengan mulut terbuka lebar: aaa, iii, uuu, eee, ooo.',
                'cards' => [['A seperti …', 'A untuk Ayam 🐔'], ['I seperti …', 'I untuk Ikan 🐟'], ['U seperti …', 'U untuk Ular 🐍']],
                'extra' => "E untuk Ember 🪣\nO untuk Obat 💊",
                'dd' => ['title' => 'Huruf awal apa?', 'instruction' => 'Seret gambar benda ke huruf awal namanya.', 'targets' => ['A', 'I', 'U', 'O'], 'hint' => 'Ucapkan nama bendanya pelan-pelan. Dengarkan bunyi pertama.',
                    'items' => [['🐔 Ayam', 0], ['🍍 Anggur', 0], ['🐟 Ikan', 1], ['🧂 Ibu', 1], ['🐍 Ular', 2], ['🦐 Udang', 2], ['💊 Obat', 3], ['🛵 Ojek', 3]]],
                'match' => ['title' => 'Pasangkan huruf besar dan kecil', 'pairs' => [['A', 'a'], ['I', 'i'], ['U', 'u'], ['E', 'e'], ['O', 'o']]],
                'seq' => ['title' => 'Urutkan huruf vokal', 'instruction' => 'Susun huruf vokal sesuai urutan yang kita nyanyikan.', 'items' => ['A', 'I', 'U', 'E', 'O'], 'hint' => 'Ingat lagunya: a – i – u – e – o.'],
                'quiz' => [
                    ['pilihan', 'Manakah yang termasuk huruf vokal?', 2, ['B', 'K', 'E', 'M'], 'Huruf vokal adalah a, i, u, e, o.'],
                    ['pilihan', 'Kata "ikan" diawali huruf …', 1, ['a', 'i', 'u'], 'Ikan dimulai dengan bunyi i.'],
                    ['benar_salah', 'Huruf vokal ada lima.', true, [], 'Benar: a, i, u, e, o.'],
                    ['pilihan', 'Kata "ular" diawali huruf …', 2, ['o', 'e', 'u'], 'Ular dimulai dengan bunyi u.'],
                ],
                'collabQ' => [['benar_salah', 'Huruf B termasuk huruf vokal.', false, [], 'B adalah huruf konsonan.'], ['pilihan', 'Kata "ember" diawali huruf …', 0, ['e', 'a', 'o'], 'Ember dimulai dengan e.'], ['pilihan', 'Huruf vokal terakhir adalah …', 1, ['u', 'o', 'e'], 'Urutannya a, i, u, e, o.']],
                'board' => 'Tulislah huruf vokal a, i, u, e, o dengan rapi. Lalu gambar satu benda yang namanya diawali huruf vokal.',
                'summary' => ['Huruf vokal ada lima: a, i, u, e, o.', 'Setiap kata hampir selalu memiliki huruf vokal.', 'Kita bisa menentukan huruf awal dengan mendengarkan bunyi pertama kata.'],
            ],
            [
                'school' => 1, 'owner' => 'ayu.lestari'.$C, 'reviewer' => 'maya.sari'.$C, 'collab' => 'galih.wicaksono'.$C,
                'title' => 'Penjumlahan sampai 20', 'short' => 'penjumlahan', 'subject' => 'Matematika', 'grade' => 1, 'topic' => 'Penjumlahan bilangan cacah sampai 20',
                'desc' => 'Siswa menjumlahkan bilangan sampai 20 dengan benda konkret, garis bilangan, dan cerita sehari-hari, lalu berlatih lewat permainan seret-lepas dan simulasi.',
                'book' => $B('Matematika', 1), 'emoji' => '➕', 'color' => '#A84D00', 'soft' => '#FFF6EC',
                'obj' => [['Memahami penjumlahan sebagai menggabungkan dua kelompok benda.', 'Siswa dapat menghitung jumlah dua kelompok benda.'], ['Menjumlahkan dua bilangan dengan hasil sampai 20.', 'Siswa dapat menjawab soal penjumlahan dengan benar.'], ['Menyelesaikan soal cerita penjumlahan.', 'Siswa dapat menuliskan kalimat matematika dari cerita.']],
                'intro' => 'Dina punya 3 apel. Ibu memberi 2 apel lagi. Berapa apel Dina sekarang? Kalau kita gabungkan, kita sedang melakukan penjumlahan. Ayo belajar menjumlah!',
                'conceptTitle' => 'Apa itu menjumlah?', 'concept' => 'Menjumlah artinya menggabungkan. Tanda tambah (+) berarti digabung, tanda sama dengan (=) menunjukkan hasilnya.',
                'cards' => [['🍎🍎🍎 + 🍎🍎', '3 + 2 = 5'], ['🎈🎈🎈🎈 + 🎈🎈🎈🎈', '4 + 4 = 8'], ['10 + 5 = ?', '15. Sepuluh ditambah lima.']],
                'extra' => "Cara cepat: mulai dari bilangan yang lebih besar,\nlalu hitung maju. 8 + 3 → 9, 10, 11.",
                'dd' => ['title' => 'Cari hasilnya', 'instruction' => 'Seret setiap soal ke kotak hasil yang benar.', 'targets' => ['= 10', '= 15', '= 20'], 'hint' => 'Hitung maju dari bilangan yang lebih besar.',
                    'items' => [['6 + 4', 0], ['7 + 3', 0], ['9 + 6', 1], ['10 + 5', 1], ['8 + 7', 1], ['12 + 8', 2], ['15 + 5', 2], ['10 + 10', 2]]],
                'match' => ['title' => 'Pasangkan soal dan hasil', 'pairs' => [['2 + 3', '5'], ['4 + 5', '9'], ['6 + 6', '12'], ['9 + 8', '17'], ['11 + 7', '18']]],
                'sim' => ['title' => 'Mesin penjumlah', 'instruction' => 'Geser bilangan pertama dan kedua. Lihat hasil penjumlahannya.', 'vars' => [['a', 'Bilangan pertama', 0, 10, 1, 3], ['b', 'Bilangan kedua', 0, 10, 1, 2]], 'formula' => 'a + b', 'out' => 'Hasil a + b', 'reflection' => 'Apakah 4 + 6 sama dengan 6 + 4? Coba buktikan!'],
                'quiz' => [
                    ['pilihan', '5 + 3 = …', 1, ['7', '8', '9'], '5, lalu hitung maju 6, 7, 8.'],
                    ['pilihan', '9 + 9 = …', 2, ['16', '17', '18'], 'Dua kali sembilan adalah 18.'],
                    ['benar_salah', '7 + 6 = 13', true, [], '7 + 3 = 10, lalu tambah 3 lagi menjadi 13.'],
                    ['isian', 'Budi punya 8 kelereng, diberi 5 lagi. Jumlahnya … kelereng.', ['13'], [], '8 + 5 = 13.'],
                ],
                'collabQ' => [['pilihan', '10 + 4 = …', 0, ['14', '15', '13'], 'Sepuluh lebih empat adalah 14.'], ['benar_salah', '6 + 6 = 11', false, [], '6 + 6 = 12.'], ['pilihan', '12 + 5 = …', 1, ['16', '17', '18'], '12, hitung maju 5: 17.']],
                'board' => 'Gambarlah benda kesukaanmu dalam dua kelompok, lalu tuliskan kalimat penjumlahannya. Contoh: ⭐⭐ + ⭐ = 3.',
                'summary' => ['Menjumlah berarti menggabungkan dua kelompok.', 'Tanda + berarti ditambah, tanda = menunjukkan hasil.', 'Hitung maju dari bilangan yang lebih besar agar lebih cepat.'],
            ],
            [
                'school' => 2, 'owner' => 'irwan.saputra'.$T, 'reviewer' => 'kartini.ngai'.$T, 'collab' => 'michael.tandi'.$T,
                'title' => 'Gerak Dasar Lokomotor', 'short' => 'gerak lokomotor', 'subject' => 'PJOK', 'grade' => 1, 'topic' => 'Berjalan, berlari, melompat, dan meloncat',
                'desc' => 'Siswa mengenal gerak lokomotor, menirukan gerakan bersama di depan IFP, dan membedakan gerak berpindah tempat dengan gerak di tempat.',
                'book' => $B('Pendidikan Jasmani, Olahraga, dan Kesehatan', 1), 'emoji' => '🏃', 'color' => '#0B7C75', 'soft' => '#ECFAF7',
                'obj' => [['Mengenal gerak lokomotor sebagai gerak berpindah tempat.', 'Siswa dapat menyebutkan contoh gerak lokomotor.'], ['Membedakan berjalan, berlari, melompat, dan meloncat.', 'Siswa dapat memasangkan nama gerak dengan ciri-cirinya.'], ['Melakukan gerak lokomotor dengan aman.', 'Siswa dapat menyebutkan aturan aman saat bergerak.']],
                'intro' => 'Ayo berdiri! Hari ini kita akan bergerak. Gerak lokomotor adalah gerak yang membuat tubuh kita berpindah tempat, misalnya berjalan dan berlari. Siap bergerak?',
                'conceptTitle' => 'Macam gerak lokomotor', 'concept' => 'Gerak lokomotor membuat tubuh berpindah dari satu tempat ke tempat lain. Sentuh kartu untuk melihat cara melakukannya.',
                'cards' => [['🚶 Berjalan', 'Satu kaki selalu menyentuh tanah. Langkah tenang.'], ['🏃 Berlari', 'Lebih cepat dari berjalan. Ada saat kedua kaki melayang.'], ['🐸 Melompat', 'Bertumpu satu kaki, mendarat dengan kaki yang lain.']],
                'extra' => "Meloncat: menolak dengan dua kaki\nlalu mendarat dengan dua kaki, seperti kanguru 🦘",
                'dd' => ['title' => 'Berpindah atau tidak?', 'instruction' => 'Seret setiap gerakan ke kelompok yang tepat.', 'targets' => ['Berpindah tempat (lokomotor)', 'Di tempat (tidak berpindah)'], 'hint' => 'Tanyakan: setelah bergerak, apakah tubuhmu ada di tempat lain?',
                    'items' => [['Berjalan ke depan', 0], ['Berlari mengejar bola', 0], ['Meloncat seperti kanguru', 0], ['Merentangkan tangan', 1], ['Mengangguk', 1], ['Membungkuk', 1]]],
                'match' => ['title' => 'Siapa bergerak seperti apa?', 'pairs' => [['Kanguru', 'Meloncat'], ['Kuda', 'Berlari'], ['Kura-kura', 'Berjalan pelan'], ['Katak', 'Melompat jauh']]],
                'seq' => ['title' => 'Urutan meloncat', 'instruction' => 'Susun langkah meloncat dengan benar.', 'items' => ['Berdiri tegak', 'Tekuk lutut', 'Tolak dengan dua kaki', 'Mendarat dua kaki'], 'hint' => 'Lutut ditekuk dulu sebelum menolak.'],
                'quiz' => [
                    ['pilihan', 'Gerak yang membuat tubuh berpindah tempat disebut gerak …', 0, ['lokomotor', 'diam', 'tidur'], 'Lokomotor = berpindah tempat.'],
                    ['benar_salah', 'Mengangguk termasuk gerak lokomotor.', false, [], 'Mengangguk tidak membuat tubuh berpindah.'],
                    ['pilihan', 'Sebelum berolahraga kita harus …', 1, ['makan banyak', 'pemanasan', 'tidur'], 'Pemanasan mencegah cedera.'],
                    ['pilihan', 'Meloncat dilakukan dengan menolak memakai …', 2, ['satu tangan', 'satu kaki', 'dua kaki'], 'Meloncat: tolak dan mendarat dengan dua kaki.'],
                ],
                'collabQ' => [['benar_salah', 'Berlari lebih cepat daripada berjalan.', true, [], 'Benar.'], ['pilihan', 'Hewan yang suka meloncat adalah …', 0, ['kanguru', 'siput', 'ikan'], 'Kanguru meloncat dengan dua kaki.'], ['benar_salah', 'Saat berlari kita boleh mendorong teman.', false, [], 'Bergerak harus aman dan tidak membahayakan teman.']],
                'board' => 'Gambarlah dirimu sedang melakukan gerakan yang paling kamu sukai. Tuliskan namanya.',
                'summary' => ['Gerak lokomotor membuat tubuh berpindah tempat.', 'Contohnya berjalan, berlari, melompat, dan meloncat.', 'Selalu lakukan pemanasan dan bergerak dengan aman.'],
            ],
            // ===== KELAS 2
            [
                'school' => 0, 'owner' => 'nur.aini'.$H, 'reviewer' => 'ahmad.fauzi'.$H, 'collab' => 'yohanes.pratama'.$H,
                'title' => 'Colors and Shapes', 'short' => 'colors and shapes', 'subject' => 'Bahasa Inggris', 'grade' => 2, 'topic' => 'Mengenal nama warna dan bangun datar dalam bahasa Inggris',
                'desc' => 'Siswa mengenal nama warna dan bentuk dalam bahasa Inggris, mendengarkan pelafalannya dengan text-to-speech, dan berlatih lewat permainan sentuh.',
                'book' => 'My Next Words Grade 2 (Kurikulum Merdeka)', 'emoji' => '🎨', 'color' => '#7A4FB5', 'soft' => '#F5F0FF',
                'obj' => [['Menyebutkan nama warna dalam bahasa Inggris.', 'Siswa dapat menyebutkan minimal lima warna.'], ['Menyebutkan nama bangun datar dalam bahasa Inggris.', 'Siswa dapat memasangkan bentuk dengan namanya.'], ['Menggunakan kalimat "It is a red circle."', 'Siswa dapat mendeskripsikan benda dengan warna dan bentuk.']],
                'intro' => 'Hello, everyone! Today we learn colors and shapes. Hari ini kita belajar nama warna dan bentuk dalam bahasa Inggris. Look around! What color is your bag?',
                'conceptTitle' => 'Colors and shapes', 'concept' => 'Red artinya merah, blue artinya biru, yellow artinya kuning. Circle artinya lingkaran, square artinya persegi, triangle artinya segitiga.',
                'cards' => [['🔴 Red circle', 'Lingkaran merah'], ['🟦 Blue square', 'Persegi biru'], ['🔺 Yellow triangle?', 'Segitiga kuning. Yellow = kuning.']],
                'extra' => "Green = hijau 🟢   Orange = oranye 🟠\nRectangle = persegi panjang ▭   Star = bintang ⭐",
                'dd' => ['title' => 'Sort the colors', 'instruction' => 'Drag each word to the right color. Seret kata ke warna yang tepat.', 'targets' => ['Red (merah)', 'Blue (biru)', 'Green (hijau)'], 'hint' => 'Apple is red. Sky is blue. Leaf is green.',
                    'items' => [['🍎 Apple', 0], ['🍓 Strawberry', 0], ['🌊 Sea', 1], ['☁️ Sky (clear day)', 1], ['🍃 Leaf', 2], ['🥦 Broccoli', 2]]],
                'match' => ['title' => 'Match the shapes', 'pairs' => [['Circle', '⚪ Lingkaran'], ['Square', '⬜ Persegi'], ['Triangle', '🔺 Segitiga'], ['Rectangle', '▭ Persegi panjang'], ['Star', '⭐ Bintang']]],
                'quiz' => [
                    ['pilihan', 'What color is a banana? 🍌', 1, ['Red', 'Yellow', 'Blue'], 'Banana is yellow (kuning).'],
                    ['pilihan', '"Triangle" artinya …', 2, ['lingkaran', 'persegi', 'segitiga'], 'Triangle = segitiga.'],
                    ['benar_salah', 'Green artinya hijau.', true, [], 'Benar.'],
                    ['pilihan', 'A ball is shaped like a …', 0, ['circle', 'square', 'triangle'], 'A ball looks like a circle.'],
                ],
                'collabQ' => [['pilihan', 'Blue artinya …', 1, ['merah', 'biru', 'kuning'], 'Blue = biru.'], ['benar_salah', 'Square artinya bintang.', false, [], 'Square = persegi, star = bintang.'], ['pilihan', 'What color is grass?', 2, ['Red', 'Orange', 'Green'], 'Grass is green.']],
                'board' => 'Draw a red circle, a blue square, and a yellow triangle. Gambarlah lalu tuliskan namanya dalam bahasa Inggris.',
                'summary' => ['Red = merah, blue = biru, yellow = kuning, green = hijau.', 'Circle = lingkaran, square = persegi, triangle = segitiga.', 'Kita bisa berkata: It is a red circle.'],
            ],
            [
                'school' => 1, 'owner' => 'rudi.hartono'.$C, 'reviewer' => 'maya.sari'.$C, 'collab' => 'ayu.lestari'.$C,
                'title' => 'Aturan di Rumah dan Sekolah', 'short' => 'aturan', 'subject' => 'Pendidikan Pancasila', 'grade' => 2, 'topic' => 'Mematuhi aturan di rumah dan di sekolah',
                'desc' => 'Siswa memahami mengapa aturan dibuat, membedakan aturan di rumah dan sekolah, serta memilih sikap yang tepat dalam berbagai situasi.',
                'book' => $B('Pendidikan Pancasila', 2), 'emoji' => '📋', 'color' => '#B3475F', 'soft' => '#FFF1F4',
                'obj' => [['Menjelaskan manfaat aturan.', 'Siswa dapat menyebutkan satu manfaat mematuhi aturan.'], ['Membedakan aturan di rumah dan di sekolah.', 'Siswa dapat mengelompokkan contoh aturan.'], ['Menunjukkan sikap patuh pada aturan.', 'Siswa dapat memilih tindakan yang sesuai aturan.']],
                'intro' => 'Di rumah ada aturan, di sekolah juga ada aturan. Aturan dibuat supaya kita aman, tertib, dan nyaman. Apa saja aturan yang ada di rumahmu?',
                'conceptTitle' => 'Mengapa ada aturan?', 'concept' => 'Aturan adalah petunjuk tentang hal yang boleh dan tidak boleh dilakukan. Jika semua mematuhi aturan, hidup bersama menjadi rukun.',
                'cards' => [['Aman 🦺', 'Aturan menjaga kita dari bahaya.'], ['Tertib 🚸', 'Semua mendapat giliran dengan adil.'], ['Nyaman 😊', 'Lingkungan bersih dan menyenangkan.']],
                'extra' => "Jika melanggar aturan, ada akibatnya.\nContoh: datang terlambat → tertinggal pelajaran.",
                'dd' => ['title' => 'Aturan di mana?', 'instruction' => 'Seret setiap aturan ke tempat yang tepat.', 'targets' => ['Di rumah 🏠', 'Di sekolah 🏫'], 'hint' => 'Pikirkan: siapa yang biasanya membuat aturan itu, orang tua atau guru?',
                    'items' => [['Merapikan tempat tidur', 0], ['Pamit sebelum pergi', 0], ['Mencuci piring sendiri', 0], ['Memakai seragam', 1], ['Berbaris sebelum masuk kelas', 1], ['Mengikuti upacara', 1]]],
                'match' => ['title' => 'Apa akibatnya?', 'pairs' => [['Membuang sampah sembarangan', 'Lingkungan kotor'], ['Bangun kesiangan', 'Terlambat ke sekolah'], ['Antre dengan tertib', 'Semua dapat giliran'], ['Belajar dengan rajin', 'Mudah memahami pelajaran']]],
                'quiz' => [
                    ['pilihan', 'Aturan dibuat agar …', 0, ['hidup tertib dan aman', 'kita dimarahi', 'kita bosan'], 'Aturan membuat hidup tertib, aman, dan nyaman.'],
                    ['benar_salah', 'Memakai seragam adalah aturan di sekolah.', true, [], 'Benar.'],
                    ['pilihan', 'Saat jajan di kantin banyak teman, sikap kita adalah …', 1, ['menyerobot', 'antre', 'pulang'], 'Antre adalah sikap tertib.'],
                    ['benar_salah', 'Boleh tidak mematuhi aturan jika tidak ada yang melihat.', false, [], 'Aturan dipatuhi karena kesadaran sendiri.'],
                ],
                'collabQ' => [['pilihan', 'Aturan di rumah biasanya dibuat oleh …', 0, ['orang tua', 'kepala sekolah', 'polisi'], 'Orang tua membuat aturan di rumah.'], ['benar_salah', 'Membuang sampah di tempatnya adalah sikap patuh.', true, [], 'Benar.'], ['pilihan', 'Jika terlambat, kita sebaiknya …', 2, ['diam saja', 'berbohong', 'meminta maaf'], 'Akui dan minta maaf.']],
                'board' => 'Tuliskan atau gambarkan satu aturan di kelas kita yang ingin kamu patuhi mulai hari ini.',
                'summary' => ['Aturan dibuat agar hidup aman, tertib, dan nyaman.', 'Ada aturan di rumah dan ada aturan di sekolah.', 'Mematuhi aturan dilakukan karena kesadaran sendiri.'],
            ],
            [
                'school' => 2, 'owner' => 'sri.wahyuni'.$T, 'reviewer' => 'kartini.ngai'.$T, 'collab' => 'putri.ayuningsih'.$T,
                'title' => 'Warna Primer dan Sekunder', 'short' => 'warna', 'subject' => 'Seni Budaya', 'grade' => 2, 'topic' => 'Mencampur warna primer menjadi warna sekunder',
                'desc' => 'Siswa mengenal warna primer, mencoba mencampur warna secara virtual, dan mewarnai karya di papan tulis IFP.',
                'book' => $B('Seni Rupa', 2), 'emoji' => '🖌️', 'color' => '#A8361B', 'soft' => '#FFF4EE',
                'obj' => [['Mengenal tiga warna primer.', 'Siswa dapat menyebutkan merah, kuning, dan biru sebagai warna primer.'], ['Menentukan hasil campuran dua warna primer.', 'Siswa dapat memasangkan campuran warna dengan hasilnya.'], ['Membuat karya dengan warna primer dan sekunder.', 'Siswa dapat menggambar memakai warna campuran.']],
                'intro' => 'Lihat pelangi! Ada banyak warna yang indah. Tahukah kamu, banyak warna berasal dari tiga warna saja: merah, kuning, dan biru. Ayo kita jadi pelukis!',
                'conceptTitle' => 'Warna primer', 'concept' => 'Warna primer adalah warna dasar: MERAH, KUNING, dan BIRU. Jika dua warna primer dicampur, hasilnya disebut warna sekunder.',
                'cards' => [['🔴 + 🟡 = ?', '🟠 Oranye'], ['🟡 + 🔵 = ?', '🟢 Hijau'], ['🔴 + 🔵 = ?', '🟣 Ungu']],
                'extra' => "Warna sekunder: oranye, hijau, dan ungu.\nCampur ketiganya sedikit-sedikit → cokelat 🟤",
                'dd' => ['title' => 'Primer atau sekunder?', 'instruction' => 'Seret setiap warna ke kelompok yang tepat.', 'targets' => ['Warna primer', 'Warna sekunder'], 'hint' => 'Warna primer tidak bisa dibuat dari campuran warna lain.',
                    'items' => [['🔴 Merah', 0], ['🟡 Kuning', 0], ['🔵 Biru', 0], ['🟠 Oranye', 1], ['🟢 Hijau', 1], ['🟣 Ungu', 1]]],
                'match' => ['title' => 'Campur warna', 'pairs' => [['Merah + Kuning', 'Oranye'], ['Kuning + Biru', 'Hijau'], ['Merah + Biru', 'Ungu'], ['Merah + Putih', 'Merah muda']]],
                'quiz' => [
                    ['pilihan', 'Manakah yang termasuk warna primer?', 2, ['Hijau', 'Ungu', 'Biru'], 'Warna primer: merah, kuning, biru.'],
                    ['pilihan', 'Kuning dicampur biru menjadi …', 0, ['hijau', 'oranye', 'ungu'], 'Kuning + biru = hijau.'],
                    ['benar_salah', 'Oranye adalah warna sekunder.', true, [], 'Oranye dari merah + kuning.'],
                    ['pilihan', 'Daun berwarna hijau. Hijau dibuat dari …', 1, ['merah + biru', 'kuning + biru', 'merah + kuning'], 'Kuning + biru = hijau.'],
                ],
                'collabQ' => [['benar_salah', 'Merah dicampur biru menjadi ungu.', true, [], 'Benar.'], ['pilihan', 'Ada berapa warna primer?', 1, ['2', '3', '5'], 'Tiga: merah, kuning, biru.'], ['pilihan', 'Merah + kuning = …', 2, ['hijau', 'ungu', 'oranye'], 'Merah + kuning = oranye.']],
                'board' => 'Gambarlah pelangi atau taman bunga. Pakai warna primer dan warna sekunder.',
                'summary' => ['Warna primer: merah, kuning, dan biru.', 'Campuran dua warna primer menghasilkan warna sekunder.', 'Warna sekunder: oranye, hijau, dan ungu.'],
            ],
            // ===== KELAS 3
            [
                'school' => 0, 'owner' => 'bambang.sutrisno'.$H, 'reviewer' => 'ahmad.fauzi'.$H, 'collab' => 'rina.kartika'.$H,
                'title' => 'Perkalian sebagai Penjumlahan Berulang', 'short' => 'perkalian', 'subject' => 'Matematika', 'grade' => 3, 'topic' => 'Konsep perkalian bilangan sampai 100',
                'desc' => 'Siswa memahami perkalian sebagai penjumlahan berulang melalui susunan benda (array), simulasi interaktif, dan permainan antarkelompok.',
                'book' => $B('Matematika', 3), 'emoji' => '✖️', 'color' => '#1769C2', 'soft' => '#EEF5FF', 'pre' => 'Siswa lancar menjumlahkan bilangan sampai 100.',
                'obj' => [['Menjelaskan perkalian sebagai penjumlahan berulang.', 'Siswa dapat mengubah 3 × 4 menjadi 4 + 4 + 4.'], ['Menentukan hasil perkalian dari susunan benda.', 'Siswa dapat menuliskan perkalian dari gambar baris dan kolom.'], ['Menggunakan sifat pertukaran pada perkalian.', 'Siswa dapat menunjukkan 3 × 5 = 5 × 3.']],
                'intro' => 'Di kelas ada 4 meja. Di setiap meja ada 3 buku. Berapa banyak buku semuanya? Kita bisa menjumlah 3 + 3 + 3 + 3, atau menggunakan cara yang lebih cepat, yaitu perkalian!',
                'conceptTitle' => 'Penjumlahan berulang', 'concept' => 'Perkalian adalah penjumlahan berulang dari bilangan yang sama. 4 × 3 artinya ada 4 kelompok, masing-masing berisi 3.',
                'cards' => [['4 × 3', '3 + 3 + 3 + 3 = 12'], ['2 × 5', '5 + 5 = 10'], ['🍬🍬🍬 🍬🍬🍬 🍬🍬🍬', '3 × 3 = 9']],
                'extra' => "Sifat pertukaran: 3 × 5 = 5 × 3 = 15\nSusunan 3 baris 5 kolom sama banyak dengan 5 baris 3 kolom.",
                'dd' => ['title' => 'Kelompokkan hasilnya', 'instruction' => 'Seret setiap bentuk perkalian atau penjumlahan ke hasil yang sama.', 'targets' => ['= 12', '= 15', '= 20'], 'hint' => 'Ubah perkalian menjadi penjumlahan berulang.',
                    'items' => [['3 × 4', 0], ['6 + 6', 0], ['2 × 6', 0], ['3 × 5', 1], ['5 + 5 + 5', 1], ['4 × 5', 2], ['10 + 10', 2], ['5 × 4', 2]]],
                'match' => ['title' => 'Pasangkan', 'pairs' => [['2 × 7', '7 + 7'], ['3 × 6', '6 + 6 + 6'], ['4 × 2', '2 + 2 + 2 + 2'], ['5 × 3', '3 + 3 + 3 + 3 + 3']]],
                'sim' => ['title' => 'Simulasi baris dan kolom', 'instruction' => 'Geser banyak baris dan banyak benda di tiap baris. Perhatikan totalnya.', 'vars' => [['b', 'Banyak baris', 1, 10, 1, 4], ['k', 'Benda per baris', 1, 10, 1, 3]], 'formula' => 'b * k', 'out' => 'Jumlah benda (b × k)', 'unit' => 'buah', 'reflection' => 'Tukar nilai baris dan benda per baris. Apakah hasilnya berubah?'],
                'quiz' => [
                    ['pilihan', '6 + 6 + 6 sama dengan …', 1, ['6 × 6', '3 × 6', '6 × 2'], 'Ada tiga angka 6, jadi 3 × 6.'],
                    ['pilihan', '4 × 5 = …', 2, ['9', '15', '20'], '5 + 5 + 5 + 5 = 20.'],
                    ['benar_salah', '7 × 2 = 2 × 7', true, [], 'Sifat pertukaran.'],
                    ['isian', 'Ada 5 kotak, setiap kotak berisi 4 kue. Jumlah kue = … buah.', ['20'], [], '5 × 4 = 20.'],
                    ['pilihan', 'Perkalian yang sesuai dengan 8 + 8 + 8 adalah …', 0, ['3 × 8', '8 × 8', '8 + 3'], 'Tiga kali angka 8.'],
                ],
                'collabQ' => [['pilihan', '3 × 3 = …', 1, ['6', '9', '12'], '3 + 3 + 3 = 9.'], ['benar_salah', '2 × 9 = 11', false, [], '2 × 9 = 18.'], ['pilihan', '10 × 4 = …', 2, ['14', '30', '40'], 'Empat puluh.'], ['benar_salah', '5 × 6 = 30', true, [], 'Benar.']],
                'board' => 'Gambarlah susunan benda dalam baris dan kolom, lalu tuliskan perkalian dan penjumlahan berulangnya.',
                'summary' => ['Perkalian adalah penjumlahan berulang.', '4 × 3 artinya 4 kelompok berisi 3, yaitu 3 + 3 + 3 + 3.', 'Sifat pertukaran: a × b = b × a.'],
            ],
            [
                'school' => 1, 'owner' => 'galih.wicaksono'.$C, 'reviewer' => 'maya.sari'.$C, 'collab' => 'fitri.handayani'.$C,
                'title' => 'Bagian Tubuh Tumbuhan', 'short' => 'bagian tumbuhan', 'subject' => 'IPAS', 'grade' => 3, 'topic' => 'Bagian tubuh tumbuhan dan fungsinya',
                'desc' => 'Siswa mengenal akar, batang, daun, bunga, buah, dan biji beserta fungsinya, lalu mengamati tumbuhan di sekitar sekolah.',
                'book' => $B('Ilmu Pengetahuan Alam dan Sosial', 3), 'emoji' => '🌱', 'color' => '#1F6B2D', 'soft' => '#F0FAF0',
                'obj' => [['Menyebutkan bagian-bagian tubuh tumbuhan.', 'Siswa dapat menyebutkan enam bagian tumbuhan.'], ['Menjelaskan fungsi setiap bagian tumbuhan.', 'Siswa dapat memasangkan bagian tumbuhan dengan fungsinya.'], ['Mengamati bagian tumbuhan di lingkungan sekitar.', 'Siswa dapat menggambar dan memberi nama bagian tumbuhan.']],
                'intro' => 'Tumbuhan juga makhluk hidup seperti kita. Tumbuhan punya bagian-bagian tubuh yang masing-masing punya tugas. Ayo kita kenali dari bawah sampai atas!',
                'conceptTitle' => 'Bagian dan fungsinya', 'concept' => 'Tumbuhan memiliki akar, batang, daun, bunga, buah, dan biji. Setiap bagian punya fungsi yang membantu tumbuhan hidup dan berkembang biak.',
                'cards' => [['🌿 Akar', 'Menyerap air dan menguatkan tumbuhan di tanah.'], ['🪵 Batang', 'Menyalurkan air ke daun dan menopang tubuh.'], ['🍃 Daun', 'Tempat membuat makanan dengan bantuan cahaya matahari.']],
                'extra' => "🌸 Bunga: tempat terbentuknya buah dan biji.\n🌰 Biji: bisa tumbuh menjadi tumbuhan baru.",
                'dd' => ['title' => 'Bagian yang kita makan', 'instruction' => 'Seret setiap sayur atau buah ke bagian tumbuhan yang kita makan.', 'targets' => ['Akar/umbi', 'Batang', 'Daun', 'Buah'], 'hint' => 'Wortel tumbuh di dalam tanah. Bayam berbentuk lembaran.',
                    'items' => [['🥕 Wortel', 0], ['🍠 Singkong', 0], ['🎋 Tebu', 1], ['🥬 Bayam', 2], ['🥬 Kangkung (daunnya)', 2], ['🍅 Tomat', 3], ['🥭 Mangga', 3]]],
                'match' => ['title' => 'Pasangkan dengan fungsinya', 'pairs' => [['Akar', 'Menyerap air dari tanah'], ['Batang', 'Menopang dan menyalurkan air'], ['Daun', 'Membuat makanan'], ['Bunga', 'Tempat terbentuknya buah'], ['Biji', 'Calon tumbuhan baru']]],
                'seq' => ['title' => 'Urutan tumbuh', 'instruction' => 'Urutkan proses biji tumbuh menjadi tumbuhan.', 'items' => ['Biji ditanam', 'Biji berkecambah', 'Tumbuh daun', 'Tumbuhan dewasa', 'Berbunga dan berbuah'], 'hint' => 'Kecambah muncul sebelum daun-daun lebar.'],
                'quiz' => [
                    ['pilihan', 'Bagian tumbuhan yang menyerap air adalah …', 0, ['akar', 'daun', 'bunga'], 'Akar menyerap air dan mineral dari tanah.'],
                    ['pilihan', 'Tumbuhan membuat makanan di …', 1, ['batang', 'daun', 'biji'], 'Daun membuat makanan dengan bantuan cahaya matahari.'],
                    ['benar_salah', 'Wortel adalah bagian akar yang kita makan.', true, [], 'Wortel adalah akar tunggang yang membesar.'],
                    ['pilihan', 'Biji berfungsi sebagai …', 2, ['penyerap air', 'penopang', 'calon tumbuhan baru'], 'Biji dapat tumbuh menjadi tumbuhan baru.'],
                ],
                'collabQ' => [['benar_salah', 'Batang menopang tubuh tumbuhan.', true, [], 'Benar.'], ['pilihan', 'Bayam yang kita makan adalah bagian …', 1, ['akar', 'daun', 'buah'], 'Kita makan daunnya.'], ['pilihan', 'Bagian tempat terbentuknya buah adalah …', 0, ['bunga', 'akar', 'batang'], 'Bunga menjadi buah.']],
                'board' => 'Gambarlah satu tumbuhan di halaman sekolah, lalu beri nama bagian-bagiannya.',
                'summary' => ['Bagian tumbuhan: akar, batang, daun, bunga, buah, dan biji.', 'Akar menyerap air, batang menopang, daun membuat makanan.', 'Bunga menjadi buah, dan biji dapat tumbuh menjadi tumbuhan baru.'],
            ],
            [
                'school' => 2, 'owner' => 'putri.ayuningsih'.$T, 'reviewer' => 'kartini.ngai'.$T, 'collab' => 'sri.wahyuni'.$T,
                'title' => 'Kata Benda, Kata Kerja, dan Kata Sifat', 'short' => 'jenis kata', 'subject' => 'Bahasa Indonesia', 'grade' => 3, 'topic' => 'Mengenal kata benda, kata kerja, dan kata sifat',
                'desc' => 'Siswa membedakan kata benda, kata kerja, dan kata sifat dari kalimat sehari-hari dan menyusun kalimat sederhana.',
                'book' => $B('Bahasa Indonesia', 3), 'emoji' => '📝', 'color' => '#1769C2', 'soft' => '#EEF5FF',
                'obj' => [['Mengenali kata benda, kata kerja, dan kata sifat.', 'Siswa dapat memberi contoh masing-masing jenis kata.'], ['Mengelompokkan kata berdasarkan jenisnya.', 'Siswa dapat mengelompokkan sedikitnya 8 kata dengan benar.'], ['Menyusun kalimat menggunakan ketiga jenis kata.', 'Siswa dapat menulis satu kalimat yang memuat kata benda, kerja, dan sifat.']],
                'intro' => 'Perhatikan kalimat ini: Kucing kecil itu melompat. Kata "kucing" adalah nama benda, "kecil" menjelaskan sifatnya, dan "melompat" menunjukkan pekerjaan. Ayo kita kenali jenis-jenis kata!',
                'conceptTitle' => 'Tiga jenis kata', 'concept' => 'Kata benda menyebutkan nama orang, hewan, atau benda. Kata kerja menunjukkan perbuatan. Kata sifat menjelaskan keadaan atau sifat sesuatu.',
                'cards' => [['Kata benda', 'Contoh: buku, meja, ibu, kucing'], ['Kata kerja', 'Contoh: membaca, berlari, menulis, makan'], ['Kata sifat', 'Contoh: besar, rajin, manis, bersih']],
                'extra' => "Kalimat: Adik (benda) yang rajin (sifat) membaca (kerja) buku.\nCoba buat kalimatmu sendiri!",
                'dd' => ['title' => 'Kelompokkan kata', 'instruction' => 'Seret setiap kata ke jenis kata yang tepat.', 'targets' => ['Kata benda', 'Kata kerja', 'Kata sifat'], 'hint' => 'Kata kerja bisa diawali "me-" atau "ber-". Kata sifat bisa diberi "sangat".',
                    'items' => [['sepatu', 0], ['guru', 0], ['sepeda', 0], ['menulis', 1], ['bermain', 1], ['menyapu', 1], ['tinggi', 2], ['rajin', 2], ['harum', 2]]],
                'match' => ['title' => 'Lengkapi pasangannya', 'pairs' => [['Bunga yang …', 'harum'], ['Ayah sedang …', 'membaca koran'], ['Gajah bertubuh …', 'besar'], ['Kakak … sepeda', 'mengayuh']]],
                'seq' => ['title' => 'Susun kalimat', 'instruction' => 'Susun kata-kata menjadi kalimat yang benar.', 'items' => ['Ibu', 'memasak', 'sayur', 'yang', 'lezat'], 'hint' => 'Kalimat dimulai dari siapa yang melakukan.'],
                'quiz' => [
                    ['pilihan', 'Manakah yang termasuk kata kerja?', 1, ['pensil', 'berenang', 'cantik'], 'Berenang menunjukkan perbuatan.'],
                    ['pilihan', 'Kata "manis" termasuk kata …', 2, ['benda', 'kerja', 'sifat'], 'Manis menjelaskan rasa atau sifat.'],
                    ['benar_salah', '"Meja" adalah kata benda.', true, [], 'Meja adalah nama benda.'],
                    ['pilihan', 'Pada kalimat "Burung itu terbang tinggi", kata kerjanya adalah …', 1, ['burung', 'terbang', 'tinggi'], 'Terbang adalah perbuatan.'],
                ],
                'collabQ' => [['benar_salah', '"Rajin" adalah kata kerja.', false, [], 'Rajin adalah kata sifat.'], ['pilihan', 'Kata benda dari kalimat "Adik makan apel merah" adalah …', 2, ['makan', 'merah', 'apel'], 'Apel (dan adik) adalah kata benda.'], ['pilihan', 'Lawan kata "besar" adalah …', 0, ['kecil', 'tinggi', 'luas'], 'Besar >< kecil.']],
                'board' => 'Tulislah satu kalimat tentang hewan peliharaanmu. Lingkari kata benda dengan biru, kata kerja dengan merah, dan kata sifat dengan hijau.',
                'summary' => ['Kata benda: nama orang, hewan, atau benda.', 'Kata kerja: menunjukkan perbuatan.', 'Kata sifat: menjelaskan keadaan atau sifat.'],
            ],
            // ===== KELAS 4
            [
                'school' => 0, 'owner' => 'rina.kartika'.$H, 'reviewer' => 'ahmad.fauzi'.$H, 'collab' => 'bambang.sutrisno'.$H,
                'title' => 'Gaya di Sekitar Kita', 'short' => 'gaya', 'subject' => 'IPAS', 'grade' => 4, 'topic' => 'Gaya dan pengaruhnya terhadap benda',
                'desc' => 'Siswa mengenal gaya sebagai tarikan atau dorongan, macam-macam gaya, dan pengaruh gaya terhadap gerak dan bentuk benda melalui simulasi.',
                'book' => $B('Ilmu Pengetahuan Alam dan Sosial', 4), 'emoji' => '🧲', 'color' => '#B3475F', 'soft' => '#FFF1F4',
                'obj' => [['Menjelaskan gaya sebagai tarikan atau dorongan.', 'Siswa dapat memberi contoh gaya tarik dan gaya dorong.'], ['Mengidentifikasi macam-macam gaya.', 'Siswa dapat memasangkan contoh peristiwa dengan jenis gayanya.'], ['Menjelaskan pengaruh gaya terhadap benda.', 'Siswa dapat menyebutkan bahwa gaya dapat mengubah gerak dan bentuk benda.']],
                'intro' => 'Saat membuka pintu, kamu mendorong atau menarik. Saat menendang bola, bola bergerak. Tarikan dan dorongan itu disebut gaya. Ternyata gaya ada di mana-mana!',
                'conceptTitle' => 'Macam-macam gaya', 'concept' => 'Gaya adalah tarikan atau dorongan. Ada gaya otot, gaya magnet, gaya gravitasi, dan gaya gesek.',
                'cards' => [['💪 Gaya otot', 'Gaya dari tenaga otot, misalnya mendorong meja.'], ['🧲 Gaya magnet', 'Magnet menarik benda dari besi atau baja.'], ['🍎 Gaya gravitasi', 'Tarikan bumi yang membuat benda jatuh ke bawah.']],
                'extra' => "Gaya gesek: gaya yang menghambat gerak.\nContoh: sepeda melambat saat direm.",
                'dd' => ['title' => 'Menarik atau mendorong?', 'instruction' => 'Seret setiap kegiatan ke jenis gaya yang tepat.', 'targets' => ['Gaya tarik', 'Gaya dorong'], 'hint' => 'Tarik = benda mendekat ke kita. Dorong = benda menjauh dari kita.',
                    'items' => [['Menimba air dari sumur', 0], ['Membuka laci', 0], ['Bermain tarik tambang', 0], ['Menendang bola', 1], ['Mendorong gerobak', 1], ['Menutup pintu dari dalam kelas', 1]]],
                'match' => ['title' => 'Jenis gaya', 'pairs' => [['Buah kelapa jatuh', 'Gaya gravitasi'], ['Paku menempel di magnet', 'Gaya magnet'], ['Sepeda direm lalu berhenti', 'Gaya gesek'], ['Mengangkat tas', 'Gaya otot']]],
                'sim' => ['title' => 'Simulasi dorongan', 'instruction' => 'Geser besar gaya dan berat benda. Lihat seberapa cepat benda bertambah lajunya.', 'vars' => [['F', 'Besar dorongan', 0, 100, 5, 40, 'N'], ['m', 'Massa benda', 1, 50, 1, 10, 'kg']], 'formula' => 'F / m', 'out' => 'Percepatan benda', 'unit' => 'm/s²', 'reflection' => 'Apa yang terjadi jika benda makin berat tetapi dorongannya sama?'],
                'quiz' => [
                    ['pilihan', 'Gaya adalah …', 0, ['tarikan atau dorongan', 'warna benda', 'ukuran benda'], 'Gaya adalah tarikan atau dorongan.'],
                    ['pilihan', 'Benda jatuh ke bawah karena gaya …', 2, ['magnet', 'otot', 'gravitasi'], 'Gravitasi bumi menarik benda ke bawah.'],
                    ['benar_salah', 'Gaya dapat mengubah bentuk benda, misalnya plastisin yang ditekan.', true, [], 'Gaya dapat mengubah bentuk benda.'],
                    ['pilihan', 'Magnet dapat menarik …', 1, ['kertas', 'paku besi', 'karet'], 'Magnet menarik benda dari besi.'],
                    ['benar_salah', 'Gaya gesek membuat benda bergerak makin cepat.', false, [], 'Gaya gesek menghambat gerak.'],
                ],
                'collabQ' => [['pilihan', 'Mendorong meja menggunakan gaya …', 0, ['otot', 'magnet', 'listrik'], 'Tenaga otot.'], ['benar_salah', 'Bola yang ditendang berubah arah karena gaya.', true, [], 'Gaya dapat mengubah arah gerak.'], ['pilihan', 'Contoh gaya tarik adalah …', 1, ['menendang', 'menimba air', 'melempar'], 'Menimba menarik ember ke atas.']],
                'board' => 'Gambarlah satu kegiatan di rumah yang menggunakan gaya. Beri tanda panah ke arah gayanya.',
                'summary' => ['Gaya adalah tarikan atau dorongan.', 'Macam gaya: otot, magnet, gravitasi, dan gesek.', 'Gaya dapat mengubah gerak, arah, dan bentuk benda.'],
            ],
            [
                'school' => 1, 'owner' => 'fitri.handayani'.$C, 'reviewer' => 'hadi.prasetyo'.$C, 'collab' => 'rudi.hartono'.$C,
                'title' => 'Makna Sila-Sila Pancasila', 'short' => 'sila Pancasila', 'subject' => 'Pendidikan Pancasila', 'grade' => 4, 'topic' => 'Lambang dan makna sila-sila Pancasila',
                'desc' => 'Siswa mengenal lambang setiap sila Pancasila, maknanya, dan contoh penerapannya dalam kehidupan sehari-hari di rumah dan sekolah.',
                'book' => $B('Pendidikan Pancasila', 4), 'emoji' => '🦅', 'color' => '#A0302A', 'soft' => '#FFF5F0',
                'obj' => [['Menyebutkan lambang setiap sila Pancasila.', 'Siswa dapat memasangkan sila dengan lambangnya.'], ['Menjelaskan makna sila-sila Pancasila.', 'Siswa dapat menjelaskan makna setiap sila dengan bahasa sendiri.'], ['Memberi contoh penerapan sila dalam kehidupan sehari-hari.', 'Siswa dapat mengelompokkan contoh perilaku sesuai silanya.']],
                'intro' => 'Garuda Pancasila adalah lambang negara kita. Di dadanya ada perisai berisi lima lambang. Setiap lambang mewakili satu sila Pancasila. Ayo kita pelajari maknanya!',
                'conceptTitle' => 'Lima lambang sila', 'concept' => 'Setiap sila memiliki lambang: bintang, rantai, pohon beringin, kepala banteng, serta padi dan kapas. Sentuh kartu untuk mengetahui maknanya.',
                'cards' => [['⭐ Sila ke-1', 'Ketuhanan Yang Maha Esa. Lambang: bintang.'], ['⛓️ Sila ke-2', 'Kemanusiaan yang adil dan beradab. Lambang: rantai.'], ['🌳 Sila ke-3', 'Persatuan Indonesia. Lambang: pohon beringin.']],
                'extra' => "🐃 Sila ke-4: Kerakyatan … musyawarah. Lambang: kepala banteng.\n🌾 Sila ke-5: Keadilan sosial. Lambang: padi dan kapas.",
                'dd' => ['title' => 'Perilaku sesuai sila', 'instruction' => 'Seret setiap perilaku ke sila yang paling sesuai.', 'targets' => ['Sila ke-1', 'Sila ke-2', 'Sila ke-3', 'Sila ke-4'], 'hint' => 'Sila ke-4 berkaitan dengan musyawarah.',
                    'items' => [['Berdoa sebelum belajar', 0], ['Menghormati teman yang beribadah', 0], ['Menolong teman yang jatuh', 1], ['Tidak mengejek teman', 1], ['Bermain dengan teman dari suku lain', 2], ['Memakai produk dalam negeri', 2], ['Memilih ketua kelas dengan musyawarah', 3], ['Menerima hasil keputusan bersama', 3]]],
                'match' => ['title' => 'Sila dan lambangnya', 'pairs' => [['Sila ke-1', 'Bintang'], ['Sila ke-2', 'Rantai'], ['Sila ke-3', 'Pohon beringin'], ['Sila ke-4', 'Kepala banteng'], ['Sila ke-5', 'Padi dan kapas']]],
                'seq' => ['title' => 'Urutkan sila Pancasila', 'instruction' => 'Susun bunyi sila Pancasila sesuai urutannya.', 'items' => ['Ketuhanan Yang Maha Esa', 'Kemanusiaan yang adil dan beradab', 'Persatuan Indonesia', 'Kerakyatan yang dipimpin oleh hikmat kebijaksanaan dalam permusyawaratan/perwakilan', 'Keadilan sosial bagi seluruh rakyat Indonesia'], 'hint' => 'Dimulai dari Ketuhanan dan diakhiri Keadilan sosial.'],
                'quiz' => [
                    ['pilihan', 'Lambang sila ketiga adalah …', 2, ['bintang', 'rantai', 'pohon beringin'], 'Pohon beringin melambangkan persatuan.'],
                    ['pilihan', 'Musyawarah untuk mufakat sesuai dengan sila ke- …', 1, ['2', '4', '5'], 'Sila ke-4 tentang kerakyatan dan musyawarah.'],
                    ['benar_salah', 'Padi dan kapas adalah lambang sila kelima.', true, [], 'Padi dan kapas melambangkan keadilan sosial (pangan dan sandang).'],
                    ['pilihan', 'Menolong teman tanpa membeda-bedakan sesuai dengan sila ke- …', 0, ['2', '3', '1'], 'Sila ke-2: kemanusiaan.'],
                ],
                'collabQ' => [['pilihan', 'Lambang sila pertama adalah …', 0, ['bintang', 'banteng', 'padi'], 'Bintang.'], ['benar_salah', 'Rantai adalah lambang sila ketiga.', false, [], 'Rantai adalah lambang sila kedua.'], ['pilihan', 'Bermain dengan teman dari daerah lain menunjukkan sila …', 1, ['ke-1', 'ke-3', 'ke-5'], 'Persatuan Indonesia.']],
                'board' => 'Pilih satu sila. Gambarlah lambangnya dan tuliskan satu contoh perilaku yang akan kamu lakukan di sekolah.',
                'summary' => ['Pancasila terdiri atas lima sila dengan lima lambang.', 'Bintang, rantai, pohon beringin, kepala banteng, serta padi dan kapas.', 'Nilai Pancasila diterapkan dalam perilaku sehari-hari.'],
            ],
            // ===== KELAS 5
            [
                'school' => 2, 'owner' => 'michael.tandi'.$T, 'reviewer' => 'kartini.ngai'.$T, 'collab' => 'irwan.saputra'.$T,
                'title' => 'Menentukan Ide Pokok Paragraf', 'short' => 'ide pokok', 'subject' => 'Bahasa Indonesia', 'grade' => 5, 'topic' => 'Ide pokok dan kalimat utama paragraf',
                'desc' => 'Siswa menentukan kalimat utama dan ide pokok paragraf, membedakan paragraf deduktif dan induktif, serta meringkas bacaan.',
                'book' => $B('Bahasa Indonesia', 5), 'emoji' => '📖', 'color' => '#1D3E7A', 'soft' => '#EEF2FA',
                'obj' => [['Menentukan kalimat utama dalam paragraf.', 'Siswa dapat menunjukkan kalimat utama dari sebuah paragraf.'], ['Menyimpulkan ide pokok paragraf.', 'Siswa dapat menuliskan ide pokok dengan kalimat sendiri.'], ['Membedakan paragraf deduktif dan induktif.', 'Siswa dapat mengelompokkan paragraf berdasarkan letak kalimat utama.']],
                'intro' => 'Setiap paragraf punya satu gagasan yang paling penting. Gagasan itu disebut ide pokok. Jika kita bisa menemukan ide pokok, kita lebih mudah memahami bacaan. Ayo berlatih!',
                'conceptTitle' => 'Ide pokok dan kalimat utama', 'concept' => 'Ide pokok adalah gagasan utama paragraf. Ide pokok biasanya terdapat dalam kalimat utama. Kalimat lain disebut kalimat penjelas.',
                'cards' => [['Kalimat utama', 'Kalimat yang berisi ide pokok paragraf.'], ['Paragraf deduktif', 'Kalimat utama di AWAL paragraf.'], ['Paragraf induktif', 'Kalimat utama di AKHIR paragraf.']],
                'extra' => "Tips: cari kalimat yang paling umum.\nKalimat penjelas berisi contoh, rincian, atau alasan.",
                'dd' => ['title' => 'Utama atau penjelas?', 'instruction' => 'Paragraf tentang manfaat air. Seret setiap kalimat ke kelompok yang tepat.', 'targets' => ['Kalimat utama', 'Kalimat penjelas'], 'hint' => 'Kalimat utama paling umum; kalimat lain menjelaskannya.',
                    'items' => [['Air sangat penting bagi kehidupan.', 0], ['Kita memerlukan air untuk minum.', 1], ['Petani memakai air untuk mengairi sawah.', 1], ['Air juga digunakan untuk mencuci dan memasak.', 1]]],
                'match' => ['title' => 'Paragraf dan ide pokoknya', 'pairs' => [['Sampah menumpuk menyumbat selokan, lalu banjir datang.', 'Akibat membuang sampah sembarangan'], ['Sayur mengandung vitamin dan serat yang menyehatkan.', 'Manfaat makan sayur'], ['Rajin membaca menambah pengetahuan dan kosakata.', 'Manfaat membaca'], ['Gotong royong membuat pekerjaan cepat selesai.', 'Manfaat gotong royong']]],
                'seq' => ['title' => 'Susun paragraf deduktif', 'instruction' => 'Susun kalimat menjadi paragraf deduktif (kalimat utama di awal).', 'items' => ['Olahraga membuat tubuh sehat.', 'Jantung menjadi lebih kuat.', 'Otot tubuh menjadi lentur.', 'Tidur pun lebih nyenyak.'], 'hint' => 'Mulai dari kalimat yang paling umum.'],
                'quiz' => [
                    ['pilihan', 'Gagasan utama sebuah paragraf disebut …', 1, ['kalimat penjelas', 'ide pokok', 'judul'], 'Ide pokok adalah gagasan utama.'],
                    ['pilihan', 'Paragraf yang kalimat utamanya di akhir disebut paragraf …', 2, ['deduktif', 'campuran', 'induktif'], 'Induktif: kalimat utama di akhir.'],
                    ['benar_salah', 'Kalimat penjelas berisi rincian atau contoh.', true, [], 'Benar.'],
                    ['pilihan', '"Indonesia kaya hasil laut. Ada ikan, udang, dan rumput laut." Ide pokoknya adalah …', 0, ['Indonesia kaya hasil laut', 'Ikan', 'Rumput laut'], 'Kalimat pertama adalah kalimat utama.'],
                ],
                'collabQ' => [['benar_salah', 'Satu paragraf memiliki satu ide pokok.', true, [], 'Benar.'], ['pilihan', 'Paragraf deduktif kalimat utamanya di …', 0, ['awal', 'tengah', 'akhir'], 'Awal paragraf.'], ['pilihan', 'Kalimat yang menjelaskan kalimat utama disebut kalimat …', 2, ['tanya', 'perintah', 'penjelas'], 'Kalimat penjelas.']],
                'board' => 'Tulislah satu paragraf pendek tentang hobimu. Garis bawahi kalimat utamanya.',
                'summary' => ['Ide pokok adalah gagasan utama paragraf.', 'Ide pokok terdapat dalam kalimat utama.', 'Deduktif: kalimat utama di awal. Induktif: di akhir.'],
            ],
            [
                'school' => 0, 'owner' => 'ahmad.fauzi'.$H, 'reviewer' => 'siti.rahmawati'.$H, 'collab' => 'rina.kartika'.$H,
                'title' => 'Luas Persegi Panjang dan Segitiga', 'short' => 'luas bangun datar', 'subject' => 'Matematika', 'grade' => 5, 'topic' => 'Menghitung luas persegi panjang dan segitiga',
                'desc' => 'Siswa menemukan rumus luas persegi panjang dengan petak satuan, menurunkan rumus luas segitiga, dan menerapkannya pada masalah sehari-hari.',
                'book' => $B('Matematika', 5), 'emoji' => '📐', 'color' => '#0B7C75', 'soft' => '#ECFAF7', 'pre' => 'Siswa memahami perkalian dan satuan panjang (cm, m).',
                'obj' => [['Menghitung luas persegi panjang.', 'Siswa dapat menggunakan rumus L = p × l.'], ['Menghitung luas segitiga.', 'Siswa dapat menggunakan rumus L = ½ × a × t.'], ['Menyelesaikan masalah luas dalam kehidupan sehari-hari.', 'Siswa dapat menghitung luas lantai atau kebun.']],
                'intro' => 'Pak Budi ingin memasang keramik di lantai kamar. Berapa banyak keramik yang dibutuhkan? Untuk menjawabnya, kita perlu tahu luas lantai. Ayo belajar menghitung luas!',
                'conceptTitle' => 'Rumus luas', 'concept' => 'Luas adalah besar daerah yang menutupi suatu bangun. Luas diukur dengan satuan persegi, misalnya cm² dan m².',
                'cards' => [['Persegi panjang', 'Luas = panjang × lebar (p × l)'], ['Segitiga', 'Luas = ½ × alas × tinggi'], ['Mengapa ½?', 'Segitiga adalah separuh dari persegi panjang yang alas dan tingginya sama.']],
                'extra' => "Contoh: kebun 8 m × 5 m → luas 40 m².\nSegitiga alas 10 cm, tinggi 6 cm → ½ × 10 × 6 = 30 cm².",
                'dd' => ['title' => 'Kelompokkan luasnya', 'instruction' => 'Seret setiap bangun ke luas yang benar.', 'targets' => ['24 cm²', '30 cm²', '48 cm²'], 'hint' => 'Jangan lupa: segitiga dikali ½.',
                    'items' => [['Persegi panjang 6 cm × 4 cm', 0], ['Segitiga alas 8 cm, tinggi 6 cm', 0], ['Persegi panjang 10 cm × 3 cm', 1], ['Segitiga alas 12 cm, tinggi 5 cm', 1], ['Persegi panjang 8 cm × 6 cm', 2], ['Segitiga alas 12 cm, tinggi 8 cm', 2]]],
                'match' => ['title' => 'Pasangkan rumus', 'pairs' => [['Luas persegi panjang', 'p × l'], ['Luas segitiga', '½ × a × t'], ['Luas persegi', 's × s'], ['Keliling persegi panjang', '2 × (p + l)']]],
                'sim' => ['title' => 'Simulasi luas segitiga', 'instruction' => 'Geser alas dan tinggi segitiga. Bandingkan dengan luas persegi panjang yang ukurannya sama.', 'vars' => [['a', 'Alas', 1, 20, 1, 10, 'cm'], ['t', 'Tinggi', 1, 20, 1, 6, 'cm']], 'formula' => 'a * t / 2', 'out' => 'Luas segitiga', 'unit' => 'cm²', 'reflection' => 'Jika alas dijadikan dua kali lipat, berapa kali luasnya?'],
                'quiz' => [
                    ['pilihan', 'Luas persegi panjang 9 cm × 4 cm adalah …', 2, ['13 cm²', '26 cm²', '36 cm²'], '9 × 4 = 36.'],
                    ['pilihan', 'Luas segitiga dengan alas 10 cm dan tinggi 8 cm adalah …', 1, ['80 cm²', '40 cm²', '18 cm²'], '½ × 10 × 8 = 40.'],
                    ['benar_salah', 'Satuan luas adalah cm atau m.', false, [], 'Satuan luas adalah satuan persegi: cm², m².'],
                    ['isian', 'Lantai kelas 7 m × 6 m. Luasnya … m².', ['42'], [], '7 × 6 = 42.'],
                    ['pilihan', 'Segitiga adalah … dari persegi panjang dengan alas dan tinggi sama.', 0, ['setengah', 'dua kali', 'sepertiga'], 'Karena itu dikalikan ½.'],
                ],
                'collabQ' => [['pilihan', 'Luas persegi sisi 5 cm = …', 1, ['20 cm²', '25 cm²', '10 cm²'], '5 × 5 = 25.'], ['benar_salah', 'Luas segitiga alas 6, tinggi 4 adalah 12.', true, [], '½ × 6 × 4 = 12.'], ['pilihan', 'Kebun 10 m × 4 m luasnya …', 2, ['14 m²', '28 m²', '40 m²'], '10 × 4 = 40.']],
                'board' => 'Gambarlah denah kamarmu sebagai persegi panjang. Tuliskan ukurannya, lalu hitung luasnya.',
                'summary' => ['Luas persegi panjang = panjang × lebar.', 'Luas segitiga = ½ × alas × tinggi.', 'Satuan luas memakai satuan persegi, seperti cm² dan m².'],
            ],
            [
                'school' => 1, 'owner' => 'dimas.anggara'.$C, 'reviewer' => 'maya.sari'.$C, 'collab' => 'galih.wicaksono'.$C,
                'title' => 'Permainan Tradisional Nusantara', 'short' => 'permainan tradisional', 'subject' => 'Muatan Lokal', 'grade' => 5, 'topic' => 'Mengenal dan melestarikan permainan tradisional',
                'desc' => 'Siswa mengenal permainan tradisional dari berbagai daerah, nilai-nilai di dalamnya, dan merencanakan permainan bersama di sekolah.',
                'book' => 'Modul Muatan Lokal Budaya Daerah Kelas V', 'emoji' => '🪀', 'color' => '#8A5A12', 'soft' => '#FFF8EC',
                'image' => ['peta-indonesia.png', 'Peta Indonesia'],
                'obj' => [['Mengenal permainan tradisional dari berbagai daerah.', 'Siswa dapat menyebutkan tiga permainan tradisional dan daerah asalnya.'], ['Menjelaskan nilai-nilai dalam permainan tradisional.', 'Siswa dapat menyebutkan nilai kerja sama, sportivitas, dan kejujuran.'], ['Merencanakan pelestarian permainan tradisional.', 'Siswa dapat menuliskan rencana permainan bersama di sekolah.']],
                'intro' => 'Sebelum ada gawai, anak-anak di Indonesia bermain congklak, gobak sodor, egrang, dan layang-layang. Permainan tradisional mengajarkan kerja sama dan kejujuran. Ayo kita mengenalnya!',
                'conceptTitle' => 'Permainan dari berbagai daerah', 'concept' => 'Setiap daerah di Indonesia memiliki permainan tradisional. Banyak permainan dimainkan bersama-sama dan memakai alat sederhana dari alam.',
                'cards' => [['Congklak', 'Papan berlubang dan biji-bijian. Melatih berhitung dan strategi.'], ['Gobak sodor', 'Dua regu: penjaga garis dan penyerang. Melatih kerja sama.'], ['Egrang', 'Berjalan di atas bambu tinggi. Melatih keseimbangan.']],
                'extra' => "Nilai permainan tradisional:\nkerja sama, sportif, jujur, dan menghargai teman.",
                'dd' => ['title' => 'Nilai dalam permainan', 'instruction' => 'Seret setiap permainan ke kemampuan yang paling dilatih.', 'targets' => ['Kerja sama tim', 'Keseimbangan dan ketangkasan', 'Berhitung dan strategi'], 'hint' => 'Pikirkan apa yang paling diperlukan untuk menang.',
                    'items' => [['Gobak sodor', 0], ['Tarik tambang', 0], ['Egrang', 1], ['Engklek', 1], ['Congklak', 2], ['Dakon', 2]]],
                'match' => ['title' => 'Alat permainannya', 'pairs' => [['Congklak', 'Papan berlubang dan biji'], ['Egrang', 'Dua batang bambu'], ['Layang-layang', 'Kertas, bambu, dan benang'], ['Gasing', 'Kayu berputar dan tali'], ['Engklek', 'Petak di tanah dan gacuk']]],
                'quiz' => [
                    ['pilihan', 'Permainan yang memakai papan berlubang dan biji adalah …', 0, ['congklak', 'egrang', 'gasing'], 'Congklak atau dakon.'],
                    ['benar_salah', 'Gobak sodor dimainkan secara beregu.', true, [], 'Ada regu penjaga dan regu penyerang.'],
                    ['pilihan', 'Nilai yang dilatih saat mengakui kalah dengan lapang dada adalah …', 2, ['kecepatan', 'kekuatan', 'sportivitas'], 'Sportif berarti menerima hasil dengan jujur.'],
                    ['pilihan', 'Cara melestarikan permainan tradisional adalah …', 1, ['melupakannya', 'memainkannya bersama teman', 'membuang alatnya'], 'Memainkan dan mengenalkannya kepada orang lain.'],
                ],
                'collabQ' => [['benar_salah', 'Egrang melatih keseimbangan.', true, [], 'Benar.'], ['pilihan', 'Gasing dimainkan dengan cara …', 0, ['diputar', 'dilempar ke air', 'ditiup'], 'Gasing diputar dengan tali.'], ['benar_salah', 'Permainan tradisional hanya boleh dimainkan anak laki-laki.', false, [], 'Semua anak boleh memainkannya.']],
                'board' => 'Rancang "Hari Permainan Tradisional" di kelas. Tuliskan permainan yang dipilih, alat yang dibutuhkan, dan aturan main singkat.',
                'summary' => ['Setiap daerah di Indonesia memiliki permainan tradisional.', 'Permainan tradisional melatih kerja sama, sportivitas, dan kejujuran.', 'Kita melestarikannya dengan memainkan dan mengenalkannya.'],
            ],
            // ===== KELAS 6
            [
                'school' => 2, 'owner' => 'yusuf.rahman'.$T, 'reviewer' => 'kartini.ngai'.$T, 'collab' => 'putri.ayuningsih'.$T,
                'title' => 'Lingkaran: Keliling dan Luas', 'short' => 'lingkaran', 'subject' => 'Matematika', 'grade' => 6, 'topic' => 'Unsur, keliling, dan luas lingkaran',
                'desc' => 'Siswa mengenal unsur-unsur lingkaran, menemukan nilai π, serta menghitung keliling dan luas lingkaran dengan simulasi interaktif.',
                'book' => $B('Matematika', 6), 'emoji' => '⭕', 'color' => '#1769C2', 'soft' => '#EEF5FF', 'pre' => 'Siswa memahami luas persegi panjang dan perkalian desimal.',
                'obj' => [['Mengenal unsur-unsur lingkaran.', 'Siswa dapat menunjukkan titik pusat, jari-jari, dan diameter.'], ['Menghitung keliling lingkaran.', 'Siswa dapat menggunakan rumus K = 2 × π × r.'], ['Menghitung luas lingkaran.', 'Siswa dapat menggunakan rumus L = π × r × r.']],
                'intro' => 'Roda sepeda, jam dinding, dan tutup gelas berbentuk lingkaran. Berapa panjang garis tepi roda? Berapa luas permukaan tutup gelas? Hari ini kita akan menghitungnya!',
                'conceptTitle' => 'Unsur dan rumus lingkaran', 'concept' => 'Jari-jari (r) adalah jarak titik pusat ke tepi lingkaran. Diameter (d) = 2 × r. Bilangan π (pi) ≈ 3,14 atau 22/7.',
                'cards' => [['Keliling', 'K = 2 × π × r = π × d'], ['Luas', 'L = π × r × r'], ['Mengapa π?', 'Keliling selalu sekitar 3,14 kali diameter, berapa pun ukuran lingkarannya.']],
                'extra' => "Contoh: r = 7 cm\nK = 2 × 22/7 × 7 = 44 cm      L = 22/7 × 7 × 7 = 154 cm²",
                'dd' => ['title' => 'Unsur lingkaran', 'instruction' => 'Seret setiap keterangan ke unsur lingkaran yang tepat.', 'targets' => ['Jari-jari', 'Diameter', 'Keliling'], 'hint' => 'Diameter melewati titik pusat dan panjangnya dua kali jari-jari.',
                    'items' => [['Garis dari pusat ke tepi', 0], ['Dilambangkan r', 0], ['Garis tepi ke tepi melalui pusat', 1], ['Panjangnya 2 × r', 1], ['Panjang garis lengkung tepi lingkaran', 2], ['Dihitung dengan π × d', 2]]],
                'match' => ['title' => 'Hitung dan pasangkan (π = 22/7)', 'pairs' => [['Keliling, r = 7 cm', '44 cm'], ['Luas, r = 7 cm', '154 cm²'], ['Keliling, d = 14 cm', '44 cm'], ['Luas, r = 14 cm', '616 cm²']]],
                'sim' => ['title' => 'Simulasi lingkaran', 'instruction' => 'Geser jari-jari. Perhatikan bagaimana luas berubah jauh lebih cepat daripada jari-jari.', 'vars' => [['r', 'Jari-jari', 1, 30, 1, 7, 'cm']], 'formula' => '3.14 * r * r', 'out' => 'Luas lingkaran (π ≈ 3,14)', 'unit' => 'cm²', 'reflection' => 'Jika jari-jari dua kali lipat, luasnya menjadi berapa kali?'],
                'quiz' => [
                    ['pilihan', 'Jika jari-jari 10 cm, maka diameternya …', 1, ['5 cm', '20 cm', '31,4 cm'], 'd = 2 × r.'],
                    ['pilihan', 'Keliling lingkaran dengan d = 10 cm (π = 3,14) adalah …', 0, ['31,4 cm', '314 cm', '15,7 cm'], 'K = π × d = 3,14 × 10.'],
                    ['benar_salah', 'Luas lingkaran dihitung dengan π × r × r.', true, [], 'Benar.'],
                    ['isian', 'Luas lingkaran r = 10 cm (π = 3,14) adalah … cm².', ['314'], [], '3,14 × 10 × 10 = 314.'],
                    ['pilihan', 'Nilai π yang sering dipakai jika jari-jari kelipatan 7 adalah …', 2, ['3,14', '7/22', '22/7'], 'π ≈ 22/7 memudahkan perhitungan.'],
                ],
                'collabQ' => [['benar_salah', 'Diameter adalah setengah jari-jari.', false, [], 'Diameter = 2 × jari-jari.'], ['pilihan', 'Keliling lingkaran r = 14 cm (π = 22/7) = …', 1, ['44 cm', '88 cm', '616 cm'], '2 × 22/7 × 14 = 88.'], ['pilihan', 'Titik tengah lingkaran disebut …', 0, ['titik pusat', 'busur', 'tali busur'], 'Titik pusat.']],
                'board' => 'Gambarlah lingkaran, lalu tandai titik pusat, jari-jari, dan diameternya. Tulis rumus keliling dan luasnya.',
                'summary' => ['Diameter = 2 × jari-jari.', 'Keliling lingkaran = 2 × π × r.', 'Luas lingkaran = π × r × r, dengan π ≈ 3,14 atau 22/7.'],
            ],
            [
                'school' => 0, 'owner' => 'siti.rahmawati'.$H, 'reviewer' => 'ahmad.fauzi'.$H, 'collab' => 'yohanes.pratama'.$H,
                'title' => 'Rangkaian Listrik Sederhana', 'short' => 'rangkaian listrik', 'subject' => 'IPAS', 'grade' => 6, 'topic' => 'Rangkaian seri dan paralel',
                'desc' => 'Siswa mengenal komponen rangkaian listrik, membedakan rangkaian seri dan paralel, serta mengenal konduktor, isolator, dan hemat energi.',
                'book' => $B('Ilmu Pengetahuan Alam dan Sosial', 6), 'emoji' => '💡', 'color' => '#7F5000', 'soft' => '#FFF9E8',
                'obj' => [['Mengenal komponen rangkaian listrik sederhana.', 'Siswa dapat menyebutkan sumber listrik, kabel, saklar, dan lampu.'], ['Membedakan rangkaian seri dan paralel.', 'Siswa dapat menjelaskan perbedaan nyala lampu pada kedua rangkaian.'], ['Membedakan konduktor dan isolator.', 'Siswa dapat mengelompokkan benda berdasarkan kemampuan menghantarkan listrik.']],
                'intro' => 'Ketika saklar ditekan, lampu menyala. Mengapa? Karena listrik mengalir melalui rangkaian yang tertutup. Hari ini kita akan menjadi ahli listrik cilik!',
                'conceptTitle' => 'Seri dan paralel', 'concept' => 'Rangkaian listrik terdiri atas sumber listrik (baterai), kabel, saklar, dan beban (lampu). Listrik hanya mengalir jika rangkaiannya tertutup.',
                'cards' => [['Rangkaian seri', 'Komponen disusun berderet dalam satu jalur. Jika satu lampu putus, semua padam.'], ['Rangkaian paralel', 'Komponen disusun bercabang. Jika satu lampu putus, lampu lain tetap menyala.'], ['Di rumah kita?', 'Memakai rangkaian paralel, agar setiap alat bisa dinyalakan sendiri-sendiri.']],
                'extra' => "Hemat listrik: matikan lampu saat siang,\ncabut pengisi daya setelah penuh.",
                'dd' => ['title' => 'Konduktor atau isolator?', 'instruction' => 'Seret setiap benda ke kelompok yang tepat.', 'targets' => ['Konduktor (menghantarkan listrik)', 'Isolator (tidak menghantarkan)'], 'hint' => 'Sebagian besar logam adalah konduktor.',
                    'items' => [['Paku besi', 0], ['Kawat tembaga', 0], ['Sendok aluminium', 0], ['Karet gelang', 1], ['Penggaris plastik', 1], ['Kayu kering', 1]]],
                'match' => ['title' => 'Komponen dan fungsinya', 'pairs' => [['Baterai', 'Sumber listrik'], ['Kabel', 'Jalan aliran listrik'], ['Saklar', 'Memutus dan menyambung arus'], ['Lampu', 'Mengubah listrik menjadi cahaya']]],
                'sim' => ['title' => 'Simulasi lampu seri', 'instruction' => 'Geser tegangan baterai dan banyak lampu yang dirangkai seri. Lihat tegangan yang diterima setiap lampu.', 'vars' => [['V', 'Tegangan baterai', 1.5, 12, 1.5, 6, 'V'], ['n', 'Banyak lampu seri', 1, 6, 1, 2]], 'formula' => 'V / n', 'out' => 'Tegangan tiap lampu', 'unit' => 'V', 'reflection' => 'Mengapa lampu makin redup jika makin banyak lampu dirangkai seri?'],
                'quiz' => [
                    ['pilihan', 'Komponen yang berfungsi memutus dan menyambung arus adalah …', 2, ['baterai', 'lampu', 'saklar'], 'Saklar memutus atau menyambung rangkaian.'],
                    ['pilihan', 'Jika satu lampu padam dan lampu lain ikut padam, rangkaiannya …', 0, ['seri', 'paralel', 'campuran'], 'Pada seri hanya ada satu jalur.'],
                    ['benar_salah', 'Plastik adalah konduktor listrik yang baik.', false, [], 'Plastik adalah isolator.'],
                    ['pilihan', 'Rangkaian listrik di rumah umumnya …', 1, ['seri', 'paralel', 'terbuka'], 'Paralel agar alat dapat dinyalakan sendiri-sendiri.'],
                ],
                'collabQ' => [['benar_salah', 'Listrik mengalir pada rangkaian tertutup.', true, [], 'Benar.'], ['pilihan', 'Benda berikut yang termasuk konduktor adalah …', 0, ['paku', 'karet', 'kertas'], 'Paku dari logam.'], ['pilihan', 'Cara menghemat listrik adalah …', 2, ['menyalakan TV tanpa ditonton', 'membuka kulkas lama', 'mematikan lampu saat siang'], 'Matikan alat yang tidak dipakai.']],
                'board' => 'Gambarlah rangkaian seri dengan 2 lampu dan rangkaian paralel dengan 2 lampu. Beri tanda arah aliran listrik.',
                'summary' => ['Rangkaian listrik: baterai, kabel, saklar, dan lampu.', 'Seri: satu jalur. Paralel: bercabang.', 'Konduktor menghantarkan listrik, isolator tidak.'],
            ],
            [
                'school' => 1, 'owner' => 'maya.sari'.$C, 'reviewer' => 'hadi.prasetyo'.$C, 'collab' => 'dimas.anggara'.$C,
                'title' => 'My Daily Activities', 'short' => 'daily activities', 'subject' => 'Bahasa Inggris', 'grade' => 6, 'topic' => 'Menceritakan kegiatan sehari-hari dengan simple present tense',
                'desc' => 'Siswa menyebutkan kegiatan sehari-hari dan waktunya dalam bahasa Inggris, menyusun rutinitas, dan menceritakannya dengan kalimat sederhana.',
                'book' => 'My Next Words Grade 6 (Kurikulum Merdeka)', 'emoji' => '⏰', 'color' => '#7A4FB5', 'soft' => '#F5F0FF',
                'obj' => [['Menyebutkan kegiatan sehari-hari dalam bahasa Inggris.', 'Siswa dapat menyebutkan minimal enam kegiatan harian.'], ['Menyebutkan waktu dengan "at … o\'clock".', 'Siswa dapat memasangkan kegiatan dengan waktunya.'], ['Menceritakan rutinitas dengan simple present tense.', 'Siswa dapat menulis tiga kalimat rutinitas, misalnya "I wake up at five o\'clock."']],
                'intro' => 'Good morning, class! What time do you wake up? I wake up at five o\'clock. Today we will talk about our daily activities in English. Let\'s start!',
                'conceptTitle' => 'Daily activities', 'concept' => 'Kita memakai simple present tense untuk kebiasaan sehari-hari. Contoh: I take a bath. She goes to school. They play football.',
                'cards' => [['I wake up …', 'at five o\'clock. (pukul lima)'], ['I have breakfast …', 'at six o\'clock. (sarapan)'], ['She goes / He plays', 'Untuk she, he, it, kata kerja diberi -s atau -es.']],
                'extra' => "Morning = pagi   Afternoon = siang/sore\nEvening = petang   Night = malam",
                'dd' => ['title' => 'Morning or evening?', 'instruction' => 'Drag each activity to the right time. Seret kegiatan ke waktu yang tepat.', 'targets' => ['In the morning', 'In the afternoon', 'In the evening'], 'hint' => 'Breakfast is in the morning. Dinner is in the evening.',
                    'items' => [['Wake up', 0], ['Have breakfast', 0], ['Go to school', 0], ['Have lunch', 1], ['Take a nap', 1], ['Have dinner', 2], ['Study at night', 2]]],
                'match' => ['title' => 'Match the meaning', 'pairs' => [['Wake up', 'Bangun tidur'], ['Take a bath', 'Mandi'], ['Brush my teeth', 'Menggosok gigi'], ['Go to bed', 'Pergi tidur'], ['Do homework', 'Mengerjakan PR']]],
                'seq' => ['title' => 'My morning routine', 'instruction' => 'Put the activities in order. Urutkan kegiatan pagi hari.', 'items' => ['Wake up', 'Take a bath', 'Get dressed', 'Have breakfast', 'Go to school'], 'hint' => 'First you wake up, last you go to school.'],
                'quiz' => [
                    ['pilihan', '"Mandi" in English is …', 1, ['go to bed', 'take a bath', 'have lunch'], 'Take a bath = mandi.'],
                    ['pilihan', 'She … to school at seven o\'clock.', 2, ['go', 'going', 'goes'], 'She/he/it + verb-s/es: goes.'],
                    ['benar_salah', '"Have dinner" artinya makan malam.', true, [], 'Correct.'],
                    ['pilihan', 'I go to bed … nine o\'clock.', 0, ['at', 'on', 'in'], 'Use "at" for clock time.'],
                ],
                'collabQ' => [['pilihan', '"Brush my teeth" artinya …', 1, ['menyisir rambut', 'menggosok gigi', 'mencuci tangan'], 'Menggosok gigi.'], ['benar_salah', 'He play football every afternoon.', false, [], 'Correct form: He plays football.'], ['pilihan', 'We have lunch in the …', 2, ['night', 'morning', 'afternoon'], 'Lunch is in the afternoon.']],
                'board' => 'Write three sentences about your daily activities. Example: I wake up at five o\'clock.',
                'summary' => ['Simple present tense dipakai untuk kebiasaan sehari-hari.', 'Gunakan "at … o\'clock" untuk menyebut jam.', 'Untuk she, he, dan it, kata kerja ditambah -s atau -es.'],
            ],
        ];
    }
}
