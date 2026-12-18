<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\PublishRequest;
use App\Models\Review;
use App\Services\Ai\AiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MeController extends Controller
{
    public function me()
    {
        $u = $this->user();
        return [
            'user' => $u->toClient(),
            'ai_available' => AiService::provider()->available(),
            'ai_model' => AiService::provider()->model(),
            'subjects' => config('pluto.subjects'),
            'limits' => [
                'upload_max_mb' => config('pluto.upload_max_mb'),
                'video_max_seconds' => config('pluto.video_max_seconds'),
                'package_max_mb' => config('pluto.package_max_mb'),
            ],
            'statuses' => Project::STATUSES,
        ];
    }

    public function dashboard(Request $r)
    {
        $u = $this->user();
        $schoolIds = $u->activeSchoolIds();
        $q = Project::withCount('pages')->with(['school', 'owner'])
            ->where(function ($w) use ($u) {
                $w->where('owner_id', $u->id)->orWhereHas('collaborators', fn ($c) => $c->where('user_id', $u->id));
            });
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('title', 'like', "%$s%")->orWhere('topic', 'like', "%$s%")->orWhere('subject', 'like', "%$s%"));
        }
        if ($r->query('arsip') !== '1') {
            $q->whereNull('archived_at');
        } else {
            $q->whereNotNull('archived_at');
        }
        $projects = $q->orderByDesc('updated_at')->limit(60)->get()->map->summary();

        $reviewSchools = $u->memberships()->where('status', 'aktif')->whereIn('role', ['admin_sekolah', 'penelaah'])->pluck('school_id');
        $reviewQueue = Review::where('status', 'menunggu')->whereHas('project', fn ($p) => $p->whereIn('school_id', $reviewSchools)->where('owner_id', '!=', $u->id))->count();
        $schoolProjects = Project::withCount('pages')->with(['school', 'owner'])
            ->whereIn('school_id', $reviewSchools)->where('owner_id', '!=', $u->id)
            ->whereIn('status', ['disetujui_internal', 'siap_ekspor', 'terbit', 'menunggu_tinjauan'])
            ->orderByDesc('updated_at')->limit(20)->get()->map->summary();

        return [
            'projects' => $projects,
            'school_projects' => $schoolProjects,
            'review_queue' => $reviewQueue,
            'curation_queue' => $u->is_curator ? PublishRequest::where('status', 'diajukan')->count() : 0,
            'pending_membership' => $u->memberships()->where('status', 'menunggu')->count() > 0,
            'can_create' => count($schoolIds) > 0,
        ];
    }

    /** Hubungkan akun Pluto Marketplace dengan Token Studio (diuji ke Marketplace sebelum disimpan). */
    public function connectMarketplace(Request $r)
    {
        $u = $this->user();
        if (! \App\Services\MarketplaceClient::enabled()) {
            abort(422, 'Alamat Pluto Marketplace belum diatur oleh admin server (PLUTO_MARKETPLACE_URL di .env).');
        }
        if ($r->boolean('disconnect')) {
            $u->forceFill(['marketplace_token' => null, 'marketplace_creator' => null, 'marketplace_connected_at' => null])->save();
            AuditEvent::log('marketplace_diputus', $u);
            return ['user' => $u->fresh()->toClient()];
        }
        $data = $r->validate(['token' => 'required|string|max:200'], ['token.required' => 'Tempel Token Studio dari Marketplace.']);
        $res = \App\Services\MarketplaceClient::ping(trim($data['token']));
        if (! $res['ok']) {
            abort(422, $res['status'] === 401 ? 'Token tidak dikenali Marketplace. Pastikan menyalin token terbaru dari Marketplace › Profil kreator.' : $res['message']);
        }
        $u->forceFill(['marketplace_token' => trim($data['token']), 'marketplace_creator' => $res['data']['creator'] ?? null, 'marketplace_connected_at' => now()])->save();
        AuditEvent::log('marketplace_terhubung', $u, ['creator' => $res['data']['creator'] ?? null]);
        return ['user' => $u->fresh()->toClient()];
    }

    public function updateProfile(Request $r)
    {
        $u = $this->user();
        $data = $r->validate([
            'name' => 'required|string|max:120',
            'current_password' => 'nullable|string',
            'password' => 'nullable|string|min:8|confirmed',
        ]);
        $u->name = $data['name'];
        if (! empty($data['password'])) {
            if (! Hash::check($data['current_password'] ?? '', $u->password)) {
                abort(422, 'Kata sandi lama tidak sesuai.');
            }
            $u->password = $data['password'];
            AuditEvent::log('ubah_sandi', $u);
        }
        $u->save();
        return ['user' => $u->toClient()];
    }
}
