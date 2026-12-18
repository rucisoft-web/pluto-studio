<?php

namespace App\Http\Controllers\Api;

use App\Services\MarketplaceClient;
use App\Http\Controllers\Controller;
use App\Jobs\BuildPackageJob;
use App\Models\AuditEvent;
use App\Models\ExportJob;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\PublishRequest;
use App\Models\Review;
use App\Services\Access;
use App\Services\PackageBuilder;
use App\Services\Snapshot;
use App\Services\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VersionController extends Controller
{
    public function validateDraft($id)
    {
        $p = $this->viewable($id);
        return Validator::run(Snapshot::build($p));
    }

    public function index($id)
    {
        $p = $this->viewable($id);
        $versions = $p->versions()->with(['creator', 'approver'])->get();
        $reviews = Review::where('project_id', $p->id)->with(['reviewer', 'requester'])->orderByDesc('id')->get();
        $exports = ExportJob::where('project_id', $p->id)->orderByDesc('id')->get();
        $pubs = PublishRequest::where('project_id', $p->id)->orderByDesc('id')->get();
        return [
            'versions' => $versions->map(fn ($v) => $v->toClient() + [
                'reviews' => $reviews->where('project_version_id', $v->id)->values()->map(fn ($r) => [
                    'id' => $r->id, 'status' => $r->status, 'kind' => $r->kind, 'note' => $r->note,
                    'reviewer' => $r->reviewer?->name, 'requested_by' => $r->requester?->name,
                    'decided_at' => $r->decided_at?->toIso8601String(), 'created_at' => $r->created_at?->toIso8601String(),
                ]),
                'exports' => $exports->where('project_version_id', $v->id)->values()->map(fn ($e) => $this->exportClient($e)),
                'publish' => $pubs->where('project_version_id', $v->id)->values()->map(fn ($x) => ['id' => $x->id, 'status' => $x->status, 'curator_note' => $x->curator_note, 'created_at' => $x->created_at?->toIso8601String(),
                    'channel' => $x->channel, 'marketplace_status' => $x->marketplace_status, 'marketplace_version' => $x->marketplace_version, 'marketplace_url' => $x->marketplace_url,
                    'marketplace_message' => $x->marketplace_message, 'marketplace_synced_at' => $x->marketplace_synced_at]),
            ]),
            'draft_revision' => $p->revision,
            'status' => $p->status,
            'status_label' => Project::STATUSES[$p->status] ?? $p->status,
        ];
    }

    private function exportClient(ExportJob $e): array
    {
        return [
            'id' => $e->id, 'status' => $e->status, 'package_hash' => $e->package_hash, 'size' => $e->size,
            'schema_version' => $e->schema_version, 'log' => $e->log, 'created_at' => $e->created_at?->toIso8601String(),
            'download_url' => $e->status === 'berhasil' ? url('/api/exports/'.$e->id.'/download') : null,
        ];
    }

    /** Kunci draf menjadi versi snapshot immutable (ST-PR-06, 4.2). */
    public function lock(Request $r, $id)
    {
        $p = $this->editable($id);
        $data = $r->validate(['note' => 'nullable|string|max:2000']);
        $snap = Snapshot::build($p);
        $hash = Snapshot::hash($snap);
        $latest = $p->versions()->first();
        if ($latest && $latest->snapshot_hash === $hash) {
            return ['version' => $latest->toClient(), 'existing' => true];
        }
        $v = DB::transaction(function () use ($p, $snap, $hash, $data) {
            $n = (int) ProjectVersion::where('project_id', $p->id)->lockForUpdate()->max('number') + 1;
            return ProjectVersion::create([
                'project_id' => $p->id,
                'number' => $n,
                'label' => '1.'.($n - 1).'.0',
                'status' => 'terkunci',
                'snapshot' => json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'snapshot_hash' => $hash,
                'note' => $data['note'] ?? null,
                'created_by' => $this->user()->id,
            ]);
        });
        AuditEvent::log('versi_dikunci', $v, ['project_id' => $p->id, 'label' => $v->label, 'hash' => $hash]);
        return ['version' => $v->fresh()->toClient(), 'existing' => false];
    }

    private function version($versionId): array
    {
        $v = ProjectVersion::findOrFail($versionId);
        $p = $this->viewable($v->project_id);
        return [$v, $p];
    }

    public function preview($versionId)
    {
        [$v, $p] = $this->version($versionId);
        $snap = $v->data();
        return ['version' => $v->toClient(), 'snapshot' => $snap, 'validation' => Validator::run($snap)];
    }

    public function requestReview(Request $r, $versionId)
    {
        [$v, $p] = $this->version($versionId);
        Access::ensure(Access::canEdit($this->user(), $p), 'mengajukan tinjauan', $p);
        $note = $r->validate(['note' => 'nullable|string|max:2000'])['note'] ?? null;
        if (Review::where('project_version_id', $v->id)->where('status', 'menunggu')->exists()) {
            abort(422, 'Versi ini sudah menunggu tinjauan.');
        }
        $rev = DB::transaction(function () use ($v, $p, $note) {
            $rev = Review::create(['project_id' => $p->id, 'project_version_id' => $v->id, 'kind' => 'sekolah', 'requested_by' => $this->user()->id, 'status' => 'menunggu', 'note' => $note]);
            $p->update(['status' => 'menunggu_tinjauan']);
            return $rev;
        });
        AuditEvent::log('tinjauan_diajukan', $rev, ['project_id' => $p->id, 'versi' => $v->label]);
        return ['ok' => true];
    }

    public function reviewQueue()
    {
        $u = $this->user();
        $schools = $u->is_platform_admin ? null : $u->memberships()->where('status', 'aktif')->whereIn('role', ['admin_sekolah', 'penelaah'])->pluck('school_id');
        $q = Review::with(['project.owner', 'project.school', 'version', 'requester', 'reviewer'])
            ->whereHas('project', function ($w) use ($schools, $u) {
                $w->where('owner_id', '!=', $u->id);
                if ($schools !== null) {
                    $w->whereIn('school_id', $schools);
                }
            })->orderByRaw("case when status = 'menunggu' then 0 else 1 end")->orderByDesc('id')->limit(100);
        return ['reviews' => $q->get()->map(fn ($r) => [
            'id' => $r->id, 'status' => $r->status, 'note' => $r->note,
            'project' => $r->project?->summary(), 'version' => $r->version?->toClient(),
            'requested_by' => $r->requester?->name, 'reviewer' => $r->reviewer?->name,
            'created_at' => $r->created_at?->toIso8601String(), 'decided_at' => $r->decided_at?->toIso8601String(),
        ])];
    }

    public function decideReview(Request $r, $reviewId)
    {
        $rev = Review::with('project', 'version')->findOrFail($reviewId);
        $p = $rev->project;
        Access::ensure(Access::canReview($this->user(), $p), 'menelaah proyek ini', $p);
        $data = $r->validate([
            'status' => 'required|in:disetujui,perlu_revisi',
            'note' => 'required_if:status,perlu_revisi|nullable|string|max:5000',
        ], ['note.required_if' => 'Tuliskan alasan perbaikan agar dapat ditelusuri.']);
        if ($rev->status !== 'menunggu') {
            abort(422, 'Tinjauan ini sudah diputuskan.');
        }
        DB::transaction(function () use ($rev, $p, $data) {
            $rev->update(['status' => $data['status'], 'note' => $data['note'] ?? $rev->note, 'reviewer_id' => $this->user()->id, 'decided_at' => now()]);
            if ($data['status'] === 'disetujui') {
                $rev->version->update(['status' => 'disetujui', 'approved_by' => $this->user()->id, 'approved_at' => now()]);
                $p->update(['status' => 'disetujui_internal']);
            } else {
                $p->update(['status' => 'perlu_revisi']);
            }
        });
        AuditEvent::log('tinjauan_'.$data['status'], $rev, ['project_id' => $p->id, 'versi' => $rev->version->label, 'catatan' => $data['note'] ?? null]);
        return ['ok' => true];
    }

    /** Ekspor atomik & idempoten (ST-EX-06). Error memblokir; peringatan perlu konfirmasi. */
    public function export(Request $r, $versionId)
    {
        [$v, $p] = $this->version($versionId);
        Access::ensure(Access::canEdit($this->user(), $p), 'mengekspor proyek ini', $p);
        $val = Validator::run($v->data());
        if (! $val['can_export']) {
            return response()->json(['message' => 'Ekspor ditahan: masih ada '.$val['counts']['error'].' temuan tingkat error.', 'validation' => $val], 422);
        }
        if ($val['counts']['peringatan'] > 0 && ! $r->boolean('confirm_warnings')) {
            return response()->json(['message' => 'Ada '.$val['counts']['peringatan'].' peringatan. Konfirmasi untuk melanjutkan ekspor.', 'needs_confirmation' => true, 'validation' => $val], 409);
        }
        $existing = ExportJob::where('project_version_id', $v->id)->where('status', 'berhasil')->latest('id')->first();
        if ($existing && ! $r->boolean('force') && Storage::disk(config('pluto.storage_disk'))->exists($existing->storage_key)) {
            return ['export' => $this->exportClient($existing), 'existing' => true];
        }
        $job = ExportJob::create(['project_id' => $p->id, 'project_version_id' => $v->id, 'user_id' => $this->user()->id, 'status' => 'menunggu', 'schema_version' => config('pluto.schema_version')]);
        AuditEvent::log('ekspor_diminta', $job, ['project_id' => $p->id, 'versi' => $v->label, 'konfirmasi_peringatan' => $r->boolean('confirm_warnings')]);
        if (config('queue.default') === 'sync' || $r->boolean('now', true)) {
            @set_time_limit(600);
            $job = PackageBuilder::build($job);
        } else {
            BuildPackageJob::dispatch($job->id);
        }
        if ($job->status === 'berhasil' && in_array($p->status, ['disetujui_internal', 'draf'], true) && $v->status === 'disetujui') {
            $p->update(['status' => 'siap_ekspor']);
        }
        if ($job->status === 'berhasil' && $v->status === 'terkunci') {
            $v->update(['status' => 'diekspor']);
        }
        return ['export' => $this->exportClient($job), 'existing' => false];
    }

    public function exportStatus($exportId)
    {
        $e = ExportJob::findOrFail($exportId);
        $this->viewable($e->project_id);
        return ['export' => $this->exportClient($e)];
    }

    public function download($exportId)
    {
        $e = ExportJob::with('project', 'version')->findOrFail($exportId);
        $p = Project::findOrFail($e->project_id);
        Access::ensure(Access::canView($this->user(), $p), 'mengunduh paket ini', $p);
        if ($e->status !== 'berhasil' || ! Storage::disk(config('pluto.storage_disk'))->exists($e->storage_key)) {
            abort(404, 'Paket tidak tersedia.');
        }
        AuditEvent::log('paket_diunduh', $e, ['project_id' => $p->id]);
        $name = \Illuminate\Support\Str::slug($p->title).'-v'.$e->version->label.'.pluto';
        return Storage::disk(config('pluto.storage_disk'))->download($e->storage_key, $name, ['Content-Type' => 'application/vnd.pluto-media+zip']);
    }

    /** Pengajuan Marketplace: hanya snapshot disetujui dengan hak publikasi (ST-EX-08). */
    public function publish(Request $r, $versionId)
    {
        [$v, $p] = $this->version($versionId);
        Access::ensure(Access::canPublish($this->user(), $p), 'mengajukan publikasi', $p);
        $data = $r->validate(['confirm_rights' => 'accepted', 'price' => 'nullable|numeric|min:0', 'listing_note' => 'nullable|string|max:3000'], ['confirm_rights.accepted' => 'Centang pernyataan hak publikasi terlebih dahulu.']);
        if (! in_array($v->status, ['disetujui', 'diekspor'], true) || ! $v->approved_at) {
            abort(422, 'Hanya versi yang sudah disetujui penelaah sekolah yang dapat diajukan ke Marketplace.');
        }
        $snap = $v->data();
        foreach (array_merge($snap['assets'], $snap['sources']) as $x) {
            if (in_array($x['rights'] ?? 'belum_jelas', ['belum_jelas', 'kutipan_wajar'], true)) {
                abort(422, 'Ada aset/sumber dengan hak "'.($x['rights'] ?? 'belum jelas').'" ("'.($x['name'] ?? $x['title'] ?? '').'"). Untuk dijual, semua hak harus jelas dan mengizinkan publikasi.');
            }
        }
        if (PublishRequest::where('project_version_id', $v->id)->whereIn('status', ['diajukan', 'terbit'])->exists()) {
            abort(422, 'Versi ini sudah diajukan/terbit.');
        }
        if (MarketplaceClient::enabled()) {
            return $this->sendToMarketplace($v, $p, $data);
        }
        $pr = DB::transaction(function () use ($v, $p, $data) {
            $pr = PublishRequest::create(['project_id' => $p->id, 'project_version_id' => $v->id, 'requested_by' => $this->user()->id, 'status' => 'diajukan', 'price' => $data['price'] ?? 0, 'listing_note' => $data['listing_note'] ?? null]);
            $p->update(['status' => 'diajukan_marketplace', 'rights_mode' => 'marketplace']);
            return $pr;
        });
        AuditEvent::log('publikasi_diajukan', $pr, ['project_id' => $p->id, 'versi' => $v->label]);
        return ['ok' => true];
    }

    /** Studio v1.1: kirim paket .pluto hasil ekspor versi ini ke Pluto Marketplace memakai Token Studio guru. */
    private function sendToMarketplace(ProjectVersion $v, Project $p, array $data)
    {
        $u = $this->user();
        if (! $u->marketplace_token) {
            abort(422, 'Hubungkan akun Pluto Marketplace terlebih dahulu di Profil › Pluto Marketplace (tempel Token Studio dari Marketplace).');
        }
        $job = ExportJob::where('project_version_id', $v->id)->where('status', 'berhasil')->latest('id')->first();
        $disk = Storage::disk(config('pluto.storage_disk'));
        if (! $job || ! $disk->exists($job->storage_key)) {
            abort(422, 'Ekspor versi ini menjadi berkas .pluto terlebih dahulu (tombol "Ekspor .pluto"), lalu kirim ke Marketplace.');
        }
        $name = \Illuminate\Support\Str::slug($p->title).'-v'.$v->label.'.pluto';
        $res = MarketplaceClient::send($u, $disk->path($job->storage_key), $name, [
            'studio_version' => $v->label, 'studio_project' => (string) $p->id, 'changelog' => $data['listing_note'] ?? null,
        ]);
        AuditEvent::log($res['ok'] || $res['status'] === 201 ? 'marketplace_kirim' : 'marketplace_kirim_gagal', $v, ['project_id' => $p->id, 'versi' => $v->label, 'http' => $res['status'], 'pesan' => $res['message']]);
        if ($res['status'] === 401) {
            abort(422, 'Token Marketplace tidak berlaku lagi. Buat token baru di Marketplace lalu hubungkan ulang di Profil.');
        }
        if (! in_array($res['status'], [200, 201], true)) {
            abort(422, 'Gagal mengirim ke Marketplace: '.$res['message']);
        }
        $d = $res['data'];
        $pr = DB::transaction(function () use ($v, $p, $u, $data, $d) {
            $pr = PublishRequest::create(['project_id' => $p->id, 'project_version_id' => $v->id, 'requested_by' => $u->id, 'status' => 'diajukan', 'price' => 0,
                'listing_note' => $data['listing_note'] ?? null, 'channel' => 'marketplace', 'marketplace_product_id' => $d['product_id'] ?? null,
                'marketplace_version' => $d['version'] ?? null, 'marketplace_status' => $d['status'] ?? 'draf', 'marketplace_url' => $d['url'] ?? null,
                'marketplace_message' => $d['message'] ?? null, 'marketplace_synced_at' => now()]);
            $p->update(['status' => 'diajukan_marketplace', 'rights_mode' => 'marketplace']);
            return $pr;
        });
        return ['ok' => true, 'marketplace' => true, 'message' => $d['message'] ?? 'Terkirim ke Marketplace.', 'url' => $d['url'] ?? null, 'findings' => $d['findings'] ?? [], 'request_id' => $pr->id];
    }

    /** Perbarui status pengajuan dari Marketplace (draf → kurasi → tayang / revisi / ditolak). */
    public function marketplaceSync($projectId)
    {
        $p = $this->viewable($projectId);
        $u = $this->user();
        if (! MarketplaceClient::enabled() || ! $u->marketplace_token) {
            abort(422, 'Akun Pluto Marketplace belum terhubung.');
        }
        $res = MarketplaceClient::status($u, ['plm-'.$p->media_id]);
        if (! $res['ok']) {
            abort(422, 'Status Marketplace tidak dapat diambil: '.$res['message']);
        }
        $row = collect($res['data'])->first();
        $prs = PublishRequest::where('project_id', $p->id)->where('channel', 'marketplace')->whereIn('status', ['diajukan', 'terbit'])->get();
        if ($row) {
            // Status per versi: versi yang dikirim baru "terbit" bila versi itu sendiri sudah terbit di Marketplace.
            $vmap = ['terbit' => 'terbit', 'diganti' => 'terbit', 'ditolak' => 'ditolak', 'ditarik' => 'ditarik'];
            $byLabel = collect($row['versions'] ?? [])->keyBy('label');
            foreach ($prs as $pr) {
                $ver = $byLabel->get((string) $pr->marketplace_version);
                $new = $row['status'] === 'ditarik' ? 'ditarik' : ($ver ? ($vmap[$ver['status']] ?? 'diajukan') : $pr->status);
                $pr->update(['marketplace_status' => 'Karya '.strtolower((string) $row['status_label']).($ver ? ' · versi '.$pr->marketplace_version.': '.strtolower((string) $ver['status_label']) : ''),
                    'marketplace_url' => $row['public_url'] ?: $row['url'], 'marketplace_synced_at' => now(), 'status' => $new]);
            }
            $p->update(['status' => match (true) {
                $row['status'] === 'ditarik' => 'ditarik',
                $prs->contains(fn ($x) => $x->fresh()->status === 'diajukan') => 'diajukan_marketplace',
                $row['status'] === 'tayang' => 'terbit',
                default => $p->status,
            }]);
        }
        return ['ok' => true, 'marketplace' => $row];
    }

    public function curationQueue()
    {
        $u = $this->user();
        Access::ensure($u->is_curator || $u->is_platform_admin, 'membuka antrean kurasi');
        return ['requests' => PublishRequest::with(['project.owner', 'project.school'])->orderByRaw("case when status = 'diajukan' then 0 else 1 end")->orderByDesc('id')->limit(100)->get()->map(fn ($x) => [
            'id' => $x->id, 'status' => $x->status, 'price' => (float) $x->price, 'listing_note' => $x->listing_note, 'curator_note' => $x->curator_note,
            'project' => $x->project?->summary(), 'version' => ProjectVersion::find($x->project_version_id)?->toClient(),
            'created_at' => $x->created_at?->toIso8601String(),
        ])];
    }

    public function decidePublish(Request $r, $reqId)
    {
        $u = $this->user();
        Access::ensure($u->is_curator || $u->is_platform_admin, 'mengkurasi publikasi');
        $x = PublishRequest::findOrFail($reqId);
        $data = $r->validate(['status' => 'required|in:terbit,ditolak', 'note' => 'required_if:status,ditolak|nullable|string|max:3000']);
        if ($x->status !== 'diajukan') {
            abort(422, 'Pengajuan ini sudah diputuskan.');
        }
        $p = Project::findOrFail($x->project_id);
        DB::transaction(function () use ($x, $p, $data, $u) {
            $x->update(['status' => $data['status'], 'curator_id' => $u->id, 'curator_note' => $data['note'] ?? null, 'decided_at' => now()]);
            $p->update(['status' => $data['status'] === 'terbit' ? 'terbit' : 'ditolak']);
        });
        AuditEvent::log('kurasi_'.$data['status'], $x, ['project_id' => $p->id]);
        return ['ok' => true];
    }

    public function withdraw($reqId)
    {
        $x = PublishRequest::findOrFail($reqId);
        $p = Project::findOrFail($x->project_id);
        Access::ensure(Access::canPublish($this->user(), $p), 'menarik publikasi', $p);
        $x->update(['status' => 'ditarik', 'decided_at' => now()]);
        $p->update(['status' => 'ditarik']);
        AuditEvent::log('publikasi_ditarik', $x, ['project_id' => $p->id]);
        return ['ok' => true];
    }
}
