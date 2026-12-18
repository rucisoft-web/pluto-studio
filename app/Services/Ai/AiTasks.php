<?php

namespace App\Services\Ai;

use App\Models\Asset;
use App\Models\Project;

/**
 * Definisi tugas AI (ST-AI-01..08): prompt sistem, skema keluaran terstruktur, dan konteks.
 * Data pribadi siswa tidak pernah dikirim; hanya metadata pembelajaran dan sumber.
 */
class AiTasks
{
    public const TASKS = [
        'susun_draf' => 'Susun draf materi multi-layar dari sumber',
        'kerangka' => 'Kerangka pelajaran (ST-AI-01)',
        'teks' => 'Teks bahan ajar (ST-AI-02)',
        'soal' => 'Soal dan rubrik (ST-AI-03)',
        'ilustrasi' => 'Rancangan ilustrasi (ST-AI-04)',
        'narasi' => 'Naskah narasi audio (ST-AI-05)',
        'storyboard' => 'Storyboard video pendek (ST-AI-06)',
        'aktivitas' => 'Aktivitas IFP (ST-AI-07)',
        'periksa' => 'Pemeriksaan draf (ST-AI-08)',
    ];

    public static function system(): string
    {
        return <<<TXT
Anda adalah asisten penyusun bahan ajar untuk guru Sekolah Dasar di Indonesia (Kurikulum Merdeka).
Materi akan ditampilkan di Interactive Flat Panel (IFP) kelas berukuran besar, rasio 16:9, dioperasikan dengan sentuhan.
Aturan:
- Tulis dalam Bahasa Indonesia baku yang sederhana, sesuai usia siswa pada kelas yang disebutkan.
- Teks per layar singkat dan mudah dibaca dari jarak kelas: judul pendek, paragraf maksimal 3 kalimat, poin maksimal 4 butir.
- Ikuti sumber yang diberikan guru. Jangan mengarang fakta di luar sumber; bila sumber tidak cukup, tulis secara umum dan beri catatan guru agar memeriksa.
- Jangan sertakan URL, tautan internet, kode HTML, atau JavaScript.
- Hasil Anda adalah DRAF yang akan diperiksa dan disunting guru.
TXT;
    }

    public static function context(Project $p, array $input): string
    {
        $p->loadMissing(['objectives', 'sources']);
        $lines = [];
        $lines[] = 'Judul: '.$p->title;
        $lines[] = 'Jenjang/kelas: '.$p->jenjang.' kelas '.$p->grade.($p->phase ? ' (Fase '.$p->phase.')' : '');
        $lines[] = 'Mata pelajaran: '.$p->subject;
        if ($p->topic) {
            $lines[] = 'Topik: '.$p->topic;
        }
        $lines[] = 'Alokasi waktu: '.$p->duration_minutes.' menit';
        if ($p->objectives->count()) {
            $lines[] = "Tujuan pembelajaran:";
            foreach ($p->objectives as $o) {
                $lines[] = '- '.($o->code ? $o->code.' ' : '').$o->text.($o->indicator ? ' (indikator: '.$o->indicator.')' : '');
            }
        }
        if ($p->sources->count()) {
            $lines[] = 'Sumber yang dicatat guru:';
            foreach ($p->sources as $s) {
                $lines[] = '- '.$s->title.($s->author ? ', '.$s->author : '').($s->publisher ? ', '.$s->publisher : '').($s->pages ? ', hlm. '.$s->pages : '');
            }
        }
        $ctx = implode("\n", $lines);

        $ids = array_filter(array_map('intval', (array) ($input['source_asset_ids'] ?? [])));
        if ($ids) {
            $max = config('pluto.ai.max_source_chars');
            $docs = Asset::whereIn('id', $ids)->where('project_id', $p->id)->where('kind', 'document')->get();
            foreach ($docs as $d) {
                $t = (string) $d->extracted_text;
                if ($t === '') {
                    continue;
                }
                $t = mb_substr($t, 0, $max);
                $ctx .= "\n\n<sumber_unggahan nama=\"".e($d->original_name)."\">\n".$t."\n</sumber_unggahan>";
            }
        }
        if (! empty($input['extra_text'])) {
            $ctx .= "\n\n<teks_tambahan_guru>\n".mb_substr((string) $input['extra_text'], 0, 20000)."\n</teks_tambahan_guru>";
        }
        return $ctx;
    }

    private static function questionSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'kind' => ['type' => 'string', 'enum' => ['pilihan', 'benar_salah', 'isian']],
                'prompt' => ['type' => 'string'],
                'options' => ['type' => 'array', 'items' => ['type' => 'string']],
                'answer_index' => ['type' => 'integer', 'description' => 'indeks pilihan benar (0-based); -1 jika bukan pilihan ganda'],
                'answer_bool' => ['type' => 'boolean', 'description' => 'kunci untuk benar_salah; false jika tidak relevan'],
                'accepted' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'jawaban isian yang diterima; kosong jika bukan isian'],
                'explanation' => ['type' => 'string'],
                'difficulty' => ['type' => 'string', 'enum' => ['mudah', 'sedang', 'sulit']],
            ],
            'required' => ['kind', 'prompt', 'options', 'answer_index', 'answer_bool', 'accepted', 'explanation', 'difficulty'],
            'additionalProperties' => false,
        ];
    }

    private static function obj(array $props): array
    {
        return ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
    }

    private static function arr(array $item): array
    {
        return ['type' => 'array', 'items' => $item];
    }

    private const S = ['type' => 'string'];

    /** @return array{prompt: string, schema: array, max_tokens: int} */
    public static function build(string $task, Project $p, array $in): array
    {
        $ctx = self::context($p, $in);
        $note = trim((string) ($in['instruction'] ?? ''));
        $noteLine = $note ? "\nPermintaan khusus guru: ".$note : '';
        $S = self::S;

        switch ($task) {
            case 'susun_draf':
                $n = max(2, min(15, (int) ($in['screens'] ?? 6)));
                $quiz = ! empty($in['include_quiz']);
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nSusun draf bahan ajar sebanyak $n layar untuk IFP berdasarkan konteks dan sumber di atas. Layar pertama pembukaan (apersepsi), layar terakhir penutup/refleksi.".($quiz ? ' Sertakan satu atau dua layar aktivitas berisi kuis 3-5 soal.' : ' Isi questions dengan array kosong.')." Untuk setiap layar isi teks inti, poin kunci, ide gambar (deskripsi untuk dicari/dibuat guru), naskah narasi singkat untuk dibacakan, dan catatan guru.$noteLine",
                    'schema' => self::obj([
                        'judul_saran' => $S,
                        'screens' => self::arr(self::obj([
                            'title' => $S,
                            'kind' => ['type' => 'string', 'enum' => ['materi', 'aktivitas', 'penutup']],
                            'heading' => $S,
                            'body' => $S,
                            'key_points' => self::arr($S),
                            'image_idea' => $S,
                            'narration' => $S,
                            'teacher_notes' => $S,
                            'duration_minutes' => ['type' => 'integer'],
                            'questions' => self::arr(self::questionSchema()),
                        ])),
                        'catatan_pemeriksaan' => $S,
                    ]),
                    'max_tokens' => 20000,
                ];
            case 'kerangka':
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nBuat kerangka urutan kegiatan pelajaran (pendahuluan, inti, penutup) yang sesuai alokasi waktu, beserta catatan guru untuk tiap kegiatan.$noteLine",
                    'schema' => self::obj([
                        'steps' => self::arr(self::obj([
                            'title' => $S,
                            'phase' => ['type' => 'string', 'enum' => ['pendahuluan', 'inti', 'penutup']],
                            'activity' => $S,
                            'duration_minutes' => ['type' => 'integer'],
                            'teacher_notes' => $S,
                            'media_idea' => $S,
                        ])),
                    ]),
                    'max_tokens' => 8000,
                ];
            case 'teks':
                $len = $in['length'] ?? 'pendek';
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nTulis teks bahan ajar ($len) untuk satu layar IFP tentang: ".($in['about'] ?? $p->topic ?? $p->title).". Tingkat bahasa: ".($in['level'] ?? 'sesuai kelas').". Sertakan daftar istilah penting dengan arti sederhana.$noteLine",
                    'schema' => self::obj([
                        'heading' => $S,
                        'paragraphs' => self::arr($S),
                        'terms' => self::arr(self::obj(['term' => $S, 'meaning' => $S])),
                    ]),
                    'max_tokens' => 6000,
                ];
            case 'soal':
                $count = max(1, min(20, (int) ($in['count'] ?? 5)));
                $kinds = implode(', ', (array) ($in['kinds'] ?? ['pilihan']));
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nBuat $count soal bentuk ($kinds) dengan tingkat kesulitan ".($in['difficulty'] ?? 'campuran').". Untuk pilihan ganda gunakan 3-4 pilihan. Sertakan pembahasan singkat tiap soal dan rubrik penilaian sederhana.$noteLine",
                    'schema' => self::obj([
                        'questions' => self::arr(self::questionSchema()),
                        'rubric' => self::arr(self::obj(['criteria' => $S, 'score' => ['type' => 'integer'], 'description' => $S])),
                    ]),
                    'max_tokens' => 10000,
                ];
            case 'ilustrasi':
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nRancang ilustrasi untuk: ".($in['about'] ?? $p->topic).". Gaya: ".($in['style'] ?? 'kartun ramah anak').", rasio ".($in['ratio'] ?? '16:9').", untuk usia siswa kelas {$p->grade}. Berikan deskripsi visual rinci yang dapat dipakai guru/ilustrator atau generator gambar, teks alternatif, dan kata kunci pencarian gambar berlisensi terbuka.$noteLine",
                    'schema' => self::obj([
                        'description' => $S,
                        'composition' => $S,
                        'colors' => $S,
                        'alt_text' => $S,
                        'keywords' => self::arr($S),
                        'safety_notes' => $S,
                    ]),
                    'max_tokens' => 4000,
                ];
            case 'narasi':
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nTulis naskah narasi audio berbahasa Indonesia untuk dibacakan text-to-speech, laju ".($in['rate'] ?? 'normal').", tentang: ".($in['about'] ?? $p->topic).". Kalimat pendek, mudah diucapkan, tanpa singkatan dan simbol.$noteLine",
                    'schema' => self::obj(['script' => $S, 'transcript' => $S, 'estimated_seconds' => ['type' => 'integer']]),
                    'max_tokens' => 4000,
                ];
            case 'storyboard':
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nBuat storyboard video pendek berdurasi sekitar ".((int) ($in['seconds'] ?? 90))." detik tentang: ".($in['about'] ?? $p->topic).". Untuk tiap adegan: durasi, visual, narasi, dan teks layar/subtitle.$noteLine",
                    'schema' => self::obj([
                        'scenes' => self::arr(self::obj(['duration_seconds' => ['type' => 'integer'], 'visual' => $S, 'narration' => $S, 'on_screen_text' => $S])),
                        'subtitle' => $S,
                    ]),
                    'max_tokens' => 6000,
                ];
            case 'aktivitas':
                $tpl = $in['template'] ?? 'match';
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nRancang aktivitas IFP dengan templat '$tpl' (match = pasangkan kiri-kanan; sequence = urutkan kartu, isi items dengan urutan yang BENAR; dragdrop = seret objek ke kelompok target; quiz = kuis). Isi hanya bagian yang sesuai templat; bagian lain berupa array kosong. Petunjuk harus jelas untuk siswa dan dapat dikerjakan dengan satu jari.$noteLine",
                    'schema' => self::obj([
                        'template' => ['type' => 'string', 'enum' => ['match', 'sequence', 'dragdrop', 'quiz']],
                        'instruction' => $S,
                        'pairs' => self::arr(self::obj(['left' => $S, 'right' => $S])),
                        'items' => self::arr($S),
                        'targets' => self::arr($S),
                        'drag_items' => self::arr(self::obj(['label' => $S, 'target' => $S])),
                        'questions' => self::arr(self::questionSchema()),
                        'teacher_notes' => $S,
                    ]),
                    'max_tokens' => 8000,
                ];
            case 'periksa':
                $p->loadMissing('pages');
                $content = [];
                foreach ($p->pages as $i => $pg) {
                    $texts = [];
                    foreach ($pg->components ?: [] as $c) {
                        $pr = $c['props'] ?? [];
                        foreach (['text', 'title', 'body', 'label', 'reveal', 'instruction'] as $k) {
                            if (! empty($pr[$k]) && is_string($pr[$k])) {
                                $texts[] = $pr[$k];
                            }
                        }
                        foreach ($pr['questions'] ?? [] as $q) {
                            $texts[] = 'Soal: '.($q['prompt'] ?? '').' | pilihan: '.implode('; ', $q['options'] ?? []).' | kunci: '.json_encode($q['answer'] ?? null);
                        }
                    }
                    $content[] = 'Layar '.($i + 1).' — '.$pg->title.":\n".implode("\n", $texts);
                }
                return [
                    'prompt' => "Konteks pelajaran:\n$ctx\n\nIsi draf materi saat ini:\n".mb_substr(implode("\n\n", $content), 0, 60000)."\n\nPeriksa draf di atas terhadap sumber dan tujuan: temukan kesalahan faktual, kunci jawaban yang keliru, ketidaksesuaian dengan tujuan, bahasa yang terlalu sulit untuk usia siswa, dan saran pedagogis. Jangan mengubah isi; berikan temuan untuk diperiksa guru.$noteLine",
                    'schema' => self::obj([
                        'findings' => self::arr(self::obj([
                            'level' => ['type' => 'string', 'enum' => ['penting', 'saran', 'info']],
                            'category' => ['type' => 'string', 'enum' => ['faktual', 'kunci_jawaban', 'tujuan', 'bahasa', 'pedagogis', 'aksesibilitas']],
                            'location' => $S,
                            'message' => $S,
                            'suggestion' => $S,
                        ])),
                        'summary' => $S,
                    ]),
                    'max_tokens' => 8000,
                ];
        }
        throw new \InvalidArgumentException('Tugas AI tidak dikenal.');
    }
}
