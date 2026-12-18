<?php

namespace App\Services\Ai;

use App\Services\Templates as T;

/** Mengubah hasil AI terstruktur menjadi layar & komponen Pluto. */
class DraftConverter
{
    public static function question(array $q): array
    {
        $kind = $q['kind'] ?? 'pilihan';
        $out = ['kind' => $kind, 'prompt' => $q['prompt'] ?? '', 'options' => [], 'answer' => null, 'explanation' => $q['explanation'] ?? ''];
        if ($kind === 'pilihan') {
            $out['options'] = array_values($q['options'] ?? []);
            $out['answer'] = max(0, (int) ($q['answer_index'] ?? 0));
        } elseif ($kind === 'benar_salah') {
            $out['options'] = ['Benar', 'Salah'];
            $out['answer'] = (bool) ($q['answer_bool'] ?? true);
        } else {
            $out['answer'] = array_values($q['accepted'] ?? []);
        }
        return $out;
    }

    public static function screens(array $data): array
    {
        $palette = ['#FFFFFF', '#EAF6FB', '#F4FBF9', '#FFF8E6'];
        $pages = [];
        foreach ($data['screens'] ?? [] as $i => $s) {
            $comps = [T::title($s['heading'] ?: $s['title'])];
            $qs = array_map([self::class, 'question'], $s['questions'] ?? []);
            if ($qs) {
                if (trim($s['body'] ?? '') !== '') {
                    $comps[] = T::text($s['body'], 120, 190, 1680, 90, ['props' => ['fontSize' => 32]]);
                }
                $comps[] = T::quiz($qs, 'Jawablah pertanyaan berikut.');
            } else {
                $comps[] = T::text($s['body'] ?? '', 120, 230, 1000, 520, ['name' => 'Isi', 'props' => ['fontSize' => 40]]);
                $points = array_slice($s['key_points'] ?? [], 0, 4);
                if ($points) {
                    $comps[] = T::comp('card', 1180, 230, 620, 520, [
                        'title' => 'Ingat!', 'body' => '• '.implode("\n• ", $points), 'bg' => '#FFF4D6', 'color' => '#13254B', 'fontSize' => 34, 'flip' => false, 'back' => '', 'radius' => 24,
                    ], 'Poin penting');
                }
                if (trim($s['narration'] ?? '') !== '') {
                    $comps[] = T::comp('tts', 120, 790, 380, 100, ['text' => $s['narration'], 'label' => '🔊 Bacakan', 'rate' => 0.95, 'pitch' => 1, 'bg' => '#14A39A', 'color' => '#FFFFFF'], 'Bacakan');
                }
                if ($i < count($data['screens']) - 1) {
                    $comps = array_merge($comps, T::navButtons());
                }
            }
            $notes = trim(($s['teacher_notes'] ?? '').(! empty($s['image_idea']) ? "\n\nIde gambar: ".$s['image_idea'] : ''));
            $pages[] = [
                'title' => mb_substr($s['title'] ?: 'Layar '.($i + 1), 0, 190),
                'kind' => in_array($s['kind'] ?? '', ['materi', 'aktivitas', 'penutup'], true) ? $s['kind'] : 'materi',
                'duration_minutes' => max(1, min(60, (int) ($s['duration_minutes'] ?? 3))),
                'background' => ['color' => $palette[$i % 4], 'image' => null, 'fit' => 'cover'],
                'components' => $comps,
                'teacher_notes' => '[Draf AI — periksa sebelum dipakai]'."\n".$notes,
                'objective_ids' => [],
                'transition' => 'fade',
            ];
        }
        return $pages;
    }

    public static function outline(array $data): array
    {
        $pages = [];
        foreach ($data['steps'] ?? [] as $s) {
            $pages[] = [
                'title' => mb_substr($s['title'] ?? 'Kegiatan', 0, 190),
                'kind' => ($s['phase'] ?? '') === 'penutup' ? 'penutup' : 'materi',
                'duration_minutes' => max(1, min(120, (int) ($s['duration_minutes'] ?? 5))),
                'background' => ['color' => '#FFFFFF', 'image' => null, 'fit' => 'cover'],
                'components' => [T::title($s['title'] ?? ''), T::text($s['activity'] ?? '', 120, 240, 1680, 500)],
                'teacher_notes' => '[Draf AI] '.($s['teacher_notes'] ?? '').(! empty($s['media_idea']) ? "\nIde media: ".$s['media_idea'] : ''),
                'objective_ids' => [],
                'transition' => 'none',
            ];
        }
        return $pages;
    }
}
