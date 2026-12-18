<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Page;
use App\Models\Project;
use App\Models\ProjectCollaborator;
use App\Models\ProjectObjective;
use App\Models\ProjectSource;
use App\Models\User;
use App\Services\Access;
use App\Services\Templates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    private function rules(bool $create = false): array
    {
        return [
            'title' => 'required|string|max:190',
            'jenjang' => 'nullable|string|max:20',
            'grade' => 'required|integer|min:1|max:12',
            'phase' => 'nullable|string|max:10',
            'subject' => 'required|string|max:80',
            'topic' => 'nullable|string|max:190',
            'description' => 'nullable|string|max:5000',
            'duration_minutes' => 'nullable|integer|min:5|max:600',
            'prerequisites' => 'nullable|string|max:3000',
            'rights_mode' => 'nullable|in:school,marketplace,private',
        ] + ($create ? [
            'school_id' => 'required|integer',
            'template' => 'nullable|in:'.implode(',', array_keys(Templates::LIST)),
            'objectives' => 'nullable|array|max:20',
            'objectives.*.text' => 'required|string|max:1000',
            'objectives.*.code' => 'nullable|string|max:20',
            'objectives.*.indicator' => 'nullable|string|max:1000',
        ] : []);
    }

    public function templates()
    {
        return ['templates' => collect(Templates::LIST)->map(fn ($t, $k) => ['key' => $k] + $t)->values()];
    }

    public function store(Request $r)
    {
        $data = $r->validate($this->rules(true));
        $u = $this->user();
        if (! in_array((int) $data['school_id'], $u->activeSchoolIds(), true)) {
            Access::deny('membuat proyek di sekolah ini', null, ['school_id' => $data['school_id']]);
        }
        $p = DB::transaction(function () use ($data, $u) {
            $p = Project::create([
                'media_id' => (string) Str::uuid(),
                'owner_id' => $u->id,
                'school_id' => $data['school_id'],
                'title' => $data['title'],
                'jenjang' => $data['jenjang'] ?? 'SD',
                'grade' => $data['grade'],
                'phase' => $data['phase'] ?? ($data['grade'] <= 2 ? 'A' : ($data['grade'] <= 4 ? 'B' : 'C')),
                'subject' => $data['subject'],
                'topic' => $data['topic'] ?? null,
                'description' => $data['description'] ?? null,
                'duration_minutes' => $data['duration_minutes'] ?? 35,
                'prerequisites' => $data['prerequisites'] ?? null,
                'rights_mode' => $data['rights_mode'] ?? 'school',
                'status' => 'draf',
            ]);
            foreach ($data['objectives'] ?? [] as $i => $o) {
                ProjectObjective::create(['project_id' => $p->id, 'code' => $o['code'] ?? null, 'text' => $o['text'], 'indicator' => $o['indicator'] ?? null, 'sort' => $i]);
            }
            foreach (Templates::pages($data['template'] ?? 'kosong', $data['topic'] ?: $data['title']) as $i => $pg) {
                Page::create(['project_id' => $p->id, 'uid' => (string) Str::uuid(), 'sort' => $i] + $pg + ['updated_by' => $u->id]);
            }
            AuditEvent::log('proyek_dibuat', $p);
            return $p;
        });
        return ['project' => $p->fresh()->summary()];
    }

    public function show($id)
    {
        $p = $this->viewable($id);
        $u = $this->user();
        $p->load(['objectives', 'sources', 'collaborators.user', 'school']);
        return [
            'project' => $p->summary() + [
                'description' => $p->description,
                'duration_minutes' => $p->duration_minutes,
                'prerequisites' => $p->prerequisites,
                'rights_mode' => $p->rights_mode,
                'revision' => $p->revision,
                'settings' => $p->settings ?: new \stdClass(),
            ],
            'my_role' => Access::role($u, $p),
            'can' => [
                'edit' => Access::canEdit($u, $p),
                'manage' => Access::canManage($u, $p),
                'review' => Access::canReview($u, $p),
                'publish' => Access::canPublish($u, $p),
            ],
            'objectives' => $p->objectives,
            'sources' => $p->sources,
            'collaborators' => $p->collaborators->map(fn ($c) => ['id' => $c->id, 'user_id' => $c->user_id, 'name' => $c->user?->name, 'email' => $c->user?->email, 'can_publish' => $c->can_publish]),
            'pages' => $p->pages()->get()->map->toClient(),
        ];
    }

    public function update(Request $r, $id)
    {
        $p = $this->editable($id);
        $data = $r->validate($this->rules() + ['settings' => 'nullable|array']);
        $p->fill(collect($data)->only(['title', 'jenjang', 'grade', 'phase', 'subject', 'topic', 'description', 'duration_minutes', 'prerequisites', 'settings'])->all());
        if (isset($data['rights_mode']) && Access::canManage($this->user(), $p)) {
            $p->rights_mode = $data['rights_mode'];
        }
        $p->save();
        $this->touchDraft($p);
        return ['project' => $p->fresh()->summary()];
    }

    public function destroy($id)
    {
        $p = $this->managed($id);
        AuditEvent::log('proyek_dihapus', $p, ['title' => $p->title]);
        $p->delete();
        return ['ok' => true];
    }

    public function archive(Request $r, $id)
    {
        $p = $this->managed($id);
        $p->update(['archived_at' => $r->boolean('restore') ? null : now()]);
        AuditEvent::log($r->boolean('restore') ? 'proyek_dipulihkan' : 'proyek_diarsipkan', $p);
        return ['project' => $p->summary()];
    }

    public function duplicate($id)
    {
        $src = $this->viewable($id);
        $u = $this->user();
        if (! in_array($src->school_id, $u->activeSchoolIds(), true)) {
            Access::deny('menduplikasi proyek dari sekolah lain', $src);
        }
        $copy = DB::transaction(function () use ($src, $u) {
            $c = $src->replicate(['revision', 'archived_at']);
            $c->media_id = (string) Str::uuid();
            $c->title = $src->title.' (salinan)';
            $c->owner_id = $u->id;
            $c->status = 'draf';
            $c->save();
            $map = [];
            foreach ($src->objectives as $o) {
                $n = $o->replicate();
                $n->project_id = $c->id;
                $n->save();
                $map[$o->id] = $n->id;
            }
            foreach ($src->sources as $s) {
                $n = $s->replicate();
                $n->project_id = $c->id;
                $n->save();
            }
            foreach ($src->pages as $pg) {
                $n = $pg->replicate();
                $n->project_id = $c->id;
                $n->uid = (string) Str::uuid();
                $n->revision = 1;
                $n->objective_ids = array_values(array_filter(array_map(fn ($x) => $map[$x] ?? null, $pg->objective_ids ?? [])));
                $n->save();
            }
            // aset dipakai bersama (milik sekolah yang sama), dirujuk dengan id yang sama
            AuditEvent::log('proyek_diduplikasi', $c, ['dari' => $src->id]);
            return $c;
        });
        return ['project' => $copy->summary()];
    }

    // ---- Tujuan pembelajaran (ST-PR-02/03)
    public function saveObjective(Request $r, $id, $oid = null)
    {
        $p = $this->editable($id);
        $data = $r->validate(['code' => 'nullable|string|max:20', 'text' => 'required|string|max:1000', 'indicator' => 'nullable|string|max:1000']);
        $o = $oid ? ProjectObjective::where('project_id', $p->id)->findOrFail($oid) : new ProjectObjective(['project_id' => $p->id, 'sort' => $p->objectives()->count()]);
        $o->fill($data)->save();
        $this->touchDraft($p);
        return ['objective' => $o];
    }

    public function deleteObjective($id, $oid)
    {
        $p = $this->editable($id);
        ProjectObjective::where('project_id', $p->id)->findOrFail($oid)->delete();
        $this->touchDraft($p);
        return ['ok' => true];
    }

    public function coverage($id)
    {
        $p = $this->viewable($id);
        $pages = $p->pages()->get();
        return ['coverage' => $p->objectives->map(function ($o) use ($pages) {
            $linked = $pages->filter(fn ($pg) => in_array($o->id, $pg->objective_ids ?? []));
            $withActivity = $linked->filter(fn ($pg) => collect($pg->components)->contains(fn ($c) => ($c['type'] ?? '') === 'activity'));
            return ['id' => $o->id, 'code' => $o->code, 'text' => $o->text, 'pages' => $linked->pluck('title')->values(), 'activities' => $withActivity->count()];
        })];
    }

    // ---- Sumber (ST-PR-04)
    public function saveSource(Request $r, $id, $sid = null)
    {
        $p = $this->editable($id);
        $data = $r->validate([
            'kind' => 'required|in:buku,berkas,situs,lainnya',
            'title' => 'required|string|max:190',
            'author' => 'nullable|string|max:190',
            'publisher' => 'nullable|string|max:190',
            'edition' => 'nullable|string|max:50',
            'pages' => 'nullable|string|max:50',
            'url' => 'nullable|url|max:500',
            'rights' => 'required|in:milik_sendiri,izin_tertulis,lisensi_terbuka,domain_publik,kutipan_wajar,belum_jelas',
            'license' => 'nullable|string|max:100',
            'attribution' => 'nullable|string|max:2000',
            'asset_id' => 'nullable|integer',
        ]);
        $s = $sid ? ProjectSource::where('project_id', $p->id)->findOrFail($sid) : new ProjectSource(['project_id' => $p->id]);
        $s->fill($data)->save();
        $this->touchDraft($p);
        return ['source' => $s];
    }

    public function deleteSource($id, $sid)
    {
        $p = $this->editable($id);
        ProjectSource::where('project_id', $p->id)->findOrFail($sid)->delete();
        $this->touchDraft($p);
        return ['ok' => true];
    }

    // ---- Kolaborator
    public function addCollaborator(Request $r, $id)
    {
        $p = $this->managed($id);
        $data = $r->validate(['email' => 'required|email', 'can_publish' => 'boolean']);
        $u = User::where('email', $data['email'])->first();
        if (! $u || ! $u->roleIn($p->school_id)) {
            abort(422, 'Guru dengan email tersebut tidak ditemukan di '.$p->school->name.'. Kolaborator harus anggota aktif sekolah yang sama.');
        }
        if ($u->id === $p->owner_id) {
            abort(422, 'Pemilik sudah memiliki akses penuh.');
        }
        $c = ProjectCollaborator::updateOrCreate(['project_id' => $p->id, 'user_id' => $u->id], ['can_publish' => $data['can_publish'] ?? false]);
        AuditEvent::log('kolaborator_ditambah', $p, ['user_id' => $u->id]);
        return ['collaborator' => ['id' => $c->id, 'user_id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'can_publish' => $c->can_publish]];
    }

    public function removeCollaborator($id, $cid)
    {
        $p = $this->managed($id);
        $c = ProjectCollaborator::where('project_id', $p->id)->findOrFail($cid);
        AuditEvent::log('kolaborator_dihapus', $p, ['user_id' => $c->user_id]);
        $c->delete();
        return ['ok' => true];
    }

    public function schoolTeachers($id)
    {
        $p = $this->managed($id);
        return ['teachers' => User::whereHas('memberships', fn ($m) => $m->where('school_id', $p->school_id)->where('status', 'aktif'))
            ->where('id', '!=', $p->owner_id)->orderBy('name')->get(['id', 'name', 'email'])];
    }

    public function audit($id)
    {
        $p = $this->viewable($id);
        $events = AuditEvent::where(function ($q) use ($p) {
            $q->where(fn ($w) => $w->where('object_type', 'Project')->where('object_id', $p->id))
              ->orWhere(fn ($w) => $w->whereIn('object_type', ['ProjectVersion', 'AiJob', 'ExportJob', 'Review', 'PublishRequest', 'Page'])->where('metadata->project_id', $p->id));
        })->orderByDesc('id')->limit(200)->get();
        $names = User::whereIn('id', $events->pluck('actor_id')->filter()->unique())->pluck('name', 'id');
        return ['events' => $events->map(fn ($e) => [
            'id' => $e->id, 'action' => $e->action, 'actor' => $names[$e->actor_id] ?? 'Sistem', 'object' => $e->object_type, 'metadata' => $e->metadata, 'at' => $e->created_at?->toIso8601String(),
        ])];
    }
}
