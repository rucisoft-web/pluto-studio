<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Project;

/**
 * Membentuk snapshot deterministik (isi logis) dari draf proyek.
 */
class Snapshot
{
    public static function build(Project $p): array
    {
        $p->load(['pages', 'objectives', 'sources', 'owner', 'school']);
        $pages = $p->pages->map(fn ($pg) => [
            'uid' => $pg->uid,
            'title' => $pg->title,
            'kind' => $pg->kind,
            'duration_minutes' => $pg->duration_minutes,
            'background' => $pg->background ?: ['color' => '#FFFFFF', 'image' => null, 'fit' => 'cover'],
            'components' => $pg->components ?: [],
            'objective_ids' => $pg->objective_ids ?: [],
            'teacher_notes' => $pg->teacher_notes,
            'transition' => $pg->transition,
        ])->values()->all();

        $assetIds = self::assetIds($pages);
        $assets = Asset::whereIn('id', $assetIds)->get()->map(fn ($a) => [
            'id' => $a->id,
            'kind' => $a->kind,
            'name' => $a->original_name,
            'mime' => $a->mime,
            'ext' => $a->ext,
            'size' => (int) $a->size,
            'sha256' => $a->sha256,
            'storage_key' => $a->storage_key,
            'duration_seconds' => $a->duration_seconds ? (float) $a->duration_seconds : null,
            'alt_text' => $a->alt_text,
            'rights' => $a->rights,
            'attribution' => $a->attribution,
        ])->sortBy('id')->values()->all();

        return [
            'schema_version' => config('pluto.schema_version'),
            'project' => [
                'id' => $p->id,
                'media_id' => $p->media_id,
                'title' => $p->title,
                'jenjang' => $p->jenjang,
                'grade' => (int) $p->grade,
                'phase' => $p->phase,
                'subject' => $p->subject,
                'topic' => $p->topic,
                'description' => $p->description,
                'duration_minutes' => $p->duration_minutes,
                'prerequisites' => $p->prerequisites,
                'rights_mode' => $p->rights_mode,
                'author' => $p->owner?->name,
                'school' => $p->school?->name,
            ],
            'objectives' => $p->objectives->map(fn ($o) => ['id' => $o->id, 'code' => $o->code, 'text' => $o->text, 'indicator' => $o->indicator])->values()->all(),
            'sources' => $p->sources->map(fn ($s) => $s->only(['id', 'kind', 'title', 'author', 'publisher', 'edition', 'pages', 'url', 'rights', 'license', 'attribution']))->values()->all(),
            'pages' => $pages,
            'assets' => $assets,
        ];
    }

    /** Kumpulkan semua id aset yang dirujuk ("asset:ID") di halaman. */
    public static function assetIds(array $pages): array
    {
        $ids = [];
        $walk = function ($v) use (&$walk, &$ids) {
            if (is_array($v)) {
                foreach ($v as $x) {
                    $walk($x);
                }
            } elseif (is_string($v) && preg_match('/^asset:(\d+)$/', $v, $m)) {
                $ids[(int) $m[1]] = true;
            }
        };
        $walk($pages);
        return array_keys($ids);
    }

    public static function hash(array $data): string
    {
        return hash('sha256', self::canonical($data));
    }

    public static function canonical($data): string
    {
        $sort = function ($v) use (&$sort) {
            if (is_array($v)) {
                if (array_is_list($v)) {
                    return array_map($sort, $v);
                }
                ksort($v);
                return array_map($sort, $v);
            }
            return $v;
        };
        return json_encode($sort($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
