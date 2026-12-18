<?php

namespace App\Services;

use Illuminate\Support\Str;

/** Templat awal proyek dan pembentuk komponen. */
class Templates
{
    public const LIST = [
        'kosong' => ['name' => 'Proyek kosong', 'desc' => 'Mulai dari satu layar kosong.'],
        'pelajaran' => ['name' => 'Pelajaran lengkap', 'desc' => 'Pembukaan, materi, contoh, aktivitas, kuis, dan penutup.'],
        'kuis' => ['name' => 'Latihan dan kuis', 'desc' => 'Petunjuk, latihan pasangkan, kuis, dan refleksi.'],
        'eksplorasi' => ['name' => 'Eksplorasi media', 'desc' => 'Video/gambar pemantik, diskusi, papan tulis, dan simpulan.'],
    ];

    public static function id(): string
    {
        return 'c'.Str::lower(Str::random(9));
    }

    public static function text(string $text, int $x, int $y, int $w, int $h, array $o = []): array
    {
        return ['id' => self::id(), 'type' => 'text', 'name' => $o['name'] ?? 'Teks', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'opacity' => 1, 'locked' => false, 'hidden' => false,
            'props' => array_merge(['text' => $text, 'fontSize' => 40, 'color' => '#13254B', 'bold' => false, 'italic' => false, 'underline' => false, 'align' => 'left', 'valign' => 'top', 'bg' => '', 'font' => 'sans', 'lineHeight' => 1.3, 'speak' => false, 'padding' => 16, 'radius' => 0], $o['props'] ?? [])];
    }

    public static function comp(string $type, int $x, int $y, int $w, int $h, array $props, string $name = ''): array
    {
        return ['id' => self::id(), 'type' => $type, 'name' => $name ?: ucfirst($type), 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'opacity' => 1, 'locked' => false, 'hidden' => false, 'props' => $props];
    }

    public static function title(string $t): array
    {
        return self::text($t, 120, 70, 1680, 130, ['name' => 'Judul', 'props' => ['fontSize' => 68, 'bold' => true]]);
    }

    public static function navButtons(): array
    {
        return [
            self::comp('button', 1500, 930, 300, 100, ['label' => 'Lanjut ▶', 'action' => 'next', 'target' => '', 'bg' => '#1769C2', 'color' => '#FFFFFF', 'fontSize' => 36, 'radius' => 20], 'Tombol lanjut'),
        ];
    }

    public static function quiz(array $questions, string $instruction = 'Pilih jawaban yang benar.'): array
    {
        return self::comp('activity', 160, 220, 1600, 680, [
            'template' => 'quiz', 'instruction' => $instruction, 'questions' => $questions, 'shuffle' => false, 'showScore' => true,
        ], 'Kuis');
    }

    /** @return list<array{title:string,kind:string,components:array,teacher_notes:?string,background:array}> */
    public static function pages(string $key, string $topic): array
    {
        $bg = fn ($c = '#FFFFFF') => ['color' => $c, 'image' => null, 'fit' => 'cover'];
        $page = fn ($title, $kind, $comps, $notes = null, $b = '#FFFFFF') => ['title' => $title, 'kind' => $kind, 'components' => $comps, 'teacher_notes' => $notes, 'background' => $bg($b)];
        $sampleQ = [
            ['kind' => 'pilihan', 'prompt' => 'Tulis pertanyaan di sini', 'options' => ['Pilihan A', 'Pilihan B', 'Pilihan C'], 'answer' => 0, 'explanation' => ''],
        ];
        switch ($key) {
            case 'pelajaran':
                return [
                    $page('Pembukaan', 'materi', [self::title($topic), self::text('Hari ini kita akan belajar tentang '.$topic.'.', 120, 260, 1100, 300, ['props' => ['fontSize' => 44]]), ...self::navButtons()], 'Sapa siswa, tanyakan pengalaman mereka terkait topik (apersepsi).', '#EAF6FB'),
                    $page('Materi inti', 'materi', [self::title('Mari kita pelajari'), self::text('Tulis penjelasan materi di sini.', 120, 240, 1000, 560), ...self::navButtons()], 'Jelaskan konsep utama dengan contoh konkret.'),
                    $page('Contoh', 'materi', [self::title('Contoh'), self::text('Tulis contoh di sini.', 120, 240, 1680, 560), ...self::navButtons()]),
                    $page('Aktivitas', 'aktivitas', [self::title('Ayo mencoba'), self::comp('activity', 160, 220, 1600, 680, ['template' => 'match', 'instruction' => 'Pasangkan kartu kiri dengan kartu kanan yang sesuai.', 'pairs' => [['left' => 'Kiri 1', 'right' => 'Kanan 1'], ['left' => 'Kiri 2', 'right' => 'Kanan 2'], ['left' => 'Kiri 3', 'right' => 'Kanan 3']], 'shuffle' => true, 'timeLimit' => 0], 'Pasangkan')], 'Panggil siswa bergiliran ke depan IFP.', '#F4FBF9'),
                    $page('Kuis', 'aktivitas', [self::title('Kuis'), self::quiz($sampleQ)]),
                    $page('Penutup', 'penutup', [self::title('Apa yang sudah kita pelajari?'), self::text("• Poin penting 1\n• Poin penting 2\n• Poin penting 3", 120, 240, 1680, 500, ['props' => ['fontSize' => 44]])], 'Ajak siswa menyimpulkan dan merefleksikan pembelajaran.', '#FFF8E6'),
                ];
            case 'kuis':
                return [
                    $page('Petunjuk', 'materi', [self::title('Latihan: '.$topic), self::text('Kerjakan latihan berikut bersama-sama. Sentuh jawaban yang menurutmu benar.', 120, 260, 1680, 300, ['props' => ['fontSize' => 44]]), ...self::navButtons()]),
                    $page('Latihan pasangkan', 'aktivitas', [self::title('Pasangkan'), self::comp('activity', 160, 220, 1600, 680, ['template' => 'match', 'instruction' => 'Pasangkan yang sesuai.', 'pairs' => [['left' => 'A', 'right' => '1'], ['left' => 'B', 'right' => '2']], 'shuffle' => true, 'timeLimit' => 0], 'Pasangkan')]),
                    $page('Kuis', 'aktivitas', [self::title('Kuis'), self::quiz($sampleQ)]),
                    $page('Refleksi', 'penutup', [self::title('Refleksi'), self::text('Bagian mana yang paling mudah? Bagian mana yang masih sulit?', 120, 260, 1680, 300, ['props' => ['fontSize' => 44]])]),
                ];
            case 'eksplorasi':
                return [
                    $page('Pemantik', 'materi', [self::title($topic), self::text('Amati gambar atau video berikut.', 120, 220, 1680, 100), ...self::navButtons()]),
                    $page('Diskusi', 'materi', [self::title('Ayo berdiskusi'), self::text('Apa yang kamu amati? Mengapa hal itu terjadi?', 120, 240, 1680, 200, ['props' => ['fontSize' => 44]]), self::comp('tts', 120, 480, 420, 110, ['text' => 'Apa yang kamu amati? Mengapa hal itu terjadi?', 'label' => '🔊 Bacakan', 'rate' => 0.95, 'pitch' => 1, 'bg' => '#14A39A', 'color' => '#FFFFFF'], 'Bacakan'), ...self::navButtons()]),
                    $page('Papan tulis', 'aktivitas', [self::title('Tuliskan idemu'), self::comp('whiteboard', 120, 220, 1680, 760, ['bg' => '#FFFFFF', 'colors' => ['#13254B', '#E23D3D', '#1769C2', '#14A39A', '#E2A021'], 'width' => 6], 'Papan tulis')]),
                    $page('Simpulan', 'penutup', [self::title('Simpulan'), self::text('Tulis simpulan di sini.', 120, 240, 1680, 500)]),
                ];
        }
        return [$page('Layar 1', 'materi', [self::title($topic)])];
    }
}
