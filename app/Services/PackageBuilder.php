<?php

namespace App\Services;

use App\Models\ExportJob;
use App\Models\ProjectVersion;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Menyusun paket Pluto Media (.pluto = ZIP) dari snapshot versi (ST-EX-06).
 * Isi logis deterministik: urutan berkas tetap, hash dihitung dari isi.
 */
class PackageBuilder
{
    public static function folderFor(string $kind): string
    {
        return ['image' => 'images', 'audio' => 'audio', 'video' => 'video'][$kind] ?? 'files';
    }

    public static function assetPath(array $a): string
    {
        $base = Str::slug(pathinfo($a['name'], PATHINFO_FILENAME)) ?: 'aset';
        $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', $a['ext'] ?: 'bin'));
        return 'assets/'.self::folderFor($a['kind']).'/a'.$a['id'].'-'.Str::limit($base, 40, '').'.'.$ext;
    }

    /** Ubah rujukan "asset:ID" menjadi path relatif di paket. */
    public static function rewrite($v, array $map)
    {
        if (is_array($v)) {
            foreach ($v as $k => $x) {
                $v[$k] = self::rewrite($x, $map);
            }
            return $v;
        }
        if (is_string($v) && preg_match('/^asset:(\d+)$/', $v, $m)) {
            return $map[(int) $m[1]] ?? null;
        }
        return $v;
    }

    /** @return array{files: array<string,string>, manifest: array} */
    public static function compose(ProjectVersion $version): array
    {
        $snap = $version->data();
        $p = $snap['project'];
        $map = [];
        foreach ($snap['assets'] as $a) {
            $map[$a['id']] = self::assetPath($a);
        }

        $files = [];
        $pagePaths = [];
        $activityPaths = [];
        $json = fn ($d) => json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach ($snap['pages'] as $i => $pg) {
            $n = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            $comps = [];
            foreach ($pg['components'] as $c) {
                $c = self::rewrite($c, $map);
                if (($c['type'] ?? '') === 'activity') {
                    $aid = 'act-'.$n.'-'.preg_replace('/[^a-z0-9]/i', '', (string) $c['id']);
                    $apath = 'content/activities/'.$aid.'.json';
                    $files[$apath] = $json([
                        'schema_version' => $snap['schema_version'],
                        'id' => $aid,
                        'page' => 'page-'.$n,
                        'template' => $c['props']['template'] ?? null,
                        'params' => $c['props'],
                    ]);
                    $activityPaths[] = $apath;
                    $c['props'] = ['template' => $c['props']['template'] ?? null, 'ref' => $apath];
                }
                $comps[] = $c;
            }
            $bg = self::rewrite($pg['background'] ?? [], $map);
            $ppath = 'content/pages/page-'.$n.'.json';
            $files[$ppath] = $json([
                'schema_version' => $snap['schema_version'],
                'id' => 'page-'.$n,
                'uid' => $pg['uid'],
                'order' => $i + 1,
                'title' => $pg['title'],
                'kind' => $pg['kind'],
                'duration_minutes' => $pg['duration_minutes'],
                'canvas' => ['width' => 1920, 'height' => 1080, 'ratio' => '16:9'],
                'background' => $bg,
                'transition' => $pg['transition'] ?? 'none',
                'objective_ids' => $pg['objective_ids'] ?? [],
                'teacher_notes' => $pg['teacher_notes'],
                'components' => $comps,
            ]);
            $pagePaths[] = $ppath;
        }

        $assetsManifest = [];
        foreach ($snap['assets'] as $a) {
            $assetsManifest[] = [
                'path' => $map[$a['id']],
                'sha256' => $a['sha256'],
                'size' => $a['size'],
                'mime' => $a['mime'],
                'kind' => $a['kind'],
                'duration_seconds' => $a['duration_seconds'],
                'alt_text' => $a['alt_text'],
                'rights' => $a['rights'],
                'attribution' => $a['attribution'],
            ];
        }

        $licenseId = 'lic-'.substr(hash('sha256', $p['media_id'].'|'.$version->number), 0, 32);
        $license = [
            'license_id' => $licenseId,
            'mode' => $p['rights_mode'],
            'distribution' => $p['rights_mode'] === 'school' ? 'Lingkup sekolah: '.$p['school'] : ($p['rights_mode'] === 'marketplace' ? 'Marketplace Pluto' : 'Pribadi'),
            'terms' => 'Materi ini digunakan untuk pembelajaran sesuai lingkup distribusi. Dilarang memperjualbelikan tanpa izin pemilik hak.',
            'holder' => $p['author'],
            'school' => $p['school'],
            'attributions' => array_values(array_filter(array_merge(
                array_map(fn ($s) => trim(($s['title'] ?? '').' — '.($s['attribution'] ?? $s['author'] ?? '')), $snap['sources']),
                array_map(fn ($a) => $a['attribution'] ? $map[$a['id']].': '.$a['attribution'] : null, $snap['assets'])
            ))),
        ];
        $files['license.json'] = $json($license);

        $manifest = [
            'schema_version' => $snap['schema_version'],
            'format' => 'pluto-media',
            'media_id' => 'plm-'.$p['media_id'],
            'package_version' => $version->label,
            'minimum_player_version' => config('pluto.minimum_player_version'),
            'title' => $p['title'],
            'jenjang' => $p['jenjang'],
            'grade' => $p['grade'],
            'phase' => $p['phase'],
            'subject' => $p['subject'],
            'topic' => $p['topic'],
            'description' => $p['description'],
            'duration_minutes' => $p['duration_minutes'],
            'learning_objectives' => array_map(fn ($o) => trim(($o['code'] ? $o['code'].' ' : '').$o['text']), $snap['objectives']),
            'objectives' => $snap['objectives'],
            'pages' => $pagePaths,
            'activities' => $activityPaths,
            'assets' => $assetsManifest,
            'content_hashes' => [],
            'author' => $p['author'],
            'school' => $p['school'],
            'attribution' => $license['attributions'],
            'sources' => $snap['sources'],
            'rights' => ['mode' => $p['rights_mode'], 'license_id' => $licenseId],
            'snapshot_hash' => $version->snapshot_hash,
            'snapshot_date' => $version->created_at->toIso8601String(),
            'generator' => 'Pluto Studio 1.0',
        ];
        ksort($files);
        foreach ($files as $path => $content) {
            $manifest['content_hashes'][] = ['path' => $path, 'sha256' => hash('sha256', $content)];
        }

        return ['files' => $files, 'manifest' => $manifest, 'asset_map' => $map, 'assets' => $snap['assets']];
    }

    public static function build(ExportJob $job): ExportJob
    {
        $version = $job->version;
        $disk = Storage::disk(config('pluto.storage_disk'));
        $log = [['t' => now()->toIso8601String(), 'm' => 'Mulai ekspor versi '.$version->label]];
        $job->update(['status' => 'diproses', 'log' => $log]);

        try {
            $c = self::compose($version);
            $tmp = tempnam(sys_get_temp_dir(), 'pluto');
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Tidak dapat membuat berkas ZIP.');
            }
            $fixed = mktime(0, 0, 0, 1, 1, 2026);
            $add = function (string $name, string $content) use ($zip, $fixed) {
                $zip->addFromString($name, $content);
                $zip->setMtimeName($name, $fixed);
            };
            $add('manifest.json', json_encode($c['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            foreach ($c['files'] as $path => $content) {
                $add($path, $content);
            }
            foreach ($c['assets'] as $a) {
                if (! $disk->exists($a['storage_key'])) {
                    throw new RuntimeException('Aset hilang: '.$a['name']);
                }
                $local = $disk->path($a['storage_key']);
                if (hash_file('sha256', $local) !== $a['sha256']) {
                    throw new RuntimeException('Hash aset tidak cocok: '.$a['name']);
                }
                $path = $c['asset_map'][$a['id']];
                $zip->addFile($local, $path);
                $zip->setMtimeName($path, $fixed);
                $zip->setCompressionName($path, in_array($a['kind'], ['video', 'audio', 'image']) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE);
            }
            $zip->close();

            $hash = hash_file('sha256', $tmp);
            $size = filesize($tmp);
            $key = 'exports/'.$version->project_id.'/'.$version->label.'-'.substr($hash, 0, 12).'.pluto';
            $stream = fopen($tmp, 'r');
            $disk->put($key, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            @unlink($tmp);
            $log[] = ['t' => now()->toIso8601String(), 'm' => count($c['files']).' berkas konten dan '.count($c['assets']).' aset dikemas.'];
            $log[] = ['t' => now()->toIso8601String(), 'm' => 'Selesai. SHA-256 '.$hash];
            $job->update(['status' => 'berhasil', 'package_hash' => $hash, 'size' => $size, 'storage_key' => $key, 'log' => $log]);
        } catch (\Throwable $e) {
            $log[] = ['t' => now()->toIso8601String(), 'm' => 'Gagal: '.$e->getMessage()];
            $job->update(['status' => 'gagal', 'log' => $log]);
        }

        return $job->fresh();
    }
}
