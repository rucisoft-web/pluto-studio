<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AuditEvent;
use App\Models\Comment;
use App\Models\ExportJob;
use App\Models\Page;
use App\Models\Project;
use App\Models\ProjectCollaborator;
use App\Models\ProjectObjective;
use App\Models\ProjectSource;
use App\Models\ProjectVersion;
use App\Models\Review;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Services\PackageBuilder;
use App\Services\Snapshot;
use App\Services\Templates;
use App\Services\Validator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Data contoh: 3 sekolah (masing-masing 7 guru), admin platform, kurator,
 * dan 20 Pluto Media lengkap (3 di sini + 17 di MateriTambahanSeeder) yang sudah ditelaah dan diekspor.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'PlutoDemo2026';

    protected array $assets = [];
    protected ?Project $project = null;
    protected ?User $owner = null;

    public function run(): void
    {
        $this->command?->info('Membuat data contoh Pluto Edukasi…');
        $pw = self::PASSWORD;

        $admin = $this->user('Admin Platform Pluto', 'admin@pluto-demo.id', ['is_platform_admin' => true]);
        $kurator = $this->user('Dewi Kurniasih (Kurator)', 'kurator@pluto-demo.id', ['is_curator' => true]);

        $schools = [
            ['name' => 'SD Negeri Harapan Bangsa', 'npsn' => '90000001', 'city' => 'Kota Bandung', 'address' => 'Jl. Merdeka No. 12, Bandung', 'code' => 'HARAPAN1', 'domain' => 'sdnharapan', 'teachers' => [
                ['Siti Rahmawati, S.Pd.', 'admin_sekolah'], ['Rina Kartika, S.Pd.', 'guru'], ['Ahmad Fauzi, S.Pd.', 'penelaah'],
                ['Bambang Sutrisno, S.Pd.', 'guru'], ['Nur Aini, S.Pd.', 'guru'], ['Yohanes Pratama, S.Pd.', 'guru'], ['Lestari Wulandari, S.Pd.', 'guru', 'menunggu'],
            ]],
            ['name' => 'SD Muhammadiyah Cendekia', 'npsn' => '90000002', 'city' => 'Kota Yogyakarta', 'address' => 'Jl. Kaliurang Km 5, Yogyakarta', 'code' => 'CENDEKIA', 'domain' => 'sdcendekia', 'teachers' => [
                ['Hadi Prasetyo, M.Pd.', 'admin_sekolah'], ['Maya Sari, S.Pd.', 'penelaah'], ['Dimas Anggara, S.Pd.', 'guru'],
                ['Fitri Handayani, S.Pd.', 'guru'], ['Rudi Hartono, S.Pd.', 'guru'], ['Ayu Lestari, S.Pd.', 'guru'], ['Galih Wicaksono, S.Pd.', 'guru'],
            ]],
            ['name' => 'SD Negeri Tunas Nusantara', 'npsn' => '90000003', 'city' => 'Kota Makassar', 'address' => 'Jl. Sultan Alauddin No. 45, Makassar', 'code' => 'TUNASNUS', 'domain' => 'sdntunas', 'teachers' => [
                ['Andi Baso Mappanyukki, S.Pd.', 'admin_sekolah'], ['Kartini Daeng Ngai, S.Pd.', 'penelaah'], ['Yusuf Rahman, S.Pd.', 'guru'],
                ['Putri Ayuningsih, S.Pd.', 'guru'], ['Irwan Saputra, S.Pd.', 'guru'], ['Sri Wahyuni, S.Pd.', 'guru'], ['Michael Tandi, S.Pd.', 'guru'],
            ]],
        ];

        $made = [];
        foreach ($schools as $si => $s) {
            $school = School::updateOrCreate(['npsn' => $s['npsn']], ['name' => $s['name'], 'jenjang' => 'SD', 'city' => $s['city'], 'address' => $s['address'], 'status' => 'aktif', 'ai_daily_quota' => 200, 'join_code' => $s['code']]);
            $users = [];
            foreach ($s['teachers'] as $ti => $t) {
                $email = $this->slugName($t[0]).'@'.$s['domain'].'.sch.id';
                $u = $this->user($t[0], $email);
                SchoolMembership::updateOrCreate(['school_id' => $school->id, 'user_id' => $u->id], ['role' => $t[1], 'status' => $t[2] ?? 'aktif']);
                $users[] = $u;
            }
            $made[$si] = ['school' => $school, 'users' => $users];
        }

        // Pluto Media contoh lengkap
        [$s1, $s2, $s3] = [$made[0], $made[1], $made[2]];
        $pa = $this->pecahan($s1['school'], $s1['users'][1], $s1['users'][3]);
        $this->publishFlow($pa, $s1['users'][1], $s1['users'][2]);
        $pb = $this->tataSurya($s2['school'], $s2['users'][2], $s2['users'][3]);
        $this->publishFlow($pb, $s2['users'][2], $s2['users'][1]);
        $pc = $this->budaya($s3['school'], $s3['users'][2], $s3['users'][4]);
        $this->publishFlow($pc, $s3['users'][2], $s3['users'][1]);

        // Proyek tambahan dalam berbagai status
        $this->templateProject($s1['school'], $s1['users'][3], 'Huruf Kapital dan Tanda Baca', 'Bahasa Indonesia', 2, 'Menulis kalimat dengan huruf kapital', 'pelajaran', 'menunggu_tinjauan', $s1['users'][2]);
        $this->templateProject($s1['school'], $s1['users'][4], 'Hidup Rukun dalam Keberagaman', 'Pendidikan Pancasila', 3, 'Gotong royong di sekolah', 'kuis');
        $this->templateProject($s2['school'], $s2['users'][4], 'Bilangan Cacah sampai 1.000', 'Matematika', 2, 'Nilai tempat ratusan', 'pelajaran');
        $this->templateProject($s3['school'], $s3['users'][3], 'Siklus Air', 'IPAS', 5, 'Proses penguapan dan pengembunan', 'eksplorasi', 'perlu_revisi');

        // 17 Pluto Media tambahan (kelas 1–6) + daftar contoh untuk Pluto Player
        $this->call(MateriTambahanSeeder::class);

        $this->command?->info('Selesai. Semua akun contoh memakai kata sandi: '.$pw);
        $this->command?->table(['Peran', 'Email'], [
            ['Admin platform', $admin->email], ['Kurator', $kurator->email],
            ['Admin sekolah (Bandung)', $s1['users'][0]->email], ['Guru Matematika 4 (Bandung)', $s1['users'][1]->email], ['Penelaah (Bandung)', $s1['users'][2]->email],
            ['Guru IPAS 6 (Yogyakarta)', $s2['users'][2]->email], ['Guru IPAS 5 (Makassar)', $s3['users'][2]->email],
        ]);
    }

    // ---------------------------------------------------------------- utilitas

    protected function slugName(string $name): string
    {
        $n = preg_replace('/,.*$/', '', $name);
        $parts = array_values(array_filter(explode(' ', Str::lower(Str::ascii($n)))));
        return preg_replace('/[^a-z.]/', '', $parts[0].'.'.end($parts));
    }

    protected function user(string $name, string $email, array $flags = []): User
    {
        $u = User::firstOrNew(['email' => $email]);
        $u->name = $name;
        if (! $u->exists) {
            $u->password = self::PASSWORD;
        }
        $u->status = 'aktif';
        $u->forceFill($flags + ['is_platform_admin' => false, 'is_curator' => false]);
        $u->save();
        return $u;
    }

    /** ID media tetap untuk data contoh, sama dengan yang dipakai data contoh Pluto Marketplace (agar kiriman Studio cocok dengan karya yang sudah tayang). */
    public static function demoMediaId(string $title): string
    {
        $h = md5('pluto-demo-media|'.mb_strtolower(trim($title)));
        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }

    protected function newProject(School $school, User $owner, array $data): Project
    {
        $old = Project::withTrashed()->where('school_id', $school->id)->where('title', $data['title'])->first();
        // media_id dipertahankan agar materi yang sudah diimpor di IFP dikenali sebagai materi yang sama
        $mediaId = $old?->media_id ?? self::demoMediaId($data['title']);
        if ($old) {
            $old->forceDelete();
        }
        $p = Project::create($data + ['media_id' => $mediaId, 'owner_id' => $owner->id, 'school_id' => $school->id, 'jenjang' => 'SD', 'status' => 'draf', 'rights_mode' => 'school']);
        $this->project = $p;
        $this->owner = $owner;
        $this->assets = [];
        return $p;
    }

    protected function asset(string $file, string $alt, string $attribution = 'Ilustrasi dibuat oleh tim Pluto Edukasi untuk data contoh'): string
    {
        if (isset($this->assets[$file])) {
            return $this->assets[$file];
        }
        $src = database_path('seeders/media/'.$file);
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $kind = in_array($ext, ['mp3', 'ogg', 'wav', 'm4a'], true) ? 'audio' : ($ext === 'mp4' ? 'video' : 'image');
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'mp3' => 'audio/mpeg', 'mp4' => 'video/mp4'][$ext] ?? 'application/octet-stream';
        $key = 'assets/'.$this->project->school_id.'/contoh/'.Str::uuid().'.'.$ext;
        $disk = Storage::disk(config('pluto.storage_disk'));
        $disk->put($key, file_get_contents($src));
        $w = $h = null;
        $dur = null;
        if ($kind === 'image') {
            [$w, $h] = getimagesize($src);
        }
        if ($file === 'orbit-planet.mp4') {
            [$w, $h, $dur] = [960, 540, 20];
        }
        if ($file === 'gamelan-sintesis.mp3') {
            $dur = 17.5;
        }
        $a = Asset::create([
            'school_id' => $this->project->school_id, 'project_id' => $this->project->id, 'uploaded_by' => $this->owner->id,
            'kind' => $kind, 'original_name' => $file, 'mime' => $mime, 'ext' => $ext, 'size' => filesize($src),
            'sha256' => hash_file('sha256', $src), 'storage_key' => $key, 'width' => $w, 'height' => $h, 'duration_seconds' => $dur,
            'alt_text' => $alt, 'rights' => 'milik_sendiri', 'attribution' => $attribution, 'status' => 'siap',
        ]);
        return $this->assets[$file] = 'asset:'.$a->id;
    }

    protected function c(string $type, int $x, int $y, int $w, int $h, array $props, string $name, array $extra = []): array
    {
        return array_merge(['id' => Templates::id(), 'type' => $type, 'name' => $name, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'opacity' => 1,
            'locked' => false, 'hidden' => false, 'group' => null, 'shadow' => false, 'anim' => 'none', 'objectives' => [], 'props' => $props], $extra);
    }

    protected function t(string $text, int $x, int $y, int $w, int $h, array $props = [], string $name = 'Teks', array $extra = []): array
    {
        return $this->c('text', $x, $y, $w, $h, array_merge(['text' => $text, 'fontSize' => 40, 'color' => '#13254B', 'bold' => false, 'italic' => false, 'underline' => false,
            'align' => 'left', 'valign' => 'top', 'bg' => '', 'font' => 'rounded', 'lineHeight' => 1.3, 'speak' => false, 'padding' => 20, 'radius' => 0], $props), $name, $extra);
    }

    protected function title(string $text, string $color = '#13254B', array $props = []): array
    {
        return $this->t($text, 120, 60, 1680, 120, array_merge(['fontSize' => 64, 'bold' => true, 'color' => $color], $props), 'Judul', ['anim' => 'slide-up']);
    }

    protected function btn(string $label, string $action, int $x, int $y, int $w = 320, int $h = 100, array $props = [], string $name = 'Tombol'): array
    {
        return $this->c('button', $x, $y, $w, $h, array_merge(['label' => $label, 'action' => $action, 'target' => '', 'bg' => '#1769C2', 'color' => '#FFFFFF', 'fontSize' => 34, 'radius' => 20, 'speakText' => ''], $props), $name);
    }

    protected function next(string $label = 'Lanjut ▶'): array
    {
        return $this->btn($label, 'next', 1480, 900, 320, 100, [], 'Tombol lanjut');
    }

    protected function tts(string $text, int $x, int $y, int $w = 380, int $h = 100, string $label = '🔊 Dengarkan'): array
    {
        return $this->c('tts', $x, $y, $w, $h, ['text' => $text, 'label' => $label, 'rate' => 0.95, 'pitch' => 1, 'bg' => '#0B7C75', 'color' => '#FFFFFF', 'fontSize' => 32, 'radius' => 20], 'Bacakan');
    }

    protected function act(array $params, int $x = 160, int $y = 200, int $w = 1600, int $h = 760, string $name = 'Aktivitas'): array
    {
        return $this->c('activity', $x, $y, $w, $h, $params, $name, ['shadow' => true]);
    }

    protected function bg(string $color, ?string $image = null, string $gradient = ''): array
    {
        return ['color' => $color, 'image' => $image, 'fit' => 'cover', 'gradient' => $gradient];
    }

    protected function pages(Project $p, array $pages): array
    {
        $uids = [];
        foreach ($pages as $i => $pg) {
            $uid = $pg['uid'] ?? (string) Str::uuid();
            Page::create([
                'project_id' => $p->id, 'uid' => $uid, 'sort' => $i, 'title' => $pg['title'], 'kind' => $pg['kind'] ?? 'materi',
                'duration_minutes' => $pg['min'] ?? 4, 'background' => $pg['bg'] ?? $this->bg('#FFFFFF'), 'components' => $pg['c'],
                'objective_ids' => $pg['obj'] ?? [], 'teacher_notes' => $pg['notes'] ?? null, 'transition' => $pg['tr'] ?? 'fade', 'updated_by' => $p->owner_id,
            ]);
            $uids[] = $uid;
        }
        return $uids;
    }

    protected function objectives(Project $p, array $list): array
    {
        $ids = [];
        foreach ($list as $i => [$code, $text, $ind]) {
            $ids[] = ProjectObjective::create(['project_id' => $p->id, 'code' => $code, 'text' => $text, 'indicator' => $ind, 'sort' => $i])->id;
        }
        return $ids;
    }

    protected function q(string $kind, string $prompt, $answer, array $options = [], string $explanation = ''): array
    {
        return ['kind' => $kind, 'prompt' => $prompt, 'options' => $kind === 'benar_salah' ? ['Benar', 'Salah'] : $options, 'answer' => $answer, 'explanation' => $explanation];
    }

    // ---------------------------------------------------------------- Matematika Kelas 4

    protected function pecahan(School $school, User $owner, User $collab): Project
    {
        $p = $this->newProject($school, $owner, [
            'title' => 'Mengenal Pecahan', 'grade' => 4, 'phase' => 'B', 'subject' => 'Matematika', 'topic' => 'Pecahan sebagai bagian dari keseluruhan',
            'description' => 'Siswa mengenal pecahan melalui benda sehari-hari (pizza, cokelat, kue), menentukan pembilang dan penyebut, mewarnai pecahan, dan membandingkan pecahan berpenyebut sama. Dirancang untuk dimainkan bergiliran di IFP.',
            'duration_minutes' => 70, 'prerequisites' => 'Siswa memahami pembagian sama banyak dan membilang sampai 100.',
        ]);
        ProjectCollaborator::create(['project_id' => $p->id, 'user_id' => $collab->id]);
        [$o1, $o2, $o3] = $this->objectives($p, [
            ['TP 4.1', 'Menjelaskan pecahan sebagai bagian dari keseluruhan yang dibagi sama besar.', 'Siswa dapat menyebutkan arti ½, ¼, dan ¾ dengan contoh benda.'],
            ['TP 4.2', 'Menentukan pembilang dan penyebut dari gambar atau benda.', 'Siswa dapat menuliskan pecahan dari bagian gambar yang diwarnai.'],
            ['TP 4.3', 'Membandingkan dua pecahan yang penyebutnya sama.', 'Siswa dapat memilih pecahan yang lebih besar dengan alasan.'],
        ]);
        ProjectSource::create(['project_id' => $p->id, 'kind' => 'buku', 'title' => 'Buku Siswa Matematika untuk SD/MI Kelas IV (Kurikulum Merdeka)', 'author' => 'Kemendikbudristek', 'publisher' => 'Pusat Perbukuan', 'edition' => '2022', 'pages' => '20–45', 'rights' => 'izin_tertulis', 'attribution' => 'Rujukan konsep pecahan; teks disusun ulang oleh guru. Izin tertulis untuk publikasi di Marketplace (data contoh).']);
        ProjectSource::create(['project_id' => $p->id, 'kind' => 'lainnya', 'title' => 'Ilustrasi pizza, cokelat, dan bolu', 'author' => 'Tim Pluto Edukasi', 'rights' => 'milik_sendiri', 'attribution' => 'Dibuat khusus untuk materi ini.']);

        $bgImg = $this->asset('bg-pecahan.png', 'Latar krem dengan motif lingkaran pecahan');
        $pizza = $this->asset('pizza-4.png', 'Pizza dipotong menjadi 4 bagian sama besar, satu potong diambil');
        $coklat = $this->asset('cokelat-6.png', 'Cokelat batang 6 kotak, 2 kotak sudah dimakan');
        $bolu = $this->asset('bolu-8.png', 'Kue bolu dipotong 8 bagian, 3 bagian sudah diambil');
        $diag = $this->asset('pecahan-diagram.png', 'Pecahan tiga per empat ditulis besar');

        $intro = 'Halo anak-anak! Pernahkah kalian berbagi pizza dengan teman? Jika satu pizza dipotong menjadi empat bagian yang sama besar, setiap bagian disebut seperempat. Hari ini kita belajar pecahan.';
        $hidden = $this->t("Contoh lain:\nSemangka dibelah 2 sama besar → tiap bagian ½\nRoti dibagi 3 sama besar → tiap bagian ⅓", 1040, 650, 760, 220, ['fontSize' => 32, 'bg' => '#FFF4D6', 'radius' => 20], 'Contoh tersembunyi', ['hidden' => true, 'anim' => 'zoom']);
        $pages = [
            ['title' => 'Pembukaan', 'min' => 5, 'bg' => $this->bg('#FFFAEE', $bgImg), 'obj' => [$o1], 'notes' => "Apersepsi: tanyakan siapa yang pernah berbagi makanan dengan saudara.\nKetuk tombol Dengarkan agar siswa mendengar pengantar.\nTanyakan: apakah pembagiannya adil jika potongannya tidak sama besar?", 'c' => [
                $this->title('🍕 Mengenal Pecahan'),
                $this->t($intro, 140, 210, 980, 420, ['fontSize' => 40, 'speak' => true, 'bg' => '#FFFFFF', 'radius' => 24], 'Pengantar'),
                $this->c('image', 1180, 190, 600, 600, ['asset' => $pizza, 'alt' => 'Pizza dipotong menjadi 4 bagian sama besar', 'fit' => 'contain', 'radius' => 0, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Gambar pizza', ['anim' => 'zoom']),
                $this->tts($intro, 140, 670),
                $this->c('shape', 560, 670, 560, 100, ['shape' => 'rect', 'fill' => '#13254B', 'stroke' => '#13254B', 'strokeWidth' => 0, 'radius' => 24, 'label' => 'Kelas 4 · Fase B', 'labelColor' => '#FFFFFF', 'labelSize' => 34], 'Label kelas'),
                $this->btn('Mulai belajar ▶', 'next', 1440, 880, 360, 110, ['bg' => '#E2A021', 'color' => '#13254B'], 'Tombol mulai'),
            ]],
            ['title' => 'Apa itu pecahan?', 'min' => 8, 'bg' => $this->bg('#FFFFFF'), 'obj' => [$o1], 'notes' => "Minta seorang siswa menyentuh titik kuning pada potongan pizza.\nBalik kartu untuk membahas arti ½.\nTombol \"Contoh lain\" memunculkan contoh tambahan.", 'c' => [
                $this->title('Apa itu pecahan?'),
                $this->t('Pecahan adalah bagian dari satu benda utuh yang dibagi menjadi bagian-bagian yang SAMA BESAR.', 140, 190, 860, 260, ['fontSize' => 42, 'speak' => true], 'Definisi'),
                $this->c('image', 1060, 180, 560, 560, ['asset' => $pizza, 'alt' => 'Pizza 4 potong, satu potong terpisah', 'fit' => 'contain', 'radius' => 0, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Pizza'),
                $this->c('hotspot', 1390, 260, 120, 120, ['label' => '¼', 'reveal' => 'Ini 1 bagian dari 4 bagian yang sama besar. Ditulis ¼, dibaca seperempat.', 'color' => 'rgba(255,212,94,.6)', 'border' => '#E2A021', 'speak' => true, 'popSide' => 'left'], 'Hotspot seperempat'),
                $this->c('card', 140, 480, 420, 300, ['title' => 'Apa artinya ½?', 'body' => 'Sentuh kartu untuk melihat jawabannya', 'bg' => '#D3F1EE', 'color' => '#13254B', 'fontSize' => 34, 'flip' => true, 'back' => 'Satu dari dua bagian yang sama besar. Dibaca setengah.', 'backBg' => '#13254B', 'radius' => 24], 'Kartu setengah', ['shadow' => true]),
                $this->c('card', 590, 480, 420, 300, ['title' => 'Apa artinya ¾?', 'body' => 'Sentuh kartu untuk melihat jawabannya', 'bg' => '#FFF4D6', 'color' => '#13254B', 'fontSize' => 34, 'flip' => true, 'back' => 'Tiga dari empat bagian yang sama besar. Dibaca tiga perempat.', 'backBg' => '#13254B', 'radius' => 24], 'Kartu tiga perempat', ['shadow' => true]),
                $hidden,
                $this->btn('💡 Contoh lain', 'toggle', 1040, 900, 360, 100, ['target' => $hidden['id'], 'bg' => '#0B7C75'], 'Tombol contoh'),
                $this->next(),
            ]],
            ['title' => 'Pembilang dan penyebut', 'kind' => 'aktivitas', 'min' => 7, 'bg' => $this->bg('#F4FBF9'), 'obj' => [$o2], 'notes' => 'Siswa bergiliran menyeret label ke nomor yang tepat. Tekankan: penyebut = banyak bagian seluruhnya, pembilang = bagian yang diambil/diwarnai.', 'c' => [
                $this->title('Pembilang dan penyebut'),
                $this->act(['template' => 'label', 'instruction' => 'Seret setiap label ke nomor yang tepat pada pecahan tiga per empat.', 'image' => $diag, 'alt' => 'Pecahan tiga per empat',
                    'points' => [['id' => 'p1', 'x' => 50, 'y' => 30, 'answer' => 'Pembilang'], ['id' => 'p2', 'x' => 66, 'y' => 51, 'answer' => 'Garis pecahan'], ['id' => 'p3', 'x' => 50, 'y' => 71, 'answer' => 'Penyebut']],
                    'distractors' => ['Hasil bagi'], 'hint' => 'Penyebut ada di bawah garis dan menunjukkan banyak bagian seluruhnya.'], 160, 200, 1600, 680, 'Label pecahan'),
                $this->tts('Pembilang adalah angka di atas garis. Penyebut adalah angka di bawah garis.', 160, 900, 520),
                $this->next(),
            ]],
            ['title' => 'Ayo mewarnai pecahan', 'kind' => 'aktivitas', 'min' => 6, 'bg' => $this->bg('#FFFAEE', $bgImg), 'obj' => [$o1, $o2], 'notes' => 'Panggil siswa ke depan. Minta siswa menyentuh bagian lingkaran sampai membentuk ¾, lalu tekan Periksa. Ulangi dengan mode batang di layar berikutnya bila waktu cukup.', 'c' => [
                $this->title('Ayo mewarnai!'),
                $this->act(['template' => 'fraction', 'instruction' => 'Sentuh bagian lingkaran untuk mewarnai tiga perempat (¾).', 'mode' => 'circle', 'parts' => 4, 'target' => 3, 'color' => '#FFB340', 'showTarget' => true, 'hint' => 'Lingkaran punya 4 bagian. Warnai 3 di antaranya.'], 160, 190, 780, 760, 'Pecahan lingkaran'),
                $this->act(['template' => 'fraction', 'instruction' => 'Warnai dua per lima (²⁄₅) pada batang.', 'mode' => 'bar', 'parts' => 5, 'target' => 2, 'color' => '#14A39A', 'showTarget' => true], 980, 190, 780, 760, 'Pecahan batang'),
            ]],
            ['title' => 'Pecahan di sekitar kita', 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg('#FFFFFF'), 'obj' => [$o1, $o2], 'notes' => 'Aktivitas kelompok: tiap kelompok maju menyeret satu kartu. Diskusikan mengapa "2 dari 4 bagian" sama dengan setengah.', 'c' => [
                $this->title('Pecahan di sekitar kita'),
                $this->act(['template' => 'dragdrop', 'instruction' => 'Seret setiap kartu ke pecahan yang sesuai.',
                    'targets' => [['id' => 't1', 'label' => 'Setengah (½)', 'color' => '#1769C2'], ['id' => 't2', 'label' => 'Seperempat (¼)', 'color' => '#0B7C75'], ['id' => 't3', 'label' => 'Tiga perempat (¾)', 'color' => '#B3475F']],
                    'items' => [
                        ['id' => 'i1', 'label' => '1 dari 2 bagian', 'target' => 't1'], ['id' => 'i2', 'label' => '1 potong pizza dari 4', 'target' => 't2', 'image' => $pizza],
                        ['id' => 'i3', 'label' => '3 dari 4 bagian', 'target' => 't3'], ['id' => 'i4', 'label' => '2 dari 4 bagian', 'target' => 't1'],
                        ['id' => 'i5', 'label' => 'Semangka dibelah dua, ambil satu', 'target' => 't1'], ['id' => 'i6', 'label' => '1 dari 4 bagian', 'target' => 't2'],
                    ], 'hint' => '2 dari 4 bagian sama banyaknya dengan 1 dari 2 bagian.'], 160, 190, 1600, 790, 'Seret pecahan'),
            ]],
            ['title' => 'Membandingkan pecahan', 'min' => 8, 'bg' => $this->bg('#FFFFFF'), 'obj' => [$o3], 'notes' => "Tanyakan: cokelat Dina tersisa 4 dari 6 kotak, bolu tersisa 5 dari 8 potong. Mana yang dimakan lebih banyak?\nGunakan simulasi untuk menunjukkan nilai pecahan saat pembilang berubah.", 'c' => [
                $this->title('Membandingkan pecahan'),
                $this->c('image', 140, 190, 520, 350, ['asset' => $coklat, 'alt' => 'Cokelat 6 kotak, 2 kotak dimakan', 'fit' => 'contain', 'radius' => 16, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Cokelat'),
                $this->t('Cokelat: 2 dari 6 kotak dimakan → ²⁄₆', 140, 550, 520, 130, ['fontSize' => 32, 'bg' => '#FFF4D6', 'radius' => 16], 'Keterangan cokelat'),
                $this->c('image', 140, 700, 520, 300, ['asset' => $bolu, 'alt' => 'Bolu 8 potong, 3 potong diambil', 'fit' => 'contain', 'radius' => 16, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Bolu'),
                $this->act(['template' => 'simulation', 'instruction' => 'Geser pembilang. Jika penyebutnya sama, pecahan dengan pembilang lebih besar nilainya lebih besar.',
                    'variables' => [['name' => 'a', 'label' => 'Pembilang', 'min' => 0, 'max' => 8, 'step' => 1, 'value' => 3, 'unit' => ''], ['name' => 'b', 'label' => 'Penyebut', 'min' => 1, 'max' => 8, 'step' => 1, 'value' => 8, 'unit' => '']],
                    'formula' => 'a / b', 'outputLabel' => 'Nilai pecahan (desimal)', 'outputUnit' => '', 'color' => '#E2A021',
                    'reflection' => 'Apa yang terjadi jika pembilang sama dengan penyebut?'], 720, 190, 1080, 680, 'Simulasi pecahan'),
                $this->next(),
            ]],
            ['title' => 'Kuis pecahan', 'kind' => 'aktivitas', 'min' => 10, 'bg' => $this->bg('#EEF4FD'), 'obj' => [$o1, $o2, $o3], 'notes' => 'Kerjakan bersama. Aktifkan Mode Guru untuk membuka kunci jawaban bila perlu.', 'c' => [
                $this->title('Kuis pecahan'),
                $this->act(['template' => 'quiz', 'instruction' => 'Pilih jawaban yang benar. Tekan Periksa setelah memilih.', 'shuffle' => false, 'showScore' => true, 'questions' => [
                    $this->q('pilihan', 'Sebuah roti dibagi 4 sama besar. Satu bagiannya adalah …', 1, ['½', '¼', '¾', '⅓'], 'Satu dari empat bagian sama besar adalah seperempat (¼).'),
                    $this->q('pilihan', 'Pada pecahan ⅗, angka 5 disebut …', 2, ['Pembilang', 'Garis pecahan', 'Penyebut'], 'Angka di bawah garis adalah penyebut.'),
                    $this->q('benar_salah', 'Jika pizza dipotong menjadi 4 bagian yang TIDAK sama besar, tiap bagian tetap disebut ¼.', false, [], 'Pecahan mensyaratkan bagian yang sama besar.'),
                    $this->q('pilihan', 'Mana yang lebih besar?', 0, ['⁵⁄₈', '³⁄₈', 'Sama besar'], 'Penyebut sama, maka bandingkan pembilang: 5 > 3.'),
                    $this->q('isian', 'Bolu dipotong 8 sama besar. Tiga potong diambil. Pecahan bagian yang diambil adalah … (contoh: 1/2)', ['3/8', '³⁄₈'], [], 'Tiga dari delapan bagian ditulis 3/8.'),
                ]], 160, 190, 1600, 800, 'Kuis'),
            ]],
            ['title' => 'Tantangan antarkelompok', 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg('#FFFAEE', $bgImg), 'obj' => [$o3], 'notes' => 'Bagi kelas menjadi dua tim. Perwakilan tim bergantian menjawab langsung di IFP.', 'c' => [
                $this->title('Tantangan antarkelompok 🏆'),
                $this->act(['template' => 'collab', 'instruction' => 'Tim bergantian menjawab. Jawaban benar mendapat 1 poin.', 'teams' => ['Tim Merah', 'Tim Biru'], 'questions' => [
                    $this->q('benar_salah', '²⁄₄ sama dengan ½.', true, [], '2 dari 4 bagian sama banyaknya dengan 1 dari 2 bagian.'),
                    $this->q('pilihan', 'Mana pecahan yang paling kecil?', 0, ['¹⁄₆', '³⁄₆', '⁵⁄₆'], 'Penyebut sama, pembilang paling kecil adalah 1.'),
                    $this->q('benar_salah', 'Pada ¾, angka 3 adalah penyebut.', false, [], '3 adalah pembilang, 4 adalah penyebut.'),
                    $this->q('pilihan', 'Cokelat 6 kotak, 2 dimakan. Sisa cokelat adalah …', 1, ['²⁄₆', '⁴⁄₆', '⁶⁄₆'], 'Sisa 4 dari 6 kotak.'),
                ]], 160, 190, 1600, 800, 'Kolaborasi'),
            ]],
            ['title' => 'Gambar pecahanmu', 'kind' => 'aktivitas', 'min' => 5, 'bg' => $this->bg('#FFFFFF'), 'obj' => [$o2], 'notes' => 'Siswa menggambar benda kesukaannya lalu membaginya menjadi bagian sama besar. Simpan hasil gambar sebagai dokumentasi.', 'c' => [
                $this->title('Gambar pecahanmu ✏️'),
                $this->t('Gambarlah benda kesukaanmu, bagi menjadi beberapa bagian sama besar, lalu tuliskan pecahannya.', 140, 180, 1640, 110, ['fontSize' => 34], 'Petunjuk'),
                $this->c('whiteboard', 140, 300, 1640, 700, ['bg' => '#FFFFFF', 'colors' => ['#13254B', '#E23D3D', '#1769C2', '#14A39A', '#E2A021'], 'width' => 8], 'Papan tulis'),
            ]],
            ['title' => 'Kesimpulan', 'kind' => 'penutup', 'min' => 5, 'bg' => $this->bg('#13254B', null, 'linear-gradient(160deg,#13254B 0%,#1769C2 100%)'), 'obj' => [$o1, $o2, $o3], 'notes' => 'Ajak siswa membacakan kesimpulan bersama-sama. Tanyakan bagian mana yang masih sulit.', 'c' => [
                $this->title('Apa yang sudah kita pelajari?', '#FFFFFF'),
                $this->t("• Pecahan = bagian dari benda utuh yang dibagi SAMA BESAR\n• Pembilang di atas garis, penyebut di bawah garis\n• Jika penyebut sama, pembilang lebih besar → pecahan lebih besar", 140, 220, 1640, 420, ['fontSize' => 44, 'color' => '#FFFFFF', 'speak' => true, 'lineHeight' => 1.5], 'Kesimpulan'),
                $this->tts('Pecahan adalah bagian dari benda utuh yang dibagi sama besar. Pembilang di atas garis, penyebut di bawah garis. Jika penyebut sama, pecahan dengan pembilang lebih besar nilainya lebih besar.', 140, 700, 420),
                $this->btn('↺ Ulang dari awal', 'first', 1440, 880, 360, 110, ['bg' => '#E2A021', 'color' => '#13254B'], 'Tombol ulang'),
            ]],
        ];
        $this->pages($p, $pages);
        Comment::create(['project_id' => $p->id, 'user_id' => $collab->id, 'page_uid' => Page::where('project_id', $p->id)->where('sort', 4)->value('uid'), 'body' => 'Kartu "semangka" bagus untuk diskusi. Bagaimana kalau ditambah gambar semangka di versi berikutnya?', 'resolved' => false]);
        return $p;
    }

    // ---------------------------------------------------------------- IPAS Kelas 6 (aspek IPA)

    protected function tataSurya(School $school, User $owner, User $collab): Project
    {
        $p = $this->newProject($school, $owner, [
            'title' => 'Sistem Tata Surya', 'grade' => 6, 'phase' => 'C', 'subject' => 'IPAS', 'topic' => 'IPA: anggota tata surya, rotasi, dan revolusi Bumi',
            'description' => 'Penjelajahan tata surya dengan video bertanya, hotspot fakta planet, urutan planet, pengelompokan planet dalam dan luar, serta rotasi dan revolusi Bumi.',
            'duration_minutes' => 70, 'prerequisites' => 'Siswa mengenal Matahari sebagai sumber cahaya dan panas.',
        ]);
        ProjectCollaborator::create(['project_id' => $p->id, 'user_id' => $collab->id]);
        [$o1, $o2, $o3] = $this->objectives($p, [
            ['TP 6.1', 'Menyebutkan anggota tata surya dan urutan planet dari Matahari.', 'Siswa dapat mengurutkan delapan planet dengan benar.'],
            ['TP 6.2', 'Menjelaskan rotasi dan revolusi Bumi beserta akibatnya.', 'Siswa dapat menghubungkan rotasi dengan siang-malam dan revolusi dengan pergantian tahun.'],
            ['TP 6.3', 'Mengelompokkan planet dalam dan planet luar berdasarkan cirinya.', 'Siswa dapat mengelompokkan planet berbatu dan planet raksasa.'],
        ]);
        ProjectSource::create(['project_id' => $p->id, 'kind' => 'buku', 'title' => 'Buku Siswa IPAS untuk SD Kelas VI (Kurikulum Merdeka)', 'author' => 'Kemendikbudristek', 'publisher' => 'Pusat Perbukuan', 'edition' => '2023', 'pages' => 'Bab 5', 'rights' => 'kutipan_wajar', 'attribution' => 'Rujukan konsep tata surya.']);
        ProjectSource::create(['project_id' => $p->id, 'kind' => 'lainnya', 'title' => 'Ilustrasi planet dan animasi orbit', 'author' => 'Tim Pluto Edukasi', 'rights' => 'milik_sendiri']);

        $space = $this->asset('bg-angkasa.png', 'Latar langit malam berbintang');
        $ts = $this->asset('tata-surya.png', 'Matahari dan delapan planet berjajar sesuai urutan');
        $vid = $this->asset('orbit-planet.mp4', 'Animasi planet mengelilingi Matahari');
        $earth = $this->asset('bumi-siang-malam.png', 'Bumi dengan sisi siang dan sisi malam serta poros rotasi');
        $pl = [];
        foreach (['merkurius', 'venus', 'bumi', 'mars', 'jupiter', 'saturnus', 'uranus', 'neptunus'] as $n) {
            $pl[$n] = $this->asset('planet-'.$n.'.png', 'Planet '.ucfirst($n));
        }
        $dark = fn () => $this->bg('#0E1A33', $space);
        $W = '#FFFFFF';
        $intro = 'Selamat datang, para penjelajah angkasa! Tata surya terdiri atas Matahari sebagai pusatnya, delapan planet, satelit seperti Bulan, asteroid, dan komet. Ayo kita jelajahi bersama.';
        // posisi planet pada gambar tata surya (gambar 1600×640 di x=160, y=200)
        $xs = ['merkurius' => 300, 'venus' => 390, 'bumi' => 490, 'mars' => 590, 'jupiter' => 760, 'saturnus' => 960, 'uranus' => 1170, 'neptunus' => 1360];
        $facts = [
            'matahari' => [70, 'Matahari adalah bintang di pusat tata surya. Cahaya Matahari sampai ke Bumi dalam ±8 menit.'],
            'merkurius' => [$xs['merkurius'], 'Merkurius: planet terdekat dengan Matahari dan paling kecil. Satu tahun di Merkurius hanya 88 hari.'],
            'bumi' => [$xs['bumi'], 'Bumi: planet ketiga, satu-satunya planet yang diketahui memiliki kehidupan dan air dalam bentuk cair.'],
            'jupiter' => [$xs['jupiter'], 'Jupiter: planet terbesar. Bintik merahnya adalah badai raksasa yang lebih besar dari Bumi.'],
            'saturnus' => [$xs['saturnus'], 'Saturnus: terkenal dengan cincinnya yang tersusun dari es dan batuan.'],
        ];
        $hot = [];
        foreach ($facts as $k => [$x, $txt]) {
            $hot[] = $this->c('hotspot', 160 + $x - 55, 200 + 320 - 55, 110, 110, ['label' => '?', 'reveal' => $txt, 'color' => 'rgba(255,212,94,.35)', 'border' => '#FFD45E', 'speak' => true, 'popSide' => $x > 900 ? 'left' : ($x < 200 ? 'right' : 'bottom')], 'Hotspot '.$k);
        }
        $pages = [
            ['title' => 'Pembukaan', 'min' => 4, 'bg' => $dark(), 'obj' => [$o1], 'notes' => 'Redupkan lampu kelas agar tampilan angkasa lebih menarik. Tanyakan: benda langit apa saja yang pernah kalian lihat?', 'c' => [
                $this->title('🪐 Sistem Tata Surya', $W),
                $this->t($intro, 140, 200, 1000, 360, ['fontSize' => 40, 'color' => $W, 'speak' => true, 'bg' => '#13254B', 'radius' => 24], 'Pengantar'),
                $this->c('image', 140, 600, 1100, 440 - 30, ['asset' => $ts, 'alt' => 'Matahari dan delapan planet', 'fit' => 'cover', 'radius' => 20, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Gambar tata surya', ['anim' => 'fade']),
                $this->c('image', 1300, 180, 460, 460, ['asset' => $pl['saturnus'], 'alt' => 'Planet Saturnus dengan cincinnya', 'fit' => 'contain', 'radius' => 0, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Saturnus', ['anim' => 'zoom']),
                $this->tts($intro, 1340, 700, 420),
                $this->btn('Mulai jelajah ▶', 'next', 1340, 850, 420, 110, ['bg' => '#E2A021', 'color' => '#13254B'], 'Tombol mulai'),
            ]],
            ['title' => 'Video: planet beredar', 'min' => 6, 'bg' => $dark(), 'obj' => [$o1, $o2], 'notes' => 'Video akan berhenti otomatis dan memunculkan pertanyaan. Beri waktu siswa berdiskusi sebelum menekan Lanjutkan.', 'c' => [
                $this->title('Amati video berikut 🎬', $W),
                $this->c('video', 340, 180, 1240, 698, ['asset' => $vid, 'poster' => $ts, 'label' => 'Planet mengelilingi Matahari', 'transcript' => 'Tata surya terdiri atas Matahari dan delapan planet. Semua planet beredar mengelilingi Matahari; gerakan ini disebut revolusi. Planet yang dekat dengan Matahari beredar lebih cepat. Bumi adalah planet ketiga dari Matahari.',
                    'cues' => [['time' => 5, 'kind' => 'question', 'text' => 'Benda langit apa yang berada di pusat tata surya?'], ['time' => 12, 'kind' => 'pause', 'text' => 'Perhatikan: planet mana yang bergerak paling cepat? Mengapa?']]], 'Video orbit', ['shadow' => true]),
                $this->next(),
            ]],
            ['title' => 'Mengenal anggota tata surya', 'min' => 8, 'bg' => $dark(), 'obj' => [$o1], 'notes' => 'Minta siswa bergiliran menyentuh tanda tanya kuning untuk membuka fakta setiap benda langit. Fakta dapat dibacakan dengan tombol suara.', 'c' => array_merge([
                $this->title('Sentuh tanda tanya untuk mengenal planet', $W, ['fontSize' => 52]),
                $this->c('image', 160, 200, 1600, 640, ['asset' => $ts, 'alt' => 'Matahari dan delapan planet berurutan', 'fit' => 'cover', 'radius' => 24, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Gambar tata surya'),
                $this->t('Urutan dari Matahari: Merkurius, Venus, Bumi, Mars, Jupiter, Saturnus, Uranus, Neptunus', 160, 860, 1260, 130, ['fontSize' => 32, 'color' => $W, 'speak' => true], 'Urutan planet'),
            ], $hot, [$this->next()])],
            ['title' => 'Urutkan planet', 'kind' => 'aktivitas', 'min' => 6, 'bg' => $dark(), 'obj' => [$o1], 'notes' => 'Jembatan keledai: "Mana Vera Bisa Menebak Jumlah Sepatu Untuk Nenek" (Merkurius–Neptunus).', 'c' => [
                $this->title('Urutkan planet dari yang terdekat dengan Matahari', $W, ['fontSize' => 50]),
                $this->act(['template' => 'sequence', 'instruction' => 'Seret kartu atau gunakan tombol ▲▼ agar urutan planet benar.', 'direction' => 'horizontal',
                    'items' => ['Merkurius', 'Venus', 'Bumi', 'Mars', 'Jupiter', 'Saturnus', 'Uranus', 'Neptunus'], 'hint' => 'Ingat: Mana Vera Bisa Menebak Jumlah Sepatu Untuk Nenek.', 'bg' => 'rgba(255,255,255,.95)'], 120, 200, 1680, 620, 'Urutkan'),
            ]],
            ['title' => 'Planet dalam dan planet luar', 'kind' => 'aktivitas', 'min' => 7, 'bg' => $dark(), 'obj' => [$o3], 'notes' => 'Jelaskan: planet dalam berukuran kecil dan berbatu; planet luar berukuran besar, tersusun dari gas atau es, dan sebagian bercincin.', 'c' => [
                $this->title('Kelompokkan planet', $W),
                $this->act(['template' => 'dragdrop', 'instruction' => 'Seret planet ke kelompok yang tepat.',
                    'targets' => [['id' => 'dalam', 'label' => 'Planet dalam (kecil, berbatu)', 'color' => '#B3475F'], ['id' => 'luar', 'label' => 'Planet luar (raksasa gas/es)', 'color' => '#1769C2']],
                    'items' => array_map(fn ($n) => ['id' => $n, 'label' => ucfirst($n), 'target' => in_array($n, ['merkurius', 'venus', 'bumi', 'mars'], true) ? 'dalam' : 'luar', 'image' => $pl[$n]], array_keys($pl)),
                    'hint' => 'Empat planet terdekat dengan Matahari adalah planet dalam.'], 160, 190, 1600, 820, 'Seret planet'),
            ]],
            ['title' => 'Rotasi dan revolusi', 'min' => 8, 'bg' => $this->bg('#F3F6FB'), 'obj' => [$o2], 'notes' => 'Peragakan dengan bola dunia atau senter: putar bola pada porosnya (rotasi), lalu bawa mengelilingi senter (revolusi).', 'c' => [
                $this->title('Rotasi dan revolusi Bumi'),
                $this->c('image', 140, 190, 620, 620, ['asset' => $earth, 'alt' => 'Bumi berotasi, separuh siang separuh malam', 'fit' => 'contain', 'radius' => 0, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Bumi'),
                $this->c('card', 820, 200, 460, 360, ['title' => '🔄 Rotasi', 'body' => 'Apa itu rotasi? Sentuh untuk membalik.', 'bg' => '#D3F1EE', 'color' => '#13254B', 'fontSize' => 34, 'flip' => true, 'back' => 'Perputaran Bumi pada porosnya selama ±24 jam. Akibatnya: terjadi siang dan malam.', 'backBg' => '#0B7C75', 'radius' => 24], 'Kartu rotasi', ['shadow' => true]),
                $this->c('card', 1320, 200, 460, 360, ['title' => '☀️ Revolusi', 'body' => 'Apa itu revolusi? Sentuh untuk membalik.', 'bg' => '#FFF4D6', 'color' => '#13254B', 'fontSize' => 34, 'flip' => true, 'back' => 'Peredaran Bumi mengelilingi Matahari selama ±365¼ hari. Akibatnya: pergantian tahun dan musim.', 'backBg' => '#13254B', 'radius' => 24], 'Kartu revolusi', ['shadow' => true]),
                $this->t('Sisi Bumi yang menghadap Matahari mengalami siang, sisi lainnya mengalami malam.', 820, 600, 960, 180, ['fontSize' => 36, 'speak' => true, 'bg' => '#FFFFFF', 'radius' => 20], 'Penjelasan'),
                $this->tts('Rotasi adalah perputaran Bumi pada porosnya selama dua puluh empat jam, menyebabkan siang dan malam. Revolusi adalah peredaran Bumi mengelilingi Matahari selama tiga ratus enam puluh lima hari, menyebabkan pergantian tahun.', 140, 860, 460),
                $this->next(),
            ]],
            ['title' => 'Pasangkan', 'kind' => 'aktivitas', 'min' => 6, 'bg' => $this->bg('#EEF4FD'), 'obj' => [$o1, $o2], 'notes' => 'Batas waktu 90 detik. Untuk siswa yang butuh waktu lebih, matikan batas waktu di Studio.', 'c' => [
                $this->title('Pasangkan istilah dan artinya'),
                $this->act(['template' => 'match', 'instruction' => 'Sentuh kartu kiri, lalu sentuh pasangannya di kanan.', 'shuffle' => true, 'timeLimit' => 90, 'pairs' => [
                    ['left' => 'Rotasi', 'right' => 'Siang dan malam'], ['left' => 'Revolusi', 'right' => 'Pergantian tahun'], ['left' => 'Matahari', 'right' => 'Bintang pusat tata surya'],
                    ['left' => 'Bulan', 'right' => 'Satelit alami Bumi'], ['left' => 'Jupiter', 'right' => 'Planet terbesar'],
                ]], 160, 190, 1600, 800, 'Pasangkan'),
            ]],
            ['title' => 'Beri label', 'kind' => 'aktivitas', 'min' => 6, 'bg' => $dark(), 'obj' => [$o1], 'notes' => 'Siswa menyeret nama benda langit ke nomor pada gambar. Gunakan tombol kaca pembesar bila gambar terlalu kecil.', 'c' => [
                $this->title('Beri nama benda langit', $W),
                $this->act(['template' => 'label', 'instruction' => 'Seret nama ke nomor yang tepat pada gambar.', 'image' => $ts, 'alt' => 'Matahari dan planet',
                    'points' => [['id' => 'p1', 'x' => 6, 'y' => 50, 'answer' => 'Matahari'], ['id' => 'p2', 'x' => 30.6, 'y' => 50, 'answer' => 'Bumi'], ['id' => 'p3', 'x' => 36.9, 'y' => 50, 'answer' => 'Mars'], ['id' => 'p4', 'x' => 47.5, 'y' => 50, 'answer' => 'Jupiter'], ['id' => 'p5', 'x' => 60, 'y' => 50, 'answer' => 'Saturnus']],
                    'distractors' => ['Bulan']], 120, 190, 1680, 820, 'Label tata surya'),
            ]],
            ['title' => 'Kuis tata surya', 'kind' => 'aktivitas', 'min' => 10, 'bg' => $this->bg('#EEF4FD'), 'obj' => [$o1, $o2, $o3], 'notes' => 'Kuis dikerjakan bersama. Gunakan pemilih nama acak di Mode Guru untuk memilih siswa yang menjawab.', 'c' => [
                $this->title('Kuis tata surya'),
                $this->act(['template' => 'quiz', 'instruction' => 'Pilih jawaban yang benar.', 'shuffle' => true, 'showScore' => true, 'questions' => [
                    $this->q('pilihan', 'Planet yang paling dekat dengan Matahari adalah …', 0, ['Merkurius', 'Venus', 'Bumi', 'Mars'], 'Merkurius adalah planet pertama.'),
                    $this->q('pilihan', 'Pergantian siang dan malam disebabkan oleh …', 1, ['Revolusi Bumi', 'Rotasi Bumi', 'Revolusi Bulan'], 'Rotasi Bumi pada porosnya menyebabkan siang dan malam.'),
                    $this->q('benar_salah', 'Jupiter termasuk planet dalam.', false, [], 'Jupiter adalah planet luar (raksasa gas).'),
                    $this->q('pilihan', 'Waktu yang diperlukan Bumi untuk satu kali revolusi adalah …', 2, ['24 jam', '30 hari', '±365¼ hari'], 'Satu kali revolusi = satu tahun.'),
                    $this->q('isian', 'Planet bercincin yang paling terkenal adalah …', ['Saturnus'], [], 'Saturnus memiliki cincin yang besar dan jelas.'),
                ]], 160, 190, 1600, 800, 'Kuis'),
            ]],
            ['title' => 'Refleksi', 'kind' => 'penutup', 'min' => 5, 'bg' => $dark(), 'obj' => [$o1, $o2], 'notes' => 'Siswa menggambar urutan planet dari ingatan. Simpan hasil gambar sebagai portofolio.', 'c' => [
                $this->title('Gambar tata surya versimu 🚀', $W),
                $this->t('Gambarkan Matahari dan planet-planet sesuai urutan yang kamu ingat.', 140, 180, 1640, 100, ['fontSize' => 34, 'color' => $W], 'Petunjuk'),
                $this->c('whiteboard', 140, 300, 1640, 700, ['bg' => '#FFFFFF', 'colors' => ['#13254B', '#E2A021', '#1769C2', '#D64545', '#14A39A'], 'width' => 8], 'Papan tulis'),
            ]],
        ];
        $this->pages($p, $pages);
        return $p;
    }

    // ---------------------------------------------------------------- IPAS Kelas 5 (aspek IPS)

    protected function budaya(School $school, User $owner, User $collab): Project
    {
        $p = $this->newProject($school, $owner, [
            'title' => 'Keragaman Budaya Indonesia', 'grade' => 5, 'phase' => 'C', 'subject' => 'IPAS', 'topic' => 'IPS: keragaman budaya daerah di Indonesia',
            'description' => 'Menjelajah peta budaya Indonesia: rumah adat, alat musik, dan tarian daerah. Siswa mendengarkan gamelan, memasangkan budaya dengan daerahnya, dan merefleksikan sikap menghargai keragaman.',
            'duration_minutes' => 70, 'prerequisites' => 'Siswa mengenal nama-nama pulau besar di Indonesia.',
        ]);
        ProjectCollaborator::create(['project_id' => $p->id, 'user_id' => $collab->id]);
        [$o1, $o2, $o3] = $this->objectives($p, [
            ['TP 5.1', 'Mengidentifikasi keragaman budaya (rumah adat, alat musik, tarian) dari berbagai daerah di Indonesia.', 'Siswa dapat menyebutkan minimal tiga contoh budaya daerah.'],
            ['TP 5.2', 'Menghubungkan unsur budaya dengan daerah asalnya.', 'Siswa dapat memasangkan rumah adat dan tarian dengan daerahnya.'],
            ['TP 5.3', 'Menunjukkan sikap menghargai keragaman budaya.', 'Siswa dapat memberi contoh sikap menghargai budaya teman yang berbeda.'],
        ]);
        ProjectSource::create(['project_id' => $p->id, 'kind' => 'buku', 'title' => 'Buku Siswa IPAS untuk SD Kelas V (Kurikulum Merdeka)', 'author' => 'Kemendikbudristek', 'publisher' => 'Pusat Perbukuan', 'edition' => '2022', 'pages' => 'Bab 8', 'rights' => 'kutipan_wajar', 'attribution' => 'Rujukan konsep keragaman budaya.']);
        ProjectSource::create(['project_id' => $p->id, 'kind' => 'lainnya', 'title' => 'Ilustrasi rumah adat, peta, dan audio gamelan sintesis', 'author' => 'Tim Pluto Edukasi', 'rights' => 'milik_sendiri']);

        $batik = $this->asset('bg-batik.png', 'Latar motif batik kawung');
        $peta = $this->asset('peta-indonesia.png', 'Peta sederhana kepulauan Indonesia');
        $gadang = $this->asset('rumah-gadang.png', 'Rumah Gadang dengan atap bergonjong');
        $joglo = $this->asset('rumah-joglo.png', 'Rumah Joglo beratap tinggi bertingkat');
        $tongkonan = $this->asset('tongkonan.png', 'Rumah Tongkonan beratap melengkung seperti perahu');
        $honai = $this->asset('honai.png', 'Rumah Honai berbentuk bulat beratap jerami');
        $gamelan = $this->asset('gamelan-sintesis.mp3', 'Alunan gamelan', 'Audio sintesis nada pentatonik oleh tim Pluto Edukasi');
        $panel = ['bg' => '#FFFFFF', 'radius' => 24];
        $intro = 'Indonesia memiliki lebih dari 1.300 suku bangsa dengan budaya yang beragam. Walaupun berbeda-beda, kita tetap satu: Bhinneka Tunggal Ika.';

        $spots = [
            ['Sumatra', 140, 150, 'Sumatra Barat: Rumah Gadang dan Tari Piring. Aceh: Tari Saman yang terkenal di dunia.'],
            ['Jawa', 520, 445, 'Jawa: Rumah Joglo, gamelan, wayang, dan batik. Jawa Barat terkenal dengan angklung.'],
            ['Kalimantan', 600, 290, 'Kalimantan: Rumah Betang (rumah panjang suku Dayak) dan alat musik sape.'],
            ['Sulawesi', 800, 215, 'Sulawesi Selatan: Rumah Tongkonan (Toraja) dan Tari Pakarena.'],
            ['Bali & Nusa Tenggara', 860, 470, 'Bali: Tari Kecak. Nusa Tenggara Timur: alat musik sasando dari daun lontar.'],
            ['Papua', 1450, 400, 'Papua: Rumah Honai, alat musik tifa, dan Tari Yospan.'],
        ];
        $hot = array_map(fn ($s) => $this->c('hotspot', 160 + $s[1] - 50, 190 + $s[2] - 50, 100, 100, ['label' => '★', 'reveal' => $s[3], 'color' => 'rgba(226,160,33,.55)', 'border' => '#B3475F', 'speak' => true, 'popSide' => $s[1] > 1000 ? 'left' : ($s[2] > 400 ? 'top' : 'bottom')], 'Hotspot '.$s[0]), $spots);

        $houses = [[$gadang, 'Rumah Gadang', 'Sumatra Barat. Atapnya bergonjong runcing seperti tanduk kerbau.'], [$joglo, 'Joglo', 'Jawa Tengah. Atapnya tinggi bertingkat, ditopang empat tiang utama (saka guru).'], [$tongkonan, 'Tongkonan', 'Sulawesi Selatan (Toraja). Atapnya melengkung seperti perahu.'], [$honai, 'Honai', 'Papua. Bentuknya bulat, beratap jerami, hangat di daerah pegunungan.']];
        $houseComps = [];
        foreach ($houses as $i => [$img, $nm, $desc]) {
            $x = 140 + $i * 420;
            $houseComps[] = $this->c('image', $x, 190, 380, 285, ['asset' => $img, 'alt' => $nm, 'fit' => 'contain', 'radius' => 20, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Gambar '.$nm, ['anim' => 'zoom']);
            $houseComps[] = $this->c('card', $x, 500, 380, 360, ['title' => $nm, 'body' => 'Dari mana asalnya? Sentuh untuk membalik.', 'bg' => '#FFF4D6', 'color' => '#13254B', 'fontSize' => 30, 'flip' => true, 'back' => $desc, 'backBg' => '#7A2E3E', 'radius' => 22], 'Kartu '.$nm, ['shadow' => true]);
        }
        $fact = $this->t('Tahukah kamu? Gamelan memakai tangga nada pentatonik (lima nada) seperti slendro dan pelog. UNESCO menetapkan gamelan sebagai Warisan Budaya Takbenda pada tahun 2021.', 980, 560, 800, 300, ['fontSize' => 32, 'bg' => '#FFF4D6', 'radius' => 20], 'Fakta gamelan', ['hidden' => true, 'anim' => 'zoom']);

        $pages = [
            ['title' => 'Pembukaan', 'min' => 4, 'bg' => $this->bg('#FAF0DE', $batik), 'obj' => [$o1], 'notes' => 'Tanyakan asal daerah orang tua atau kakek-nenek siswa. Catat di papan untuk dibahas pada layar peta.', 'c' => [
                $this->title('🇮🇩 Keragaman Budaya Indonesia', '#7A2E3E', ['bg' => '#FFFFFF', 'radius' => 24]),
                $this->t($intro, 140, 210, 900, 340, array_merge(['fontSize' => 40, 'speak' => true], $panel), 'Pengantar'),
                $this->c('image', 1080, 210, 700, 280, ['asset' => $peta, 'alt' => 'Peta Indonesia', 'fit' => 'contain', 'radius' => 20, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Peta kecil', ['anim' => 'fade', 'shadow' => true]),
                $this->tts($intro, 140, 590, 420),
                $this->t('Bhinneka Tunggal Ika = berbeda-beda tetapi tetap satu', 140, 740, 1100, 120, array_merge(['fontSize' => 36, 'bold' => true, 'color' => '#7A2E3E'], $panel), 'Semboyan'),
                $this->btn('Ayo menjelajah ▶', 'next', 1400, 880, 400, 110, ['bg' => '#7A2E3E'], 'Tombol mulai'),
            ]],
            ['title' => 'Peta budaya Nusantara', 'min' => 10, 'bg' => $this->bg('#FAF0DE', $batik), 'obj' => [$o1, $o2], 'notes' => 'Panggil enam siswa, masing-masing menyentuh satu bintang. Minta siswa lain menyebutkan budaya lain yang mereka ketahui dari daerah tersebut.', 'c' => array_merge([
                $this->title('Sentuh bintang untuk mengenal budaya daerah', '#7A2E3E', ['fontSize' => 50, 'bg' => '#FFFFFF', 'radius' => 24]),
                $this->c('image', 160, 190, 1600, 640, ['asset' => $peta, 'alt' => 'Peta sederhana kepulauan Indonesia', 'fit' => 'cover', 'radius' => 24, 'crop' => ['l' => 0, 't' => 0, 'r' => 0, 'b' => 0]], 'Peta Indonesia', ['shadow' => true]),
            ], $hot, [$this->next()])],
            ['title' => 'Rumah adat Nusantara', 'min' => 8, 'bg' => $this->bg('#FFFFFF'), 'obj' => [$o1, $o2], 'notes' => 'Sebelum membalik kartu, minta siswa menebak asal daerah dari bentuk atapnya.', 'c' => array_merge([
                $this->title('Rumah adat Nusantara 🏠', '#7A2E3E'),
            ], $houseComps, [$this->next()])],
            ['title' => 'Dengarkan gamelan', 'min' => 6, 'bg' => $this->bg('#FAF0DE', $batik), 'obj' => [$o1], 'notes' => 'Putar audio, ajak siswa mengetuk meja mengikuti ketukan gong. Tekan "Tahukah kamu?" untuk memunculkan fakta.', 'c' => [
                $this->title('Dengarkan alunan gamelan 🎶', '#7A2E3E', ['bg' => '#FFFFFF', 'radius' => 24]),
                $this->t('Gamelan adalah ansambel musik tradisional dari Jawa dan Bali. Alatnya antara lain gong, kenong, saron, bonang, dan kendang.', 140, 200, 1640, 200, array_merge(['fontSize' => 38, 'speak' => true], $panel), 'Penjelasan gamelan'),
                $this->c('audio', 140, 440, 780, 160, ['asset' => $gamelan, 'label' => 'Alunan gamelan (sintesis)', 'autoplay' => false, 'transcript' => 'Musik instrumental: nada-nada logam bergantian dalam lima nada, diselingi bunyi gong setiap empat ketukan.', 'bg' => '#FFFFFF', 'color' => '#13254B'], 'Audio gamelan', ['shadow' => true]),
                $this->t('Sentuh ▶ untuk mendengarkan. Hitung berapa kali gong berbunyi!', 140, 630, 780, 160, array_merge(['fontSize' => 32], $panel), 'Tugas mendengar'),
                $fact,
                $this->btn('💡 Tahukah kamu?', 'toggle', 980, 440, 400, 100, ['target' => $fact['id'], 'bg' => '#E2A021', 'color' => '#13254B'], 'Tombol fakta'),
                $this->next(),
            ]],
            ['title' => 'Rumah adat dari mana?', 'kind' => 'aktivitas', 'min' => 7, 'bg' => $this->bg('#FFFFFF'), 'obj' => [$o2], 'notes' => 'Aktivitas berkelompok. Setiap kelompok maju menyeret satu gambar.', 'c' => [
                $this->title('Rumah adat dari mana?', '#7A2E3E'),
                $this->act(['template' => 'dragdrop', 'instruction' => 'Seret gambar rumah adat ke daerah asalnya.',
                    'targets' => [['id' => 'sb', 'label' => 'Sumatra Barat', 'color' => '#7A2E3E'], ['id' => 'jt', 'label' => 'Jawa Tengah', 'color' => '#0B7C75'], ['id' => 'ss', 'label' => 'Sulawesi Selatan', 'color' => '#1769C2'], ['id' => 'pp', 'label' => 'Papua', 'color' => '#9A6A00']],
                    'items' => [['id' => 'h1', 'label' => 'Rumah Gadang', 'target' => 'sb', 'image' => $gadang], ['id' => 'h2', 'label' => 'Joglo', 'target' => 'jt', 'image' => $joglo], ['id' => 'h3', 'label' => 'Tongkonan', 'target' => 'ss', 'image' => $tongkonan], ['id' => 'h4', 'label' => 'Honai', 'target' => 'pp', 'image' => $honai]],
                    'hint' => 'Perhatikan bentuk atap: bergonjong, bertingkat, seperti perahu, atau bulat.'], 160, 190, 1600, 800, 'Seret rumah adat'),
            ]],
            ['title' => 'Pasangkan tarian dan alat musik', 'kind' => 'aktivitas', 'min' => 7, 'bg' => $this->bg('#FAF0DE', $batik), 'obj' => [$o2], 'notes' => 'Setelah selesai, minta siswa yang mengenal tarian tersebut memperagakan gerakan singkat.', 'c' => [
                $this->title('Pasangkan dengan daerah asalnya', '#7A2E3E', ['bg' => '#FFFFFF', 'radius' => 24]),
                $this->act(['template' => 'match', 'instruction' => 'Sentuh nama budaya di kiri, lalu sentuh daerah asalnya di kanan.', 'shuffle' => true, 'timeLimit' => 0, 'pairs' => [
                    ['left' => 'Tari Kecak', 'right' => 'Bali'], ['left' => 'Tari Saman', 'right' => 'Aceh'], ['left' => 'Sasando', 'right' => 'Nusa Tenggara Timur'],
                    ['left' => 'Tari Piring', 'right' => 'Sumatra Barat'], ['left' => 'Angklung', 'right' => 'Jawa Barat'], ['left' => 'Tifa', 'right' => 'Papua'],
                ]], 160, 190, 1600, 820, 'Pasangkan'),
            ]],
            ['title' => 'Cerdas cermat budaya', 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg('#FFFFFF'), 'obj' => [$o1, $o3], 'notes' => 'Bagi kelas menjadi tiga tim sesuai pulau. Tim bergantian menjawab di IFP.', 'c' => [
                $this->title('Cerdas cermat budaya 🏆', '#7A2E3E'),
                $this->act(['template' => 'collab', 'instruction' => 'Tim bergantian menjawab. Jawaban benar mendapat 1 poin.', 'teams' => ['Tim Garuda', 'Tim Cendrawasih', 'Tim Jalak'], 'questions' => [
                    $this->q('benar_salah', 'Menertawakan bahasa daerah teman adalah sikap menghargai keragaman.', false, [], 'Kita menghargai dengan tidak mengejek dan mau belajar dari teman.'),
                    $this->q('pilihan', 'Rumah adat Toraja disebut …', 1, ['Joglo', 'Tongkonan', 'Honai'], 'Tongkonan berasal dari Toraja, Sulawesi Selatan.'),
                    $this->q('pilihan', 'Semboyan "Bhinneka Tunggal Ika" berarti …', 0, ['Berbeda-beda tetapi tetap satu', 'Bersatu kita teguh', 'Gotong royong'], 'Semboyan ini tertulis pada lambang negara Garuda Pancasila.'),
                    $this->q('benar_salah', 'Angklung terbuat dari bambu.', true, [], 'Angklung adalah alat musik bambu dari Jawa Barat.'),
                    $this->q('pilihan', 'Sikap yang tepat saat teman merayakan hari besar agama yang berbeda adalah …', 2, ['Tidak peduli', 'Mengejek', 'Menghormati dan mengucapkan selamat bila sesuai'], 'Menghormati perbedaan membuat kita hidup rukun.'),
                    $this->q('benar_salah', 'Gamelan adalah alat musik tradisional dari Jawa dan Bali.', true, [], 'Gamelan dimainkan berkelompok dan mengiringi wayang serta tarian.'),
                ]], 160, 190, 1600, 820, 'Kolaborasi'),
            ]],
            ['title' => 'Kuis budaya', 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg('#FAF0DE', $batik), 'obj' => [$o1, $o2, $o3], 'notes' => 'Kuis individu bergiliran. Gunakan pemilih nama acak di Mode Guru.', 'c' => [
                $this->title('Kuis budaya', '#7A2E3E', ['bg' => '#FFFFFF', 'radius' => 24]),
                $this->act(['template' => 'quiz', 'instruction' => 'Pilih jawaban yang benar.', 'shuffle' => true, 'showScore' => true, 'questions' => [
                    $this->q('pilihan', 'Rumah adat dengan atap bergonjong berasal dari …', 0, ['Sumatra Barat', 'Papua', 'Jawa Tengah'], 'Rumah Gadang dari Sumatra Barat.'),
                    $this->q('pilihan', 'Alat musik sasando berasal dari …', 2, ['Bali', 'Aceh', 'Nusa Tenggara Timur'], 'Sasando dari Pulau Rote, NTT.'),
                    $this->q('benar_salah', 'Honai adalah rumah adat dari Papua.', true, [], 'Honai berbentuk bulat agar hangat di pegunungan Papua.'),
                    $this->q('pilihan', 'Tari Saman berasal dari …', 1, ['Bali', 'Aceh', 'Papua'], 'Tari Saman dari suku Gayo, Aceh.'),
                    $this->q('isian', 'Ansambel musik tradisional Jawa yang terdiri atas gong, saron, dan kendang disebut …', ['gamelan'], [], 'Gamelan terdiri atas gong, saron, bonang, kenong, dan kendang.'),
                ]], 160, 190, 1600, 820, 'Kuis'),
            ]],
            ['title' => 'Refleksi dan aksi', 'kind' => 'penutup', 'min' => 6, 'bg' => $this->bg('#FFFFFF'), 'obj' => [$o3], 'notes' => 'Minta 2–3 siswa menceritakan budaya daerahnya. Simpan gambar papan tulis sebagai dokumentasi.', 'c' => [
                $this->title('Aku bangga dengan budaya Indonesia', '#7A2E3E'),
                $this->t('Tuliskan atau gambarkan satu budaya daerahmu yang ingin kamu kenalkan kepada teman.', 140, 180, 1220, 110, ['fontSize' => 34], 'Petunjuk'),
                $this->tts('Tuliskan atau gambarkan satu budaya daerahmu yang ingin kamu kenalkan kepada teman.', 1400, 180, 380),
                $this->c('whiteboard', 140, 310, 1640, 690, ['bg' => '#FFFDF7', 'colors' => ['#13254B', '#7A2E3E', '#1769C2', '#0B7C75', '#E2A021'], 'width' => 8], 'Papan tulis'),
            ]],
        ];
        $this->pages($p, $pages);
        return $p;
    }

    // ---------------------------------------------------------------- alur versi, telaah, ekspor

    protected function publishFlow(Project $p, User $owner, User $reviewer): void
    {
        $p->refresh();
        $snap = Snapshot::build($p);
        $val = Validator::run($snap);
        if (! $val['can_export']) {
            foreach ($val['findings'] as $f) {
                if ($f['level'] === 'error') {
                    $this->command?->error('['.$p->title.'] '.$f['message']);
                }
            }
            return;
        }
        $hash = Snapshot::hash($snap);
        $v = ProjectVersion::create(['project_id' => $p->id, 'number' => 1, 'label' => '1.0.0', 'status' => 'terkunci', 'snapshot' => json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'snapshot_hash' => $hash, 'note' => 'Versi pertama untuk uji coba kelas', 'created_by' => $owner->id]);
        $rev = Review::create(['project_id' => $p->id, 'project_version_id' => $v->id, 'kind' => 'sekolah', 'requested_by' => $owner->id, 'status' => 'disetujui', 'note' => 'Materi interaktif dan sesuai tujuan. Siap dipakai di kelas.', 'reviewer_id' => $reviewer->id, 'decided_at' => now()]);
        $v->update(['status' => 'disetujui', 'approved_by' => $reviewer->id, 'approved_at' => now()]);
        $job = ExportJob::create(['project_id' => $p->id, 'project_version_id' => $v->id, 'user_id' => $owner->id, 'status' => 'menunggu', 'schema_version' => config('pluto.schema_version')]);
        $job = PackageBuilder::build($job);
        $p->update(['status' => $job->status === 'berhasil' ? 'siap_ekspor' : 'disetujui_internal', 'revision' => 1]);
        AuditEvent::log('data_contoh', $p, ['versi' => '1.0.0', 'ekspor' => $job->status]);
        $w = collect($val['findings'])->where('level', 'peringatan')->count();
        $this->command?->line(sprintf('  • %s: %d layar, ekspor %s%s', $p->title, count($snap['pages']), $job->status, $w ? " ($w peringatan)" : ''));
        if ($job->status !== 'berhasil') {
            $this->command?->error('    '.json_encode($job->log));
        }
    }

    protected function templateProject(School $s, User $owner, string $title, string $subject, int $grade, string $topic, string $tpl, string $status = 'draf', ?User $reviewer = null): void
    {
        $p = $this->newProject($s, $owner, ['title' => $title, 'grade' => $grade, 'phase' => $grade <= 2 ? 'A' : ($grade <= 4 ? 'B' : 'C'), 'subject' => $subject, 'topic' => $topic, 'duration_minutes' => 35]);
        $this->objectives($p, [[null, 'Siswa memahami '.mb_strtolower($topic).'.', null]]);
        foreach (Templates::pages($tpl, $title) as $i => $pg) {
            Page::create(['project_id' => $p->id, 'uid' => (string) Str::uuid(), 'sort' => $i, 'title' => $pg['title'], 'kind' => $pg['kind'], 'duration_minutes' => 5, 'background' => $pg['background'], 'components' => $pg['components'], 'objective_ids' => [], 'teacher_notes' => $pg['teacher_notes'], 'transition' => 'fade', 'updated_by' => $owner->id]);
        }
        if ($status !== 'draf') {
            $p->refresh();
            $snap = Snapshot::build($p);
            $v = ProjectVersion::create(['project_id' => $p->id, 'number' => 1, 'label' => '1.0.0', 'status' => 'terkunci', 'snapshot' => json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'snapshot_hash' => Snapshot::hash($snap), 'created_by' => $owner->id]);
            Review::create(['project_id' => $p->id, 'project_version_id' => $v->id, 'kind' => 'sekolah', 'requested_by' => $owner->id,
                'status' => $status === 'perlu_revisi' ? 'perlu_revisi' : 'menunggu', 'note' => $status === 'perlu_revisi' ? 'Tambahkan gambar ilustrasi dan perbesar teks pada layar 2.' : 'Mohon ditelaah sebelum dipakai minggu depan.',
                'reviewer_id' => $status === 'perlu_revisi' ? $reviewer?->id : null, 'decided_at' => $status === 'perlu_revisi' ? now() : null]);
        }
        $p->update(['status' => $status]);
    }

    protected function writeSampleIndex(array $projects): void
    {
        $dir = public_path('contoh');
        File::ensureDirectoryExists($dir);
        $items = [];
        foreach ($projects as $p) {
            $job = ExportJob::where('project_id', $p->id)->where('status', 'berhasil')->latest('id')->first();
            if (! $job) {
                continue;
            }
            $file = Str::slug($p->title).'.pluto';
            File::copy(Storage::disk(config('pluto.storage_disk'))->path($job->storage_key), $dir.'/'.$file);
            $items[] = ['file' => $file, 'title' => $p->title, 'subject' => $p->subject, 'grade' => $p->grade, 'author' => $p->owner->name, 'school' => $p->school?->name, 'topic' => $p->topic, 'media_id' => 'plm-'.$p->media_id];
        }
        File::put($dir.'/index.json', json_encode(['items' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
