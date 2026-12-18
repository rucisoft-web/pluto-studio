<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PageController extends Controller
{
    public const TYPES = ['text', 'image', 'shape', 'arrow', 'line', 'table', 'card', 'hotspot', 'button', 'audio', 'video', 'tts', 'whiteboard', 'drawing', 'activity'];

    /** Validasi skema deklaratif komponen (ST-ED-03). */
    private function cleanComponents(array $comps): array
    {
        if (count($comps) > 300) {
            abort(422, 'Terlalu banyak objek dalam satu layar (maks. 300).');
        }
        $out = [];
        $ids = [];
        foreach ($comps as $c) {
            if (! is_array($c) || ! in_array($c['type'] ?? null, self::TYPES, true)) {
                abort(422, 'Jenis objek tidak dikenal.');
            }
            $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($c['id'] ?? '')) ?: 'c'.Str::lower(Str::random(9));
            if (isset($ids[$id])) {
                $id = 'c'.Str::lower(Str::random(9));
            }
            $ids[$id] = true;
            $out[] = [
                'id' => $id,
                'type' => $c['type'],
                'name' => mb_substr((string) ($c['name'] ?? $c['type']), 0, 80),
                'x' => round((float) ($c['x'] ?? 0), 1),
                'y' => round((float) ($c['y'] ?? 0), 1),
                'w' => max(4, round((float) ($c['w'] ?? 100), 1)),
                'h' => max(4, round((float) ($c['h'] ?? 100), 1)),
                'rot' => round(fmod((float) ($c['rot'] ?? 0), 360), 1),
                'opacity' => max(0, min(1, (float) ($c['opacity'] ?? 1))),
                'locked' => (bool) ($c['locked'] ?? false),
                'hidden' => (bool) ($c['hidden'] ?? false),
                'group' => isset($c['group']) && $c['group'] ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $c['group']) : null,
                'shadow' => (bool) ($c['shadow'] ?? false),
                'anim' => in_array($c['anim'] ?? 'none', ['none', 'fade', 'zoom', 'slide-up', 'slide-left'], true) ? ($c['anim'] ?? 'none') : 'none',
                'objectives' => array_values(array_map('intval', (array) ($c['objectives'] ?? []))),
                'props' => is_array($c['props'] ?? null) ? $c['props'] : [],
            ];
        }
        if (strlen(json_encode($out)) > 3_000_000) {
            abort(422, 'Isi layar terlalu besar.');
        }
        return $out;
    }

    private function pageRules(): array
    {
        return [
            'title' => 'sometimes|string|max:190',
            'kind' => 'sometimes|in:materi,aktivitas,penutup',
            'duration_minutes' => 'sometimes|integer|min:0|max:180',
            'background' => 'sometimes|array',
            'background.color' => 'nullable|string|max:30',
            'background.image' => 'nullable|string|max:40',
            'background.fit' => 'nullable|in:cover,contain,tile,stretch',
            'background.gradient' => 'nullable|string|max:200',
            'components' => 'sometimes|array',
            'objective_ids' => 'sometimes|array',
            'teacher_notes' => 'sometimes|nullable|string|max:10000',
            'transition' => 'sometimes|in:none,fade,slide,zoom',
        ];
    }

    public function index($id)
    {
        $p = $this->viewable($id);
        return ['pages' => $p->pages()->get()->map->toClient(), 'revision' => $p->revision];
    }

    public function store(Request $r, $id)
    {
        $p = $this->editable($id);
        $data = $r->validate($this->pageRules() + ['after' => 'nullable|integer']);
        $page = DB::transaction(function () use ($p, $data) {
            $sort = $p->pages()->max('sort') + 1;
            if (isset($data['after'])) {
                $after = $p->pages()->where('id', $data['after'])->first();
                if ($after) {
                    $sort = $after->sort + 1;
                    $p->pages()->where('sort', '>=', $sort)->increment('sort');
                }
            }
            return Page::create([
                'project_id' => $p->id,
                'uid' => (string) Str::uuid(),
                'sort' => $sort,
                'title' => $data['title'] ?? 'Layar baru',
                'kind' => $data['kind'] ?? 'materi',
                'duration_minutes' => $data['duration_minutes'] ?? 3,
                'background' => $data['background'] ?? ['color' => '#FFFFFF', 'image' => null, 'fit' => 'cover'],
                'components' => $this->cleanComponents($data['components'] ?? []),
                'objective_ids' => $data['objective_ids'] ?? [],
                'teacher_notes' => $data['teacher_notes'] ?? null,
                'transition' => $data['transition'] ?? 'none',
                'updated_by' => $this->user()->id,
            ]);
        });
        $this->touchDraft($p);
        return ['page' => $page->toClient()];
    }

    /** Simpan layar dengan token revisi untuk deteksi konflik (AC-06). */
    public function update(Request $r, $id, $pageId)
    {
        $p = $this->editable($id);
        $data = $r->validate($this->pageRules() + ['revision' => 'required|integer']);
        $page = Page::where('project_id', $p->id)->findOrFail($pageId);

        return DB::transaction(function () use ($page, $data, $p) {
            $locked = Page::whereKey($page->id)->lockForUpdate()->first();
            if ((int) $locked->revision !== (int) $data['revision']) {
                $by = $locked->updated_by ? \App\Models\User::find($locked->updated_by)?->name : null;
                return response()->json([
                    'message' => 'Layar ini telah diubah oleh '.($by ?: 'pengguna lain').' sejak Anda membukanya. Perubahan Anda belum disimpan.',
                    'conflict' => true,
                    'server_page' => $locked->toClient(),
                    'updated_by' => $by,
                ], 409);
            }
            $fill = collect($data)->only(['title', 'kind', 'duration_minutes', 'background', 'objective_ids', 'teacher_notes', 'transition'])->all();
            if (array_key_exists('components', $data)) {
                $fill['components'] = $this->cleanComponents($data['components']);
            }
            if (isset($fill['objective_ids'])) {
                $valid = $p->objectives()->pluck('id')->all();
                $fill['objective_ids'] = array_values(array_intersect(array_map('intval', $fill['objective_ids']), $valid));
            }
            $locked->fill($fill);
            $locked->revision = $locked->revision + 1;
            $locked->updated_by = $this->user()->id;
            $locked->save();
            $this->touchDraft($p);
            return ['page' => $locked->toClient()];
        });
    }

    public function destroy($id, $pageId)
    {
        $p = $this->editable($id);
        $page = Page::where('project_id', $p->id)->findOrFail($pageId);
        AuditEvent::log('layar_dihapus', $page, ['project_id' => $p->id, 'title' => $page->title]);
        $page->delete();
        $this->touchDraft($p);
        return ['ok' => true];
    }

    public function duplicate($id, $pageId)
    {
        $p = $this->editable($id);
        $page = Page::where('project_id', $p->id)->findOrFail($pageId);
        $copy = DB::transaction(function () use ($p, $page) {
            $p->pages()->where('sort', '>', $page->sort)->increment('sort');
            $c = $page->replicate();
            $c->uid = (string) Str::uuid();
            $c->sort = $page->sort + 1;
            $c->title = $page->title.' (salinan)';
            $c->revision = 1;
            $c->components = array_map(fn ($x) => ['id' => 'c'.Str::lower(Str::random(9))] + $x, $page->components ?? []);
            $c->save();
            return $c;
        });
        $this->touchDraft($p);
        return ['page' => $copy->toClient()];
    }

    public function reorder(Request $r, $id)
    {
        $p = $this->editable($id);
        $ids = $r->validate(['order' => 'required|array'])['order'];
        DB::transaction(function () use ($p, $ids) {
            foreach (array_values($ids) as $i => $pid) {
                Page::where('project_id', $p->id)->where('id', (int) $pid)->update(['sort' => $i]);
            }
        });
        $this->touchDraft($p);
        return ['pages' => $p->pages()->get()->map->toClient()];
    }
}
