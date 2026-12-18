<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Validasi isi proyek sebelum ekspor (ST-EX-01..07).
 * Tingkat: error (memblokir ekspor), peringatan (perlu konfirmasi guru), info (saran).
 */
class Validator
{
    private array $f = [];

    public static function run(array $snap): array
    {
        $v = new self();
        $v->check($snap);
        $counts = ['error' => 0, 'peringatan' => 0, 'info' => 0];
        foreach ($v->f as $x) {
            $counts[$x['level']]++;
        }
        $size = array_sum(array_column($snap['assets'] ?? [], 'size'));
        return [
            'findings' => $v->f,
            'counts' => $counts,
            'can_export' => $counts['error'] === 0,
            'package_size_estimate' => $size,
            'page_count' => count($snap['pages'] ?? []),
            'asset_count' => count($snap['assets'] ?? []),
        ];
    }

    private function add(string $level, string $code, string $msg, ?string $page = null, ?string $comp = null, ?string $pageTitle = null): void
    {
        $this->f[] = ['level' => $level, 'code' => $code, 'message' => $msg, 'page_uid' => $page, 'component_id' => $comp, 'page_title' => $pageTitle];
    }

    private function check(array $s): void
    {
        $p = $s['project'];
        if (trim($p['title'] ?? '') === '') {
            $this->add('error', 'META_JUDUL', 'Judul materi belum diisi.');
        }
        if (empty($s['objectives'])) {
            $this->add('error', 'META_TUJUAN', 'Belum ada tujuan pembelajaran. Tambahkan minimal satu tujuan.');
        }
        if (empty($s['sources'])) {
            $this->add('peringatan', 'SUMBER_KOSONG', 'Belum ada sumber/rujukan yang dicatat.');
        }
        foreach ($s['sources'] ?? [] as $src) {
            if (($src['rights'] ?? 'belum_jelas') === 'belum_jelas') {
                $this->add('peringatan', 'SUMBER_HAK', 'Hak penggunaan sumber "'.$src['title'].'" belum jelas.');
            }
        }
        if (empty($s['pages'])) {
            $this->add('error', 'HALAMAN_KOSONG', 'Materi belum memiliki layar.');
            return;
        }

        // Tujuan yang belum ditautkan ke layar mana pun (ST-PR-03)
        $linked = [];
        foreach ($s['pages'] as $pg) {
            foreach ($pg['objective_ids'] ?? [] as $oid) {
                $linked[(int) $oid] = true;
            }
        }
        foreach ($s['objectives'] as $o) {
            if (! isset($linked[(int) $o['id']])) {
                $this->add('peringatan', 'TUJUAN_TANPA_AKTIVITAS', 'Tujuan "'.mb_strimwidth($o['text'], 0, 70, '…').'" belum ditautkan ke layar/aktivitas mana pun.');
            }
        }

        // Aset
        $assets = [];
        $disk = Storage::disk(config('pluto.storage_disk'));
        foreach ($s['assets'] ?? [] as $a) {
            $assets[$a['id']] = $a;
            if (! $disk->exists($a['storage_key'])) {
                $this->add('error', 'ASET_HILANG', 'Berkas aset "'.$a['name'].'" tidak ditemukan di penyimpanan.');
            }
            if (($a['rights'] ?? 'belum_jelas') === 'belum_jelas') {
                $this->add('error', 'ASET_HAK', 'Aset "'.$a['name'].'" belum memiliki keterangan hak penggunaan. Isi di Pustaka Aset.');
            }
            if ($a['kind'] === 'video') {
                if ($a['duration_seconds'] === null) {
                    $this->add('peringatan', 'VIDEO_DURASI', 'Durasi video "'.$a['name'].'" belum diketahui.');
                } elseif ($a['duration_seconds'] > config('pluto.video_max_seconds')) {
                    $this->add('error', 'VIDEO_PANJANG', 'Video "'.$a['name'].'" berdurasi '.gmdate('i:s', (int) $a['duration_seconds']).', melebihi batas 15 menit per video.');
                }
            }
        }

        $size = array_sum(array_column($s['assets'] ?? [], 'size'));
        if ($size > config('pluto.package_max_mb') * 1024 * 1024) {
            $this->add('error', 'PAKET_BESAR', 'Perkiraan ukuran paket '.round($size / 1048576, 1).' MB melebihi batas pilot '.config('pluto.package_max_mb').' MB.');
        }
        if (count($s['assets'] ?? []) + count($s['pages']) * 2 > config('pluto.package_max_files')) {
            $this->add('error', 'PAKET_BERKAS', 'Jumlah berkas dalam paket melebihi batas.');
        }

        foreach ($s['pages'] as $i => $pg) {
            $this->checkPage($pg, $i + 1, $assets);
        }
    }

    private function checkPage(array $pg, int $n, array $assets): void
    {
        $uid = $pg['uid'];
        $t = 'Layar '.$n.' · '.($pg['title'] ?? '');
        $comps = $pg['components'] ?? [];
        if (! $comps) {
            $this->add('peringatan', 'LAYAR_KOSONG', 'Layar tidak memiliki objek.', $uid, null, $t);
        }
        $bg = $pg['background']['color'] ?? '#FFFFFF';
        $bgImg = $pg['background']['image'] ?? null;
        if ($bgImg) {
            $this->assetRef($bgImg, $assets, $uid, null, $t, 'image');
        }

        foreach ($comps as $c) {
            $id = $c['id'] ?? null;
            $type = $c['type'] ?? '';
            $pr = $c['props'] ?? [];
            if (($c['hidden'] ?? false) === true) {
                continue;
            }
            $this->scanUrls($pr, $uid, $id, $t);

            $x = $c['x'] ?? 0; $y = $c['y'] ?? 0; $w = $c['w'] ?? 0; $h = $c['h'] ?? 0;
            if ($x < 0 || $y < 0 || $x + $w > 1920 || $y + $h > 1080) {
                $this->add('peringatan', 'DI_LUAR_KANVAS', 'Objek '.$this->label($c).' keluar dari batas kanvas.', $uid, $id, $t);
            } elseif ($x < 96 || $y < 54 || $x + $w > 1824 || $y + $h > 1026) {
                $this->add('info', 'ZONA_AMAN', 'Objek '.$this->label($c).' berada di luar zona aman tepi IFP (5%).', $uid, $id, $t);
            }

            switch ($type) {
                case 'text':
                    if (($pr['fontSize'] ?? 36) < 28) {
                        $this->add('peringatan', 'TEKS_KECIL', 'Ukuran huruf '.$pr['fontSize'].' terlalu kecil untuk dibaca dari jarak kelas (disarankan ≥ 28).', $uid, $id, $t);
                    }
                    $this->contrast($pr['color'] ?? '#000000', ($pr['bg'] ?? '') ?: ($bgImg ? null : $bg), $uid, $id, $t);
                    break;
                case 'image':
                    if (empty($pr['asset'])) {
                        $this->add('error', 'GAMBAR_KOSONG', 'Komponen gambar belum memiliki berkas.', $uid, $id, $t);
                    } else {
                        $this->assetRef($pr['asset'], $assets, $uid, $id, $t, 'image');
                    }
                    if (trim($pr['alt'] ?? '') === '') {
                        $this->add('peringatan', 'ALT_KOSONG', 'Gambar belum memiliki teks alternatif.', $uid, $id, $t);
                    }
                    break;
                case 'audio':
                case 'video':
                    if (empty($pr['asset'])) {
                        $this->add('error', 'MEDIA_KOSONG', 'Komponen '.$type.' belum memiliki berkas.', $uid, $id, $t);
                    } else {
                        $this->assetRef($pr['asset'], $assets, $uid, $id, $t, $type);
                    }
                    if (trim($pr['transcript'] ?? '') === '') {
                        $this->add('info', 'TRANSKRIP', 'Tambahkan transkrip/subtitle untuk '.$type.' agar lebih mudah diakses.', $uid, $id, $t);
                    }
                    break;
                case 'button':
                case 'hotspot':
                    if ($w < 80 || $h < 80) {
                        $this->add('peringatan', 'TARGET_SENTUH', 'Area sentuh '.$this->label($c).' terlalu kecil (minimal 80×80).', $uid, $id, $t);
                    }
                    if (trim($pr['label'] ?? '') === '' && $type === 'button') {
                        $this->add('error', 'TOMBOL_LABEL', 'Tombol belum memiliki label.', $uid, $id, $t);
                    }
                    break;
                case 'tts':
                    if (trim($pr['text'] ?? '') === '') {
                        $this->add('error', 'TTS_KOSONG', 'Komponen Bacakan belum berisi teks.', $uid, $id, $t);
                    }
                    break;
                case 'activity':
                    $this->checkActivity($pr, $uid, $id, $t, $assets);
                    break;
            }
        }
    }

    private function checkActivity(array $pr, string $uid, ?string $id, string $t, array $assets): void
    {
        $tpl = $pr['template'] ?? '';
        $err = fn ($m) => $this->add('error', 'AKTIVITAS', $m, $uid, $id, $t);
        if (trim($pr['instruction'] ?? '') === '') {
            $this->add('peringatan', 'PETUNJUK', 'Aktivitas belum memiliki petunjuk.', $uid, $id, $t);
        }
        switch ($tpl) {
            case 'quiz':
            case 'collab':
                $qs = $pr['questions'] ?? [];
                if (! $qs) {
                    $err('Kuis belum memiliki soal.');
                }
                foreach ($qs as $i => $q) {
                    $no = 'Soal '.($i + 1);
                    if (trim($q['prompt'] ?? '') === '') {
                        $err($no.' belum memiliki pertanyaan.');
                    }
                    $k = $q['kind'] ?? 'pilihan';
                    if ($k === 'pilihan') {
                        if (count($q['options'] ?? []) < 2) {
                            $err($no.' membutuhkan minimal 2 pilihan.');
                        }
                        if (! isset($q['answer']) || ! is_int($q['answer']) || $q['answer'] < 0 || $q['answer'] >= count($q['options'] ?? [])) {
                            $err($no.' belum memiliki kunci jawaban.');
                        }
                    } elseif ($k === 'benar_salah') {
                        if (! is_bool($q['answer'] ?? null)) {
                            $err($no.' belum memiliki kunci benar/salah.');
                        }
                    } elseif ($k === 'isian') {
                        if (empty(array_filter((array) ($q['answer'] ?? []), fn ($a) => trim((string) $a) !== ''))) {
                            $err($no.' belum memiliki jawaban yang diterima.');
                        }
                    }
                    if (trim($q['explanation'] ?? '') === '') {
                        $this->add('info', 'PEMBAHASAN', $no.' belum memiliki pembahasan.', $uid, $id, $t);
                    }
                }
                break;
            case 'dragdrop':
                $targets = array_column($pr['targets'] ?? [], 'id');
                if (count($pr['items'] ?? []) < 1 || count($targets) < 1) {
                    $err('Seret-lepas membutuhkan objek dan target.');
                }
                foreach ($pr['items'] ?? [] as $it) {
                    if (! in_array($it['target'] ?? null, $targets, true)) {
                        $err('Objek "'.($it['label'] ?? '?').'" belum ditetapkan target yang benar.');
                    }
                }
                break;
            case 'match':
                if (count($pr['pairs'] ?? []) < 2) {
                    $err('Pasangkan membutuhkan minimal 2 pasangan.');
                }
                break;
            case 'sequence':
                if (count($pr['items'] ?? []) < 2) {
                    $err('Urutkan membutuhkan minimal 2 kartu.');
                }
                break;
            case 'label':
                if (empty($pr['image'])) {
                    $err('Label gambar belum memiliki gambar.');
                } else {
                    $this->assetRef($pr['image'], $assets, $uid, $id, $t, 'image');
                }
                if (count($pr['points'] ?? []) < 1) {
                    $err('Label gambar belum memiliki titik.');
                }
                foreach ($pr['points'] ?? [] as $pt) {
                    if (trim($pt['answer'] ?? '') === '') {
                        $err('Ada titik label tanpa jawaban.');
                    }
                }
                break;
            case 'fraction':
                $parts = (int) ($pr['parts'] ?? 0);
                $target = (int) ($pr['target'] ?? -1);
                if ($parts < 1 || $parts > 24) {
                    $err('Jumlah potongan pecahan harus 1–24.');
                }
                if ($target < 0 || $target > $parts) {
                    $err('Target pecahan harus antara 0 dan jumlah potongan.');
                }
                break;
            case 'simulation':
                if (! Formula::valid($pr['formula'] ?? '', array_column($pr['variables'] ?? [], 'name'))) {
                    $err('Rumus simulasi tidak valid. Gunakan nama variabel, angka, dan + - * / ( ) saja.');
                }
                break;
            default:
                $err('Templat aktivitas tidak dikenal.');
        }
    }

    private function assetRef($ref, array $assets, string $uid, ?string $id, string $t, string $kind): void
    {
        if (! is_string($ref) || ! preg_match('/^asset:(\d+)$/', $ref, $m) || ! isset($assets[(int) $m[1]])) {
            $this->add('error', 'ASET_RUJUKAN', 'Rujukan aset tidak ditemukan (aset mungkin telah dihapus).', $uid, $id, $t);
            return;
        }
        if ($assets[(int) $m[1]]['kind'] !== $kind) {
            $this->add('error', 'ASET_JENIS', 'Jenis aset tidak sesuai komponen (diharapkan '.$kind.').', $uid, $id, $t);
        }
    }

    private function scanUrls($v, string $uid, ?string $id, string $t): void
    {
        $found = false;
        $walk = function ($x) use (&$walk, &$found) {
            if (is_array($x)) {
                foreach ($x as $y) {
                    $walk($y);
                }
            } elseif (is_string($x) && preg_match('#(https?:)?//[a-z0-9.-]+\.[a-z]{2,}#i', $x)) {
                if (preg_match('#\b(src|href)\s*=|^(https?:)?//#i', trim($x))) {
                    $found = true;
                }
            }
        };
        $walk($v);
        if ($found) {
            $this->add('error', 'URL_LUAR', 'Objek memakai URL internet. Konten inti harus berada di dalam paket (offline).', $uid, $id, $t);
        }
    }

    private function contrast(string $fg, ?string $bg, string $uid, ?string $id, string $t): void
    {
        if (! $bg) {
            return;
        }
        $l1 = $this->lum($fg);
        $l2 = $this->lum($bg);
        if ($l1 === null || $l2 === null) {
            return;
        }
        $ratio = (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
        if ($ratio < 4.5) {
            $this->add('peringatan', 'KONTRAS', 'Kontras teks terhadap latar rendah ('.number_format($ratio, 1).':1, disarankan ≥ 4,5:1).', $uid, $id, $t);
        }
    }

    private function lum(string $hex): ?float
    {
        $hex = ltrim(trim($hex), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (! preg_match('/^[0-9a-f]{6}/i', $hex)) {
            return null;
        }
        $c = [];
        foreach ([0, 2, 4] as $i) {
            $v = hexdec(substr($hex, $i, 2)) / 255;
            $c[] = $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    private function label(array $c): string
    {
        return '"'.($c['name'] ?? $c['type'] ?? 'objek').'"';
    }
}
